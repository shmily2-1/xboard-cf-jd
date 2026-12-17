<?php

namespace Plugin\CfNodeManager\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CloudflareClient
{
    private const BASE_URL = 'https://api.cloudflare.com/client/v4';

    public function __construct(
        private readonly string $token,
        private readonly int $timeout = 35
    ) {
    }

    public function verifyToken(): array
    {
        $result = $this->request('GET', '/user/tokens/verify');
        $status = strtolower((string) ($result['status'] ?? ''));
        if ($status !== 'active') {
            throw new CloudflareException('Cloudflare API Token 未处于 active 状态：' . ($status ?: 'unknown'), 200);
        }
        return $result;
    }

    /**
     * 确保 Cloudflare 账号已初始化 workers.dev 子域。
     * 新账号未打开过 Workers & Pages 页面时 schedules 接口会返回 10063。
     */
    public function ensureWorkersSubdomain(string $accountId): string
    {
        $path = '/accounts/' . rawurlencode($accountId) . '/workers/subdomain';
        try {
            $result = $this->request('GET', $path);
            $existing = is_array($result) ? trim((string) ($result['subdomain'] ?? '')) : '';
            if ($existing !== '') {
                return $existing;
            }
        } catch (CloudflareException $e) {
            if ($e->httpStatus !== 404 && !$this->hasCfError($e, 10007)) {
                throw $e;
            }
        }

        $base = 'xb' . substr(hash('sha256', $accountId), 0, 10);
        $candidates = [$base];
        for ($i = 1; $i <= 3; $i++) {
            $candidates[] = $base . '-' . bin2hex(random_bytes(2));
        }

        $lastException = null;
        foreach ($candidates as $candidate) {
            try {
                $result = $this->request('PUT', $path, ['subdomain' => $candidate]);
                $created = is_array($result) ? trim((string) ($result['subdomain'] ?? '')) : '';
                return $created !== '' ? $created : $candidate;
            } catch (CloudflareException $e) {
                $lastException = $e;
                if ($e->httpStatus === 401 || $e->httpStatus === 403) {
                    break;
                }
            }
        }

        $detail = $lastException ? $lastException->getMessage() : '未知错误';
        throw new CloudflareException(
            '自动创建 Cloudflare workers.dev 子域失败：' . $detail
            . '。请确认 Token 具备 Workers Scripts Edit 权限，或登录 Cloudflare 控制台打开一次 Workers & Pages 页面以初始化 workers.dev 子域后重试',
            $lastException?->httpStatus ?? 403,
            $lastException?->cfErrors ?? []
        );
    }

    /**
     * 启用 Worker 的 workers.dev 路由；未启用时自定义域仍可访问，但 Cron 触发器不会被激活。
     */
    public function enableWorkerSubdomain(string $accountId, string $workerName): void
    {
        $this->request(
            'POST',
            '/accounts/' . rawurlencode($accountId) . '/workers/scripts/' . rawurlencode($workerName) . '/subdomain',
            ['enabled' => true, 'previews_enabled' => true]
        );
    }

    public function listAccounts(): array
    {
        $result = $this->request('GET', '/accounts', null, null, null, ['per_page' => 50]);
        return is_array($result) ? $result : [];
    }

    /**
     * 校验 Token 并解析唯一（或用户指定）的 Cloudflare Account。
     *
     * @return array{account_id: string, name: string, expires_at: ?string}
     */
    public function resolveAccount(?string $accountIdHint = null): array
    {
        $tokenInfo = $this->verifyToken();
        $accounts = $this->listAccounts();
        $hint = $accountIdHint !== null ? trim($accountIdHint) : '';

        if ($hint !== '') {
            foreach ($accounts as $account) {
                if (($account['id'] ?? '') === $hint) {
                    return [
                        'account_id' => (string) $account['id'],
                        'name' => (string) ($account['name'] ?? $account['id']),
                        'expires_at' => $tokenInfo['expires_on'] ?? null,
                    ];
                }
            }
            throw new CloudflareException('该 Token 无法访问指定的 Cloudflare Account ID：' . $hint, 403);
        }

        if (count($accounts) === 1) {
            $account = $accounts[0];
            return [
                'account_id' => (string) ($account['id'] ?? ''),
                'name' => (string) ($account['name'] ?? ($account['id'] ?? '')),
                'expires_at' => $tokenInfo['expires_on'] ?? null,
            ];
        }

        if (count($accounts) === 0) {
            throw new CloudflareException('该 Token 未返回任何可访问的 Cloudflare 账号，请检查 Token 的 Accounts 权限', 403);
        }

        throw new CloudflareException('该 Token 可访问多个 Cloudflare 账号，请填写 Cloudflare Account ID 后重试', 400);
    }

