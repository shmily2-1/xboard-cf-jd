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
            'xb_flush_bytes' => 1048576,
            'xb_status_interval' => 120,
            'worker_cron' => '*/3 * * * *',
            'worker_compat_date' => '2025-11-04',
        ];
    }

    public static function all(): array
    {
        $values = self::defaults();

        try {
            $row = DB::table('v2_plugins')->where('code', 'cf_node_manager')->first();
            if ($row && !empty($row->config)) {
                $config = json_decode((string) $row->config, true);
                if (is_array($config)) {
                    foreach ($values as $key => $default) {
                        if (array_key_exists($key, $config) && $config[$key] !== null && $config[$key] !== '') {
                            $values[$key] = $config[$key];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // 插件尚未安装或读取配置失败时使用默认值
        }

        return $values;
    }
}
