<?php

namespace Plugin\CfNodeManager\Services;

use Illuminate\Support\Facades\DB;

class PluginSettings
{
    public static function defaults(): array
    {
        return [
            'xb_base' => 'https://your-xboard.example.com',
            'xb_auth_ttl' => 60,
            'xb_auth_stale_max' => 180,
            'xb_traffic_flush_interval' => 600,
            'xb_status_interval' => 120,
            'worker_cron' => '*/3 * * * *',
            'worker_compat_date' => '2025-11-04',
        ];
    }

    public static function all(): array
    {
        $values = self::defaults();
        $config = self::rawConfig();
        if (is_array($config)) {
            foreach ($values as $key => $default) {
                if (array_key_exists($key, $config) && $config[$key] !== null && $config[$key] !== '') {
                    $values[$key] = $config[$key];
                }
            }
        }

        return $values;
    }

    /**
     * 更新插件配置。当前主要供管理页面的「通信设置」使用。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function update(array $input): array
    {
        $current = self::all();

        $base = self::normalizeBaseUrl((string) ($input['xb_base'] ?? $current['xb_base']));
        $authTtl = self::intRange($input['xb_auth_ttl'] ?? $current['xb_auth_ttl'], 5, 3600, '授权缓存秒数');
        $staleMax = self::intRange($input['xb_auth_stale_max'] ?? $current['xb_auth_stale_max'], 5, 7200, '旧授权表容忍秒数');
        if ($staleMax < $authTtl) {
            throw new \InvalidArgumentException('旧授权表容忍秒数不能小于授权缓存秒数');
        }
        $statusInterval = self::intRange($input['xb_status_interval'] ?? $current['xb_status_interval'], 30, 290, '在线状态心跳秒数');
        $trafficFlushInterval = self::intRange($input['xb_traffic_flush_interval'] ?? $current['xb_traffic_flush_interval'], 60, 86400, '流量上报间隔秒数');

        $cron = trim((string) ($input['worker_cron'] ?? $current['worker_cron']));
        if ($cron === '' || strlen($cron) > 100 || count(preg_split('/\s+/', $cron)) !== 5) {
            throw new \InvalidArgumentException('Cron 表达式格式无效，应为 5 段表达式，例如 */3 * * * *');
        }

        $compatDate = trim((string) ($input['worker_compat_date'] ?? $current['worker_compat_date']));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $compatDate)) {
            throw new \InvalidArgumentException('Worker compatibility_date 格式应为 YYYY-MM-DD');
        }

        $values = array_merge($current, [
            'xb_base' => $base,
            'xb_auth_ttl' => $authTtl,
            'xb_auth_stale_max' => $staleMax,
            'xb_traffic_flush_interval' => $trafficFlushInterval,
            'xb_status_interval' => $statusInterval,
            'worker_cron' => $cron,
            'worker_compat_date' => $compatDate,
        ]);

        $row = DB::table('v2_plugins')->where('code', 'cf_node_manager')->first();
        if (!$row) {
            throw new \RuntimeException('插件尚未安装，无法保存配置');
        }

        $existing = self::rawConfig();
        $raw = is_array($existing) ? array_merge($existing, $values) : $values;
        unset($raw['xb_flush_bytes']);
        DB::table('v2_plugins')->where('code', 'cf_node_manager')->update([
            'config' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => now(),
        ]);

        return self::all();
    }

    /**
     * 归一化 Xboard 根地址，支持用户输入不带协议的域名。
     */
    public static function normalizeBaseUrl(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            throw new \InvalidArgumentException('请填写 Xboard 面板根地址（例如 https://xb.example.com）');
        }
        if (!preg_match('#^https?://#i', $raw)) {
            $raw = 'https://' . $raw;
        }
        $raw = rtrim($raw, '/');
        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new \InvalidArgumentException('Xboard 根地址格式无效，请填写例如 https://xb.example.com');
        }
        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Xboard 根地址仅支持 http 或 https 协议');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Xboard 根地址不能包含用户名、密码、查询参数或锚点');
        }
        $path = isset($parts['path']) ? trim((string) $parts['path'], '/') : '';
        if ($path !== '') {
            throw new \InvalidArgumentException('请填写面板根地址，不要包含 /{secure_path} 等后台路径或子路径');
        }
        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        return $scheme . '://' . $host . $port;
    }

    private static function intRange(mixed $value, int $min, int $max, string $label): int
    {
        if (!is_numeric($value) || (int) $value != $value) {
            throw new \InvalidArgumentException($label . '必须为整数');
        }
        $number = (int) $value;
        if ($number < $min || $number > $max) {
            throw new \InvalidArgumentException($label . '必须在 ' . $min . ' 到 ' . $max . ' 之间');
        }
        return $number;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function rawConfig(): ?array
    {
        try {
            $row = DB::table('v2_plugins')->where('code', 'cf_node_manager')->first();
            if ($row && !empty($row->config)) {
                $config = json_decode((string) $row->config, true);
                return is_array($config) ? $config : null;
            }
        } catch (\Throwable $e) {
            // 插件尚未安装或读取配置失败时返回空
        }
        return null;
    }
}