    public function listZones(string $zoneName, string $accountId): array
    {
        $result = $this->request('GET', '/zones', null, null, null, [
            'name' => $zoneName,
            'per_page' => 50,
        ]);

        if (!is_array($result)) {
            return [];
        }

        return array_values(array_filter($result, static function ($zone) use ($accountId, $zoneName) {
            $zoneAccountId = $zone['account']['id'] ?? null;
            return $zoneAccountId === $accountId && strtolower((string) ($zone['name'] ?? '')) === strtolower($zoneName);
        }));
    }

    public function findKvNamespace(string $accountId, string $namespaceId): ?array
    {
        try {
            $result = $this->request('GET', '/accounts/' . rawurlencode($accountId) . '/storage/kv/namespaces/' . rawurlencode($namespaceId));
            return is_array($result) ? $result : null;
        } catch (CloudflareException $e) {
            if ($e->httpStatus === 404) {
                return null;
            }
            throw $e;
        }
    }

    public function createKvNamespace(string $accountId, string $title): array
    {
        $result = $this->request(
            'POST',
            '/accounts/' . rawurlencode($accountId) . '/storage/kv/namespaces',
            ['title' => $title]
        );

        if (!is_array($result) || empty($result['id'])) {
            throw new CloudflareException('Cloudflare 未返回 KV Namespace ID', 200);
        }

        return $result;
    }

