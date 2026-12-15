<?php

namespace Plugin\CfNodeManager\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Plugin\CfNodeManager\Jobs\DeployCfNodeJob;
use Plugin\CfNodeManager\Models\CfAccount;
use Plugin\CfNodeManager\Models\CfDeployLog;
use Plugin\CfNodeManager\Models\CfDomain;

class NodeManager
{
    private XboardNodeManager $nodes;

    public function __construct()
    {
        $this->nodes = new XboardNodeManager();
    }

    public function normalizeHostname(string $hostname): string
    {
        return rtrim(strtolower(trim($hostname)), '.');
    }

    public function validateHostname(string $hostname): string
    {
        $hostname = $this->normalizeHostname($hostname);
        $pattern = '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/i';
        if ($hostname === '' || !preg_match($pattern, $hostname)) {
            throw new \InvalidArgumentException('主机名格式无效，需为完整域名且不能包含协议、路径或通配符');
        }
        return $hostname;
    }

    public function validateZoneName(string $zoneName): string
    {
        $zoneName = $this->validateHostname($zoneName);
        if (str_contains($zoneName, '*')) {
            throw new \InvalidArgumentException('Zone 不能包含通配符');
        }
        return $zoneName;
    }

    /**
     * @return array<int, string>
     */
    public function parseGroupIds(mixed $raw): array
    {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = preg_split('/[\s,，]+/u', trim((string) $raw)) ?: [];
        }

