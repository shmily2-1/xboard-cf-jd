<?php

namespace Plugin\CfNodeManager\Services;

use Illuminate\Support\Facades\DB;
use Plugin\CfNodeManager\Models\CfDomain;

class XboardNodeManager
{
    /**
     * 与当前生产 VLESS/WS/TLS 节点一致的 protocol_settings 结构。
     */
    public static function protocolSettings(string $hostname): array
    {
        return [
            'tls' => 1,
            'tls_settings' => [
                'server_name' => $hostname,
                'allow_insecure' => false,
                'ech' => null,
            ],
            'flow' => null,
            'encryption' => [
                'enabled' => false,
                'encryption' => null,
                'decryption' => null,
            ],
            'network' => 'ws',
            'network_settings' => [
                'path' => '/',
                'headers' => [
                    'Host' => $hostname,
                ],
            ],
            'reality_settings' => null,
            'multiplex' => null,
            'utls' => [
                'enabled' => true,
                'fingerprint' => 'chrome',
            ],
        ];
    }

    public function createNode(CfDomain $domain, string $hostname, string $nodeName, array $groupIds): int
    {
        $now = date('Y-m-d H:i:s');
        $maxSort = (int) DB::table('v2_server')->max('sort');

        return (int) DB::table('v2_server')->insertGetId([
            'type' => 'vless',
            'code' => 'cf-xb-' . $domain->id,
            'parent_id' => null,
            'machine_id' => null,
            'group_ids' => json_encode(array_values(array_map('strval', $groupIds)), JSON_UNESCAPED_SLASHES),
            'route_ids' => '[]',
            'name' => $nodeName,
            'rate' => 1,
            'transfer_enable' => null,
            'u' => 0,
            'd' => 0,
            'tags' => '[]',
            'host' => $hostname,
            'port' => '443',
            'server_port' => 443,
            'protocol_settings' => json_encode(self::protocolSettings($hostname), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'show' => 0,
            'enabled' => 0,
            'sort' => $maxSort + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function updateNode(int $serverId, string $hostname, string $nodeName, array $groupIds, bool $enabled = false): void
    {
        if (!DB::table('v2_server')->where('id', $serverId)->exists()) {
            return;
        }

        DB::table('v2_server')->where('id', $serverId)->update([
            'name' => $nodeName,
            'group_ids' => json_encode(array_values(array_map('strval', $groupIds)), JSON_UNESCAPED_SLASHES),
            'host' => $hostname,
            'port' => '443',
            'server_port' => 443,
            'protocol_settings' => json_encode(self::protocolSettings($hostname), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'enabled' => $enabled ? 1 : 0,
            'show' => $enabled ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function setEnabled(int $serverId, bool $enabled): void
    {
        DB::table('v2_server')->where('id', $serverId)->update([
            'enabled' => $enabled ? 1 : 0,
            'show' => $enabled ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function deleteNode(?int $serverId): void
    {
        if (!$serverId) {
            return;
        }

        DB::table('v2_server')->where('id', $serverId)->delete();
    }

    public function exists(int $serverId): bool
    {
        return DB::table('v2_server')->where('id', $serverId)->exists();
    }

    /**
     * @return array{online: int, online_conn: int, is_online: bool, u: int, d: int}
     */
    public function status(?int $serverId): array
    {
        $empty = ['online' => 0, 'online_conn' => 0, 'is_online' => false, 'u' => 0, 'd' => 0];
        if (!$serverId) {
            return $empty;
        }

        try {
            $server = \App\Models\Server::find($serverId);
            if (!$server) {
                return $empty;
            }

            return [
                'online' => (int) ($server->online ?? 0),
                'online_conn' => (int) ($server->online_conn ?? 0),
                'is_online' => (bool) ($server->is_online ?? false),
                'u' => (int) ($server->u ?? 0),
                'd' => (int) ($server->d ?? 0),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }
}