    public function deleteKvNamespace(string $accountId, string $namespaceId): void
    {
        try {
            $this->request(
                'DELETE',
                '/accounts/' . rawurlencode($accountId) . '/storage/kv/namespaces/' . rawurlencode($namespaceId)
            );
        } catch (CloudflareException $e) {
            if ($e->httpStatus === 404) {
                return;
            }
            throw $e;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $bindings
     */
    public function uploadWorker(
        string $accountId,
        string $workerName,
        string $source,
        array $bindings,
        string $compatibilityDate = '2025-11-04'
    ): array {
        $metadata = [
            'main_module' => '_worker.js',
            'compatibility_date' => $compatibilityDate,
            'observability' => [
                'enabled' => true,
                'head_sampling_rate' => 1,
                'logs' => [
                    'enabled' => true,
                    'invocation_logs' => true,
                    'destinations' => ['cloudflare'],
                    'head_sampling_rate' => 1,
                    'persist' => true,
                ],
            ],
            'bindings' => $bindings,
        ];

        $boundary = '----cfnode' . bin2hex(random_bytes(12));
        $metaJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $body = '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="metadata"' . "\r\n"
            . 'Content-Type: application/json' . "\r\n\r\n"
            . $metaJson . "\r\n"
            . '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="_worker.js"; filename="_worker.js"' . "\r\n"
            . 'Content-Type: application/javascript+module' . "\r\n\r\n"
            . $source . "\r\n"
            . '--' . $boundary . "--\r\n";

        $result = $this->request(
            'PUT',
            '/accounts/' . rawurlencode($accountId) . '/workers/scripts/' . rawurlencode($workerName),
            null,
            $body,
            'multipart/form-data; boundary=' . $boundary
        );

        return is_array($result) ? $result : [];
    }

    /**
     * @param array<int, array{cron: string}> $schedules
     */
    public function putSchedules(string $accountId, string $workerName, array $schedules): void
    {
        $this->request(
            'PUT',
            '/accounts/' . rawurlencode($accountId) . '/workers/scripts/' . rawurlencode($workerName) . '/schedules',
            null,
            json_encode($schedules, JSON_UNESCAPED_SLASHES),
            'application/json'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getSchedules(string $accountId, string $workerName): array
    {
        $result = $this->request(
            'GET',
            '/accounts/' . rawurlencode($accountId) . '/workers/scripts/' . rawurlencode($workerName) . '/schedules'
        );

        if (!is_array($result)) {
            return [];
        }

        if (isset($result['schedules']) && is_array($result['schedules'])) {
            return $result['schedules'];
        }

        return array_is_list($result) ? $result : [];
    }

    public function listWorkerDomains(string $accountId): array
    {
        $result = $this->request(
            'GET',
            '/accounts/' . rawurlencode($accountId) . '/workers/domains',
            null,
            null,
            null,
            ['per_page' => 100]
        );

        return is_array($result) ? $result : [];
    }

    public function attachWorkerDomain(string $accountId, string $zoneId, string $hostname, string $workerName): array
    {
        $result = $this->request(
            'PUT',
            '/accounts/' . rawurlencode($accountId) . '/workers/domains',
            [
                'zone_id' => $zoneId,
                'hostname' => $hostname,
                'service' => $workerName,
                'environment' => 'production',
            ]
        );

        return is_array($result) ? $result : [];
    }

    public function deleteWorkerDomain(string $accountId, string $domainId): void
    {
        try {
            $this->request(
                'DELETE',
                '/accounts/' . rawurlencode($accountId) . '/workers/domains/' . rawurlencode($domainId)
            );
        } catch (CloudflareException $e) {
            if ($e->httpStatus === 404) {
                return;
            }
            throw $e;
        }
    }

    public function deleteWorkerScript(string $accountId, string $workerName): void
    {
        try {
            $this->request(
                'DELETE',
                '/accounts/' . rawurlencode($accountId) . '/workers/scripts/' . rawurlencode($workerName)
            );
        } catch (CloudflareException $e) {
            if ($e->httpStatus === 404 || $this->hasCfError($e, 10007)) {
                return;
            }
            throw $e;
        }
    }

    private function hasCfError(CloudflareException $e, int $code): bool
    {
        foreach ($e->cfErrors as $error) {
            if ((int) ($error['code'] ?? 0) === $code) {
                return true;
            }
        }
        return false;
    }

    private function request(
        string $method,
        string $path,
        ?array $json = null,
        ?string $rawBody = null,
        ?string $contentType = null,
        array $query = []
    ): mixed {
        $url = self::BASE_URL . $path;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $pending = Http::withToken($this->token)
            ->acceptJson()
            ->timeout($this->timeout)
            ->connectTimeout(10)
            ->withoutRedirecting();

        // Windows PHP/OpenSSL may not ship a PEM bundle.
        // Keep peer and host verification enabled.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $pending->withOptions([
                'curl' => [
                    CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA,
                ],
            ]);
        }

        try {
            if ($rawBody !== null) {
                $response = $pending
                    ->withHeaders(['Content-Type' => $contentType ?: 'application/octet-stream'])
                    ->withBody($rawBody, $contentType ?: 'application/octet-stream')
                    ->send($method, $url);
            } elseif ($json !== null) {
                $response = $pending->asJson()->send($method, $url, ['json' => $json]);
            } else {
                $response = $pending->send($method, $url);
            }
        } catch (ConnectionException $e) {
            throw new CloudflareException('无法连接 Cloudflare API：' . $e->getMessage(), 0);
        } catch (\Throwable $e) {
            throw new CloudflareException('调用 Cloudflare API 失败：' . $e->getMessage(), 0);
        }

        return $this->handleResponse($response, $method . ' ' . $path);
    }

    private function handleResponse(Response $response, string $action): mixed
    {
        $status = $response->status();
        if ($status >= 200 && $status < 300 && ($status === 204 || trim((string) $response->body()) === '')) {
            return null;
        }
        $json = $response->json();

        if (!is_array($json)) {
            throw new CloudflareException('Cloudflare ' . $action . ' 返回无法解析的响应（HTTP ' . $status . '）', $status);
        }

        $success = ($json['success'] ?? false) === true;
        if ($success && $status >= 200 && $status < 300) {
            return $json['result'] ?? null;
        }

        $errors = is_array($json['errors'] ?? null) ? $json['errors'] : [];
        $parts = [];
        $codes = [];
        foreach ($errors as $error) {
            $code = (int) ($error['code'] ?? 0);
            $message = (string) ($error['message'] ?? '');
            if ($code !== 0) {
                $codes[] = $code;
            }
            $parts[] = ($code !== 0 ? 'code ' . $code . ': ' : '') . $message;
        }
        if (empty($parts)) {
            $parts[] = 'HTTP ' . $status;
        }

        $message = 'Cloudflare ' . $action . ' 失败（HTTP ' . $status . '）：' . implode('；', $parts);
        if (in_array(10405, $codes, true) || (in_array(403, [$status], true) && in_array(10405, $codes, true))) {
            $message .= '。该错误通常表示 Token 缺少区域级 Workers 路由/自定义域写权限；请补充权限，或到 Cloudflare 控制台 Workers → 服务 → 域 手动添加该主机名后重试';
        } elseif ($status === 401) {
            $message .= '。请检查 API Token 是否有效、是否过期';
        } elseif ($status === 403) {
            $message .= '。请检查 Token 权限是否包含 Workers Scripts、KV Storage、Zone 读取及自定义域所需权限';
        }

        throw new CloudflareException($message, $status, $errors);
    }
}
