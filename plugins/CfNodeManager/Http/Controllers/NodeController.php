<?php

namespace Plugin\CfNodeManager\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Plugin\CfNodeManager\Services\CloudflareException;
use Plugin\CfNodeManager\Services\NodeManager;
use Plugin\CfNodeManager\Services\PluginSettings;
use Plugin\CfNodeManager\Services\SecretCipher;

class NodeController extends Controller
{
    public function __construct(private readonly NodeManager $manager)
    {
    }

    public function overview(): JsonResponse
    {
        return response()->json([
            'data' => $this->manager->overview(),
        ]);
    }

    public function records(Request $request): JsonResponse
    {
        return response()->json($this->manager->listRecords($request));
    }

    public function save(Request $request): JsonResponse
    {
        try {
            $id = (int) $request->input('id', 0);
            $data = $request->all();
            if ($id > 0) {
                $domain = $this->manager->update($id, $data);
                $message = '已保存';
                if ($domain && $domain->deploy_status !== 'active') {
                    $message .= '，部署任务已加入队列';
                }
            } else {
                $domain = $this->manager->create($data);
                $message = '已保存并加入部署队列，稍后刷新查看部署状态';
            }

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => ['id' => $domain->id ?? null],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (CloudflareException $e) {
            $message = SecretCipher::redact($e->getMessage());
            return response()->json(['message' => $message], 422);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager save failed', ['error' => $message]);
            return response()->json(['message' => '保存失败：' . $message], 422);
        }
    }

    public function delete(Request $request): JsonResponse
    {
        @set_time_limit(120);
        try {
            $id = (int) $request->input('id', 0);
            if ($id <= 0) {
                return response()->json(['message' => '缺少节点记录 ID'], 422);
            }
            $this->manager->delete($id);
            return response()->json(['status' => 'success', 'message' => '已删除并清理远程资源', 'data' => null]);
        } catch (CloudflareException $e) {
            return response()->json(['message' => SecretCipher::redact($e->getMessage())], 422);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager delete failed', ['error' => $message]);
            return response()->json(['message' => '删除失败：' . $message], 422);
        }
    }

    public function toggle(Request $request): JsonResponse
    {
        try {
            $id = (int) $request->input('id', 0);
            if ($id <= 0) {
                return response()->json(['message' => '缺少节点记录 ID'], 422);
            }
            $domain = $this->manager->toggle($id, $this->boolValue($request->input('enabled', true)));
            return response()->json([
                'status' => 'success',
                'message' => $domain->enabled ? '节点已启用' : '节点已停用',
                'data' => ['id' => $domain->id, 'enabled' => (bool) $domain->enabled],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager toggle failed', ['error' => $message]);
            return response()->json(['message' => '操作失败：' . $message], 422);
        }
    }

    public function redeploy(Request $request): JsonResponse
    {
        try {
            $id = (int) $request->input('id', 0);
            if ($id <= 0) {
                return response()->json(['message' => '缺少节点记录 ID'], 422);
            }
            $this->manager->redeploy($id, 'redeploy');
            return response()->json(['status' => 'success', 'message' => '重新部署任务已加入队列', 'data' => ['id' => $id]]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager redeploy failed', ['error' => $message]);
            return response()->json(['message' => '重新部署失败：' . $message], 422);
        }
    }

    public function redeployAll(): JsonResponse
    {
        try {
            $result = $this->manager->redeployAll('template_sync');
            $message = '已加入队列 ' . $result['queued'] . ' 个节点' . ($result['failed'] > 0 ? '，失败 ' . $result['failed'] . ' 个' : '');
            if ($result['failed'] > 0 && $result['queued'] === 0) {
                return response()->json(['message' => '批量部署入队失败：' . implode('；', $result['errors'])], 422);
            }
            return response()->json(['status' => 'success', 'message' => $message, 'data' => $result]);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager redeployAll failed', ['error' => $message]);
            return response()->json(['message' => '批量重新部署失败：' . $message], 422);
        }
    }

    public function syncToken(): JsonResponse
    {
        try {
            $result = $this->manager->syncServerToken();
            $message = '已向 ' . $result['queued'] . ' 个节点下发 Token 同步任务' . ($result['failed'] > 0 ? '，失败 ' . $result['failed'] . ' 个' : '');
            if ($result['failed'] > 0 && $result['queued'] === 0) {
                return response()->json(['message' => '同步 Token 入队失败：' . implode('；', $result['errors'])], 422);
            }
            return response()->json(['status' => 'success', 'message' => $message, 'data' => $result]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager syncToken failed', ['error' => $message]);
            return response()->json(['message' => '同步 Token 失败：' . $message], 422);
        }
    }

    public function settings(): JsonResponse
    {
        return response()->json([
            'data' => PluginSettings::all(),
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        try {
            $settings = PluginSettings::update($request->all());
            return response()->json([
                'status' => 'success',
                'message' => '通信与心跳设置已保存，重新部署后生效',
                'data' => $settings,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $message = SecretCipher::redact($e->getMessage());
            Log::error('CfNodeManager save settings failed', ['error' => $message]);
            return response()->json(['message' => '保存设置失败：' . $message], 422);
        }
    }

    public function logs(Request $request): JsonResponse
    {
        $domainId = (int) $request->query('domain_id', 0);
        $limit = (int) $request->query('limit', 100);
        $action = (string) $request->query('action', '');
        return response()->json([
            'data' => $this->manager->logs($domainId, $limit, $action),
        ]);
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value !== 0;
        }
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }
}