        $ids = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            if (!ctype_digit($part) || (int) $part <= 0) {
                throw new \InvalidArgumentException('权限组 ID 必须为正整数：' . $part);
            }
            $ids[] = (string) ((int) $part);
        }
        $ids = array_values(array_unique($ids));
        if (empty($ids)) {
            throw new \InvalidArgumentException('至少需要一个 Xboard 权限组 ID');
        }

        if (DB::getSchemaBuilder()->hasTable('v2_server_group')) {
            $existing = DB::table('v2_server_group')->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (string) $v)->all();
            $missing = array_values(array_diff($ids, $existing));
            if (!empty($missing)) {
                throw new \InvalidArgumentException('Xboard 权限组不存在：' . implode(',', $missing));
            }
        }

        return $ids;
    }

    /**
     * 校验 Token、账号、Zone 与本地冲突；不创建任何远程资源。
     *
     * @return array{cf_account_id: string, zone_id: string, zone_name: string, token_expires_at: ?string}
     */
    public function preflight(
        string $token,
        string $zoneName,
        string $hostname,
        ?string $accountIdHint = null,
        ?int $ignoreAccountId = null,
        ?int $ignoreDomainId = null,
        ?int $ignoreServerId = null
    ): array {
        $token = trim($token);
        if ($token === '' || preg_match('/\s/', $token) || strlen($token) < 20) {
            throw new \InvalidArgumentException('请填写有效的 Cloudflare API Token');
        }
        $zoneName = $this->validateZoneName($zoneName);
        $hostname = $this->validateHostname($hostname);
        if ($hostname !== $zoneName && !str_ends_with($hostname, '.' . $zoneName)) {
            throw new \InvalidArgumentException('主机名必须位于 Zone ' . $zoneName . ' 之下（或等于根域）');
        }

        $client = new CloudflareClient($token);
        $resolved = $client->resolveAccount($accountIdHint);
        $accountId = $resolved['account_id'];
        if ($accountId === '') {
            throw new \RuntimeException('无法从 Token 解析 Cloudflare Account ID');
        }

        $zones = $client->listZones($zoneName, $accountId);
        if (empty($zones)) {
            throw new \InvalidArgumentException('未找到属于该 Cloudflare 账号的域名（Zone）：' . $zoneName);
        }
        $zone = $zones[0];
        if (strtolower((string) ($zone['status'] ?? '')) !== 'active') {
            throw new \InvalidArgumentException('Cloudflare Zone 未处于 active 状态：' . ($zone['status'] ?? 'unknown'));
        }
        $zoneId = (string) ($zone['id'] ?? '');
        if ($zoneId === '') {
            throw new \RuntimeException('Cloudflare Zone ID 为空');
        }

        $accountConflict = CfAccount::where('cf_account_id', $accountId)
            ->when($ignoreAccountId, fn ($q) => $q->where('id', '!=', $ignoreAccountId))
            ->first();
        if ($accountConflict) {
            throw new \InvalidArgumentException('该 Cloudflare 账号已存在节点记录（#'.$accountConflict->id.'）；每个 Cloudflare 账号只能绑定一个域名节点');
        }

        $domainConflict = CfDomain::where('hostname', $hostname)
            ->when($ignoreDomainId, fn ($q) => $q->where('id', '!=', $ignoreDomainId))
            ->first();
        if ($domainConflict) {
            throw new \InvalidArgumentException('主机名 ' . $hostname . ' 已被其他节点记录使用（#' . $domainConflict->id . '）');
        }

        $serverConflict = DB::table('v2_server')->where('host', $hostname)
            ->when($ignoreServerId, fn ($q) => $q->where('id', '!=', $ignoreServerId))
            ->first();
        if ($serverConflict) {
            throw new \InvalidArgumentException('Xboard 已存在使用主机名 ' . $hostname . ' 的节点（#' . $serverConflict->id . '）');
        }

        $expiresAt = null;
        if (!empty($resolved['expires_at'])) {
            $ts = strtotime((string) $resolved['expires_at']);
            if ($ts !== false) {
                $expiresAt = date('Y-m-d H:i:s', $ts);
            }
        }

        return [
            'cf_account_id' => $accountId,
            'zone_id' => $zoneId,
            'zone_name' => strtolower((string) ($zone['name'] ?? $zoneName)),
            'token_expires_at' => $expiresAt,
        ];
    }

    public function create(array $data): CfDomain
    {
        $accountName = trim((string) ($data['account_name'] ?? ''));
        if ($accountName === '' || mb_strlen($accountName) > 100) {
            throw new \InvalidArgumentException('请填写 Cloudflare 账号别名（不超过 100 字符）');
        }

        $token = trim((string) ($data['cf_token'] ?? ''));
        $zoneNameRaw = trim((string) ($data['zone_name'] ?? ''));
        $hostnameRaw = trim((string) ($data['hostname'] ?? ''));
        $nodeName = trim((string) ($data['node_name'] ?? ''));
        if ($nodeName === '' || mb_strlen($nodeName) > 100) {
            throw new \InvalidArgumentException('请填写 Xboard 节点名称（不超过 100 字符）');
        }
        $groupIds = $this->parseGroupIds($data['group_ids'] ?? '');
        $enabled = $this->toBool($data['enabled'] ?? true);
        $accountHint = trim((string) ($data['cf_account_id'] ?? ''));

        $preflight = $this->preflight(
            $token,
            $zoneNameRaw,
            $hostnameRaw,
            $accountHint !== '' ? $accountHint : null
        );
        $hostname = $this->normalizeHostname($hostnameRaw);

        $workerName = 'edgetunnel-xb-' . strtolower(Str::random(10));
        while (CfDomain::where('worker_name', $workerName)->exists()) {
            $workerName = 'edgetunnel-xb-' . strtolower(Str::random(10));
        }

        $domain = DB::transaction(function () use (
            $accountName, $token, $preflight, $hostname, $nodeName, $groupIds, $enabled, $workerName
        ) {
            $account = CfAccount::create([
                'name' => $accountName,
                'cf_account_id' => $preflight['cf_account_id'],
                'token_ciphertext' => SecretCipher::encrypt($token),
                'token_last4' => substr($token, -4),
                'token_expires_at' => $preflight['token_expires_at'],
                'status' => 'active',
                'last_verified_at' => now(),
            ]);

            return CfDomain::create([
                'account_id' => $account->id,
                'zone_id' => $preflight['zone_id'],
                'zone_name' => $preflight['zone_name'],
                'hostname' => $hostname,
                'node_name' => $nodeName,
                'group_ids' => $groupIds,
                'worker_name' => $workerName,
                'worker_admin_ciphertext' => SecretCipher::encrypt(SecretCipher::randomPassword(40)),
                'cron_expression' => (string) (PluginSettings::all()['worker_cron'] ?? '*/3 * * * *'),
                'deploy_status' => 'pending',
                'deploy_step' => 'created',
                'enabled' => $enabled,
            ]);
        });

        $this->dispatchDeploy($domain);
        return $domain;
    }

    public function update(int $id, array $data): CfDomain
    {
        $domain = CfDomain::with('account')->find($id);
        if (!$domain || !$domain->account) {
            throw new \InvalidArgumentException('节点记录不存在');
        }
        $account = $domain->account;

        $accountName = trim((string) ($data['account_name'] ?? $account->name));
        if ($accountName === '' || mb_strlen($accountName) > 100) {
            throw new \InvalidArgumentException('请填写 Cloudflare 账号别名（不超过 100 字符）');
        }
        $nodeName = trim((string) ($data['node_name'] ?? $domain->node_name));
        if ($nodeName === '' || mb_strlen($nodeName) > 100) {
            throw new \InvalidArgumentException('请填写 Xboard 节点名称（不超过 100 字符）');
        }
        $groupIds = $this->parseGroupIds($data['group_ids'] ?? ($domain->group_ids ?? []));
        $enabled = $this->toBool($data['enabled'] ?? $domain->enabled);
        $redeployNow = $this->toBool($data['redeploy_now'] ?? false);

        $zoneRaw = trim((string) ($data['zone_name'] ?? $domain->zone_name));
        if ($this->normalizeHostname($zoneRaw) !== $domain->zone_name) {
            throw new \InvalidArgumentException('Zone 创建后不可修改');
        }
        $hostnameRaw = trim((string) ($data['hostname'] ?? $domain->hostname));
        if ($this->normalizeHostname($hostnameRaw) !== $domain->hostname) {
            throw new \InvalidArgumentException('节点主机名创建后不可修改');
        }
        $accountHint = trim((string) ($data['cf_account_id'] ?? ''));
        if ($accountHint !== '' && $accountHint !== (string) $account->cf_account_id) {
            throw new \InvalidArgumentException('Cloudflare Account ID 创建后不可修改');
        }

        $token = trim((string) ($data['cf_token'] ?? ''));
        $tokenUpdate = null;
        if ($token !== '') {
            $preflight = $this->preflight(
                $token,
                $domain->zone_name,
                $domain->hostname,
                (string) $account->cf_account_id,
                $account->id,
                $domain->id,
                $domain->xboard_server_id ? (int) $domain->xboard_server_id : null
            );
            if ($preflight['cf_account_id'] !== $account->cf_account_id) {
                throw new \InvalidArgumentException('新 Token 对应的 Cloudflare 账号与当前记录不一致');
            }
            $tokenUpdate = [
                'token_ciphertext' => SecretCipher::encrypt($token),
                'token_last4' => substr($token, -4),
                'token_expires_at' => $preflight['token_expires_at'],
                'last_verified_at' => now(),
            ];
        }

        DB::transaction(function () use ($account, $domain, $accountName, $nodeName, $groupIds, $enabled, $tokenUpdate) {
            $accountData = ['name' => $accountName, 'status' => 'active'];
            if ($tokenUpdate !== null) {
                $accountData = array_merge($accountData, $tokenUpdate);
            }
            $account->update($accountData);

            $domain->update([
                'node_name' => $nodeName,
                'group_ids' => $groupIds,
                'enabled' => $enabled,
            ]);
        });

        if ($domain->xboard_server_id && $this->nodes->exists((int) $domain->xboard_server_id)) {
            $this->nodes->updateNode(
                (int) $domain->xboard_server_id,
                $domain->hostname,
                $domain->node_name,
                $groupIds,
                $enabled
            );
        }

        if ($redeployNow || $domain->deploy_status !== 'active') {
            $this->dispatchDeploy($domain, $redeployNow ? 'redeploy' : 'deploy');
        }

        return $domain->fresh();
    }

    public function delete(int $id): void
    {
        $deployer = new WorkerDeployer();
        $deployer->deleteDomain($id);
    }

    public function dispatchDeploy(CfDomain $domain, string $action = 'deploy'): void
    {
        try {
            DeployCfNodeJob::dispatch($domain->id, $action);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact('部署任务入队失败：' . $e->getMessage());
            try {
                CfDeployLog::create([
                    'cf_domain_id' => $domain->id,
                    'cf_account_id' => $domain->account_id,
                    'action' => $action,
                    'step' => 'queue',
                    'status' => 'failed',
                    'message' => mb_substr($message, 0, 2000),
                ]);
            } catch (\Throwable $ignore) {
            }
            throw new \RuntimeException($message);
        }
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, total: int}
     */
    public function listRecords(Request $request): array
    {
        $domains = CfDomain::with('account')->orderByDesc('id')->get();
        $records = [];
        foreach ($domains as $domain) {
            $account = $domain->account;
            $status = $this->nodes->status($domain->xboard_server_id ? (int) $domain->xboard_server_id : null);
            $records[] = [
                'id' => (int) $domain->id,
                'account_name' => $account->name ?? '',
                'cf_account_id' => $account->cf_account_id ?? '',
                'zone_name' => $domain->zone_name,
                'hostname' => $domain->hostname,
                'node_name' => $domain->node_name,
                'group_ids' => implode(',', $domain->group_ids ?? []),
                'xboard_server_id' => $domain->xboard_server_id ? (int) $domain->xboard_server_id : null,
                'worker_name' => $domain->worker_name ?? '',
                'deploy_status' => $domain->deploy_status ?: 'pending',
                'deploy_step' => $domain->deploy_step ?? '',
                'enabled' => (bool) $domain->enabled,
                'node_online' => $status['is_online'],
                'online_users' => $status['online'],
                'online_conn' => $status['online_conn'],
                'traffic_up' => $status['u'],
                'traffic_down' => $status['d'],
                'last_error' => $domain->last_error ?? '',
                'template_version' => $domain->template_version ?? '',
                'template_sha256' => $domain->template_sha256 ?? '',
                'last_verified_at' => $domain->last_verified_at?->timestamp,
                'updated_at' => $domain->updated_at?->timestamp,
                'deployed_at' => $domain->deployed_at?->timestamp,
            ];
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $records = array_values(array_filter($records, function ($record) use ($needle) {
                foreach (['account_name', 'cf_account_id', 'zone_name', 'hostname', 'node_name', 'worker_name', 'deploy_status', 'last_error'] as $field) {
                    if (str_contains(mb_strtolower((string) ($record[$field] ?? '')), $needle)) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $allowedSort = ['id', 'xboard_server_id', 'updated_at', 'deployed_at', 'online_users', 'account_name', 'zone_name', 'hostname'];
        $sortField = (string) $request->query('sort_field', 'id');
        $sortOrder = strtolower((string) $request->query('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
        if (!in_array($sortField, $allowedSort, true)) {
            $sortField = 'id';
        }
        usort($records, function ($a, $b) use ($sortField, $sortOrder) {
            $av = $a[$sortField] ?? null;
            $bv = $b[$sortField] ?? null;
            $cmp = (is_string($av) || is_string($bv))
                ? strcmp((string) $av, (string) $bv)
                : (($av ?? 0) <=> ($bv ?? 0));
            return $sortOrder === 'asc' ? $cmp : -$cmp;
        });

        $total = count($records);
        $pageSize = max(1, min(100, (int) $request->query('pageSize', 20)));
        $current = max(1, (int) $request->query('current', 1));
        $offset = ($current - 1) * $pageSize;
        $page = array_slice($records, $offset, $pageSize);

        return ['data' => $page, 'total' => $total];
    }

    public function logs(int $domainId, int $limit = 100, string $action = ''): array
    {
        $query = CfDeployLog::orderByDesc('id');
        if ($domainId > 0) {
            $query->where('cf_domain_id', $domainId);
        }
        if ($action !== '') {
            $query->where('action', $action);
        }
        return $query->limit(max(1, min(500, $limit)))->get()->map(function (CfDeployLog $log) {
            return [
                'id' => (int) $log->id,
                'domain_id' => $log->cf_domain_id ? (int) $log->cf_domain_id : null,
                'action' => $log->action,
                'step' => $log->step,
                'status' => $log->status,
                'http_status' => $log->http_status,
                'message' => $log->message,
                'created_at' => $log->created_at?->timestamp,
            ];
        })->all();
    }

    public function toggle(int $id, bool $enabled): CfDomain
    {
        $domain = CfDomain::find($id);
        if (!$domain) {
            throw new \InvalidArgumentException('节点记录不存在');
        }
        $domain->update(['enabled' => $enabled]);
        if ($domain->xboard_server_id && $this->nodes->exists((int) $domain->xboard_server_id)) {
            $this->nodes->setEnabled((int) $domain->xboard_server_id, $enabled);
        }
        return $domain->fresh();
    }

    public function redeploy(int $id, string $action = 'redeploy'): CfDomain
    {
        $domain = CfDomain::find($id);
        if (!$domain) {
            throw new \InvalidArgumentException('节点记录不存在');
        }
        $this->dispatchDeploy($domain, $action);
        return $domain;
    }

    /**
     * @return array{queued: int, failed: int, errors: array<int, string>}
     */
    public function redeployAll(string $action = 'template_sync'): array
    {
        $queued = 0;
        $failed = 0;
        $errors = [];
        foreach (CfDomain::orderBy('id')->get() as $domain) {
            try {
                $this->dispatchDeploy($domain, $action);
                $queued++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = '#' . $domain->id . ' ' . SecretCipher::redact($e->getMessage());
            }
        }
        return ['queued' => $queued, 'failed' => $failed, 'errors' => $errors];
    }

    /**
     * @return array{queued: int, failed: int, errors: array<int, string>}
     */
    public function syncServerToken(): array
    {
        $serverToken = (string) admin_setting('server_token', '');
        if (strlen($serverToken) < 8) {
            throw new \RuntimeException('Xboard server_token 未配置或长度不足，请先在系统设置中配置通讯密钥');
        }
        return $this->redeployAll('token_sync');
    }

    /**
     * @return array<string, int>
     */
    public function overview(): array
    {
        $domains = CfDomain::orderBy('id')->get();
        $stats = [
            'accounts' => $domains->count(),
            'domains' => $domains->count(),
            'active' => 0,
            'failed' => 0,
            'pending' => 0,
            'deploying' => 0,
            'enabled' => 0,
            'online_nodes' => 0,
            'online_users' => 0,
            'online_conn' => 0,
            'traffic_up' => 0,
            'traffic_down' => 0,
        ];
        foreach ($domains as $domain) {
            $status = $domain->deploy_status ?: 'pending';
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            if ($domain->enabled) {
                $stats['enabled']++;
            }
            $node = $this->nodes->status($domain->xboard_server_id ? (int) $domain->xboard_server_id : null);
            if ($node['is_online']) {
                $stats['online_nodes']++;
            }
            $stats['online_users'] += $node['online'];
            $stats['online_conn'] += $node['online_conn'];
            $stats['traffic_up'] += $node['u'];
            $stats['traffic_down'] += $node['d'];
        }
        return $stats;
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value !== 0;
        }
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', '启用', '是'], true);
    }
}
