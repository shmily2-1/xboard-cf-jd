<?php

namespace Plugin\CfNodeManager\Services;

use Illuminate\Support\Facades\Cache;
use Plugin\CfNodeManager\Models\CfDeployLog;
use Plugin\CfNodeManager\Models\CfDomain;

class WorkerDeployer
{
    private array $config;
    private XboardNodeManager $nodes;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? PluginSettings::all();
        $this->nodes = new XboardNodeManager();
    }

    public function deploy(int $domainId, string $action = 'deploy'): void
    {
        $allowedActions = ['deploy', 'redeploy', 'template_sync', 'token_sync'];
        if (!in_array($action, $allowedActions, true)) {
            $action = 'deploy';
        }
        $domain = CfDomain::with('account')->find($domainId);
        if (!$domain || !$domain->account) {
            return;
        }

        $lock = null;
        $locked = true;
        try {
            $lock = Cache::lock('cf_node_deploy:' . $domainId, 600);
            $locked = $lock->get();
        } catch (\Throwable $e) {
            $lock = null;
        }
        if (!$locked) {
            $this->log($domain, $action, 'lock', 'failed', '该节点已有部署任务在运行，跳过本次重复任务');
            return;
        }

        $wasActive = $domain->deploy_status === 'active' && $domain->deployed_at !== null;
        $account = $domain->account;
        $token = '';
        $serverToken = '';
        $workerName = '';
        $serverId = $domain->xboard_server_id ? (int) $domain->xboard_server_id : null;
        $createdNode = false;
        $createdKv = false;
        $uploadedWorker = false;
        $attachedDomainId = null;
        $cf = null;
        $accountId = (string) ($account->cf_account_id ?? '');

        try {
            $domain->update([
                'deploy_status' => 'deploying',
                'deploy_step' => 'start',
                'last_error' => null,
            ]);
            $this->log($domain, $action, 'start', 'started', $action === 'token_sync' ? '开始同步 Xboard server_token 到 Worker' : ($action === 'template_sync' ? '开始按最新模板重新部署 Worker' : ($wasActive ? '开始重新部署 Worker' : '开始部署新节点')));

            $token = SecretCipher::decrypt($account->token_ciphertext);
            if ($token === '') {
                throw new \RuntimeException('Cloudflare API Token 为空，请编辑记录重新填写 Token');
            }
            if ($accountId === '') {
                throw new \RuntimeException('Cloudflare Account ID 为空，请重新校验 Token');
            }
            $cf = new CloudflareClient($token);

            $serverToken = (string) admin_setting('server_token', '');
            if (strlen($serverToken) < 8) {
                throw new \RuntimeException('Xboard server_token 未配置或长度不足，请先在系统设置中配置通讯密钥');
            }

            $xbBase = rtrim((string) ($this->config['xb_base'] ?? ''), '/');
            if (!preg_match('#^https?://#i', $xbBase)) {
                throw new \RuntimeException('插件配置的 Xboard 回调基址无效：' . $xbBase);
            }

            $templatePath = dirname(__DIR__) . '/resources/worker/edgetunnel.worker.js';
            if (!is_file($templatePath)) {
                throw new \RuntimeException('缺少 Worker 模板文件 resources/worker/edgetunnel.worker.js');
            }
            $source = (string) file_get_contents($templatePath);
            if (strlen($source) < 1024) {
                throw new \RuntimeException('Worker 模板文件内容异常');
            }
            $templateSha = hash('sha256', $source);

            $groupIds = $domain->group_ids;
            if (!is_array($groupIds) || empty($groupIds)) {
                throw new \RuntimeException('Xboard 权限组为空');
            }
            $groupIds = array_values(array_unique(array_map('strval', $groupIds)));

            // 0. 确保 Cloudflare 账号已初始化 workers.dev 子域，否则 schedules 接口会返回 10063
            $domain->update(['deploy_step' => 'workers_subdomain']);
            $subdomain = $cf->ensureWorkersSubdomain($accountId);
            $this->log($domain, $action, 'workers_subdomain', 'success', 'workers.dev 子域已就绪：' . $subdomain);

            // 1. Xboard v2_server 节点
            $domain->update(['deploy_step' => 'xboard_node']);
            if ($serverId && $this->nodes->exists($serverId)) {
                $this->nodes->updateNode(
                    $serverId,
                    $domain->hostname,
                    $domain->node_name,
                    $groupIds,
                    $wasActive && (bool) $domain->enabled
                );
                $this->log($domain, $action, 'xboard_node', 'success', '复用 Xboard 节点 #' . $serverId);
            } else {
                $serverId = $this->nodes->createNode($domain, $domain->hostname, $domain->node_name, $groupIds);
                $createdNode = true;
                $domain->xboard_server_id = $serverId;
                $domain->save();
                $this->log($domain, $action, 'xboard_node', 'success', '已创建 Xboard 节点 #' . $serverId . '（暂未启用）');
            }

            // 2. Cloudflare KV namespace
            $domain->update(['deploy_step' => 'kv_namespace']);
            $namespaceId = $domain->kv_namespace_id ?: null;
            if ($namespaceId) {
                $existingNs = $cf->findKvNamespace($accountId, $namespaceId);
                if ($existingNs === null) {
                    $this->log($domain, $action, 'kv_namespace', 'failed', '原 KV Namespace 已不存在，准备重新创建：' . $namespaceId);
                    $namespaceId = null;
                }
            }
            if (!$namespaceId) {
                $title = 'edgetunnel-xb-' . $domain->id . '-' . bin2hex(random_bytes(3));
                $ns = $cf->createKvNamespace($accountId, $title);
                $namespaceId = (string) $ns['id'];
                $createdKv = true;
                $domain->kv_namespace_id = $namespaceId;
                $domain->save();
                $this->log($domain, $action, 'kv_namespace', 'success', '已创建 KV Namespace ' . $namespaceId);
            } else {
                $this->log($domain, $action, 'kv_namespace', 'success', '复用 KV Namespace ' . $namespaceId);
            }

            // 3. Worker 脚本上传（含全部 bindings/secrets）
            $domain->update(['deploy_step' => 'worker_upload']);
            $workerName = $domain->worker_name ?: ('edgetunnel-xb-' . $domain->id);
            if (!$domain->worker_name) {
                $domain->worker_name = $workerName;
                $domain->save();
            }
            if (!$domain->worker_admin_ciphertext) {
                $domain->worker_admin_ciphertext = SecretCipher::encrypt(SecretCipher::randomPassword(40));
                $domain->save();
            }
            $adminPassword = SecretCipher::decrypt($domain->worker_admin_ciphertext);
            if ($adminPassword === '') {
                throw new \RuntimeException('Worker 管理密码为空');
            }

            $bindings = [
                ['type' => 'kv_namespace', 'name' => 'KV', 'namespace_id' => $namespaceId],
                ['type' => 'plain_text', 'name' => 'MODE', 'text' => 'multi'],
                ['type' => 'plain_text', 'name' => 'XB_BASE', 'text' => $xbBase],
                ['type' => 'plain_text', 'name' => 'XB_NODE_ID', 'text' => (string) $serverId],
                ['type' => 'plain_text', 'name' => 'XB_AUTH_TTL', 'text' => (string) $this->config['xb_auth_ttl']],
                ['type' => 'plain_text', 'name' => 'XB_AUTH_STALE_MAX', 'text' => (string) $this->config['xb_auth_stale_max']],
                ['type' => 'plain_text', 'name' => 'XB_STATUS_INTERVAL', 'text' => (string) ($this->config['xb_status_interval'] ?? 120)],
                ['type' => 'plain_text', 'name' => 'XB_TRAFFIC_FLUSH_INTERVAL', 'text' => (string) ($this->config['xb_traffic_flush_interval'] ?? 600)],
                ['type' => 'secret_text', 'name' => 'XB_TOKEN', 'text' => $serverToken],
                ['type' => 'secret_text', 'name' => 'ADMIN', 'text' => $adminPassword],
            ];

            $upload = $cf->uploadWorker(
                $accountId,
                $workerName,
                $source,
                $bindings,
                (string) ($this->config['worker_compat_date'] ?? '2025-11-04')
            );
            $uploadedWorker = true;
            $this->log($domain, $action, 'worker_upload', 'success', 'Worker 已上传：' . $workerName . '（' . strlen($source) . ' bytes，sha256 ' . substr($templateSha, 0, 12) . '…）');

            // 3.1 启用 Worker 的 workers.dev 路由，否则 Cron 触发器不会激活
            $domain->update(['deploy_step' => 'worker_subdomain']);
            $cf->enableWorkerSubdomain($accountId, $workerName);
            $this->log($domain, $action, 'worker_subdomain', 'success', 'Worker workers.dev 路由已启用（用于激活 Cron 触发器）');

            // 4. Cron 心跳：定时触发 Worker scheduled() 刷新 Xboard last_check_at
            $domain->update(['deploy_step' => 'cron_schedule']);
            $cron = $domain->cron_expression ?: (string) ($this->config['worker_cron'] ?? '*/3 * * * *');
            $cf->putSchedules($accountId, $workerName, [['cron' => $cron]]);
            $schedules = $cf->getSchedules($accountId, $workerName);
            $hasCron = false;
            foreach ($schedules as $item) {
                if (is_array($item) && ($item['cron'] ?? null) === $cron) {
                    $hasCron = true;
                    break;
                }
            }
            $this->log(
                $domain,
                $action,
                'cron_schedule',
                'success',
                'Cron 心跳已设置：' . $cron . ($hasCron ? '（已回读确认）' : '（设置成功，回读暂未出现，Cloudflare 可能有短延迟）')
            );

            // 5. 自定义域绑定（Workers Domains）
            $domain->update(['deploy_step' => 'custom_domain']);
            $existingDomain = null;
            foreach ($cf->listWorkerDomains($accountId) as $item) {
                if (is_array($item) && strtolower((string) ($item['hostname'] ?? '')) === strtolower($domain->hostname)) {
                    $existingDomain = $item;
                    break;
                }
            }
            if ($existingDomain) {
                $existingService = (string) ($existingDomain['service'] ?? '');
                $existingZone = (string) ($existingDomain['zone_id'] ?? '');
                if ($existingService !== $workerName || ($existingZone !== '' && $existingZone !== $domain->zone_id)) {
                    throw new \RuntimeException(
                        '主机名 ' . $domain->hostname . ' 已被其他 Worker 或 Zone 绑定占用（service=' . $existingService . '），请先在 Cloudflare 处理冲突'
                    );
                }
                $this->log($domain, $action, 'custom_domain', 'success', '自定义域已绑定：' . $domain->hostname . ' → ' . $workerName);
            } else {
                $attached = $cf->attachWorkerDomain($accountId, $domain->zone_id, $domain->hostname, $workerName);
                $attachedDomainId = isset($attached['id']) ? (string) $attached['id'] : null;
                $this->log($domain, $action, 'custom_domain', 'success', '已绑定自定义域：' . $domain->hostname . ' → ' . $workerName);
            }

            // 6. 完成并启用 Xboard 节点
            $domain->update([
                'deploy_step' => 'finalize',
                'deploy_status' => 'active',
                'template_version' => 'v4-metered',
                'template_sha256' => $templateSha,
                'deployed_at' => now(),
                'last_verified_at' => null,
                'last_error' => null,
            ]);
            $this->nodes->updateNode($serverId, $domain->hostname, $domain->node_name, $groupIds, (bool) $domain->enabled);
            $this->log($domain, $action, 'finalize', 'success', '部署完成：Xboard 节点 #' . $serverId . '，Worker ' . $workerName . '，主机名 ' . $domain->hostname);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage(), [$token, $serverToken, $adminPassword ?? '']);
            $httpStatus = $e instanceof CloudflareException ? $e->httpStatus : null;
            $step = $domain->fresh()?->deploy_step ?: 'error';
            $this->log($domain, $action, $step, 'failed', $message, $httpStatus);

            if (!$wasActive) {
                $rollbackErrors = $this->rollbackFailedNewDeployment(
                    $domain,
                    $cf,
                    $accountId,
                    $attachedDomainId,
                    $uploadedWorker ? $workerName : null,
                    $createdKv ? ($domain->fresh()?->kv_namespace_id) : null,
                    $createdNode ? $serverId : null
                );
                if (!empty($rollbackErrors)) {
                    $message .= '；回滚部分失败：' . implode('；', $rollbackErrors);
                } else {
                    $message .= '；已回滚本次产生的远程资源';
                }
            }

            $fresh = $domain->fresh();
            if ($fresh) {
                $fresh->update([
                    'deploy_status' => 'failed',
                    'deploy_step' => $step,
                    'last_error' => mb_substr($message, 0, 2000),
                ]);
                if (!$wasActive && $createdNode) {
                    $fresh->xboard_server_id = null;
                }
                if (!$wasActive && $createdKv) {
                    $fresh->kv_namespace_id = null;
                }
                $fresh->save();
            }
        } finally {
            if ($lock && $locked) {
                try {
                    $lock->release();
                } catch (\Throwable $e) {
                }
            }
        }
    }

    /**
     * 仅回滚本次新部署尝试中新建的远程资源；已有过 active 状态的节点不做删除。
     *
     * @return array<int, string> 回滚错误列表
     */
    private function rollbackFailedNewDeployment(
        CfDomain $domain,
        ?CloudflareClient $cf,
        string $accountId,
        ?string $attachedDomainId,
        ?string $workerName,
        ?string $namespaceId,
        ?int $serverId
    ): array {
        $errors = [];

        if ($cf && $attachedDomainId) {
            try {
                $cf->deleteWorkerDomain($accountId, $attachedDomainId);
                $this->log($domain, 'rollback', 'custom_domain', 'success', '已删除本次绑定的自定义域');
            } catch (\Throwable $e) {
                $errors[] = '删除自定义域失败：' . $e->getMessage();
            }
        }

        if ($cf && $workerName) {
            try {
                $cf->deleteWorkerScript($accountId, $workerName);
                $this->log($domain, 'rollback', 'worker_upload', 'success', '已删除本次上传的 Worker 脚本');
            } catch (\Throwable $e) {
                $errors[] = '删除 Worker 失败：' . $e->getMessage();
            }
        }

        if ($cf && $namespaceId) {
            try {
                $cf->deleteKvNamespace($accountId, $namespaceId);
                $this->log($domain, 'rollback', 'kv_namespace', 'success', '已删除本次创建的 KV Namespace');
            } catch (\Throwable $e) {
                $errors[] = '删除 KV 失败：' . $e->getMessage();
            }
        }

        if ($serverId) {
            try {
                $this->nodes->deleteNode($serverId);
                $this->log($domain, 'rollback', 'xboard_node', 'success', '已删除本次创建的 Xboard 节点 #' . $serverId);
            } catch (\Throwable $e) {
                $errors[] = '删除 Xboard 节点失败：' . $e->getMessage();
            }
        }

        return $errors;
    }

    public function deleteDomain(int $domainId): void
    {
        $domain = CfDomain::with('account')->find($domainId);
        if (!$domain) {
            return;
        }
        $account = $domain->account;
        $accountId = (string) ($account->cf_account_id ?? '');
        $errors = [];

        $domain->update(['deploy_status' => 'deleting', 'deploy_step' => 'delete_start', 'last_error' => null]);
        $this->log($domain, 'delete', 'delete_start', 'started', '开始清理远程资源');

        if ($account && $accountId !== '') {
            try {
                $token = SecretCipher::decrypt($account->token_ciphertext);
                $cf = new CloudflareClient($token);

                try {
                    $domains = $cf->listWorkerDomains($accountId);
                    foreach ($domains as $item) {
                        if (!is_array($item) || ($item['hostname'] ?? '') !== $domain->hostname) {
                            continue;
                        }
                        $remoteId = (string) ($item['id'] ?? '');
                        if ($remoteId !== '') {
                            $cf->deleteWorkerDomain($accountId, $remoteId);
                            $this->log($domain, 'delete', 'custom_domain', 'success', '已解绑自定义域 ' . $domain->hostname);
                        }
                    }
                } catch (\Throwable $e) {
                    $errors[] = '解绑自定义域失败：' . $e->getMessage();
                }

                if ($domain->worker_name) {
                    try {
                        $cf->deleteWorkerScript($accountId, $domain->worker_name);
                        $this->log($domain, 'delete', 'worker_script', 'success', '已删除 Worker ' . $domain->worker_name);
                    } catch (\Throwable $e) {
                        $errors[] = '删除 Worker 失败：' . $e->getMessage();
                    }
                }

                if ($domain->kv_namespace_id) {
                    try {
                        $cf->deleteKvNamespace($accountId, $domain->kv_namespace_id);
                        $this->log($domain, 'delete', 'kv_namespace', 'success', '已删除 KV Namespace ' . $domain->kv_namespace_id);
                    } catch (\Throwable $e) {
                        $errors[] = '删除 KV 失败：' . $e->getMessage();
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = '读取 Cloudflare Token 失败：' . $e->getMessage();
            }
        }

        if ($domain->xboard_server_id) {
            try {
                $this->nodes->deleteNode((int) $domain->xboard_server_id);
                $this->log($domain, 'delete', 'xboard_node', 'success', '已删除 Xboard 节点 #' . $domain->xboard_server_id);
            } catch (\Throwable $e) {
                $errors[] = '删除 Xboard 节点失败：' . $e->getMessage();
            }
        }

        if (!empty($errors)) {
            $message = SecretCipher::redact(implode('；', $errors));
            $domain->update(['deploy_status' => 'failed', 'deploy_step' => 'delete_failed', 'last_error' => mb_substr($message, 0, 2000)]);
            $this->log($domain, 'delete', 'delete_failed', 'failed', $message);
            throw new CloudflareException('删除未完成：' . $message);
        }

        $this->log($domain, 'delete', 'delete_done', 'success', '远程资源与本地记录清理完成');
        $domain->delete();
        if ($account) {
            CfDomain::where('account_id', $account->id)->exists() || $account->delete();
        }
    }

    private function log(CfDomain $domain, string $action, string $step, string $status, string $message, ?int $httpStatus = null): void
    {
        try {
            CfDeployLog::create([
                'cf_domain_id' => $domain->id,
                'cf_account_id' => $domain->account_id,
                'action' => $action,
                'step' => $step,
                'status' => $status,
                'http_status' => $httpStatus,
                'message' => mb_substr(SecretCipher::redact($message), 0, 4000),
            ]);
        } catch (\Throwable $e) {
            // 日志写入失败不阻断部署流程
        }
    }
}
