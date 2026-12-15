# Worker 与 Xboard 通信频率优化（v2.1.0）

## 需求判断

Worker 与 Xboard 之间的常规通信分为四类：

| 通信 | 触发方式 | 是否适合降频 |
| --- | --- | --- |
| Cron 空心跳 `/api/v2/server/report` | Cloudflare Cron 触发，刷新节点 `last_check_at` | 适合，受 Xboard 300 秒离线阈值约束 |
| 在线状态 `/api/v2/server/report`（`alive`、`online`） | 连接首次建立、IP 变化、周期性心跳 | 适合，受 Xboard 在线统计 TTL 约束 |
| 授权表 `/api/v2/server/user` | 授权表缓存刷新 | 适合，代价是封禁/到期/套餐变更生效延迟 |
| 流量 `/api/v2/server/push` | 累计达到 1 MiB 或连接关闭时冲刷 | 不适合降频，影响计费准确性 |

本次只调整前三类，保留流量冲刷阈值与连接关闭时的最终冲刷。

## 默认参数与降幅

### Cron 心跳

- 之前：`* * * * *`，空闲单节点 60 次/小时（1440 次/天，约 5 次/5 分钟）。
- 现在：`*/3 * * * *`，空闲单节点 20 次/小时（480 次/天，约 1.67 次/5 分钟）。
- 降幅约 67%。Xboard 离线判定窗口为 300 秒，3 分钟周期留有约 120 秒余量。

### 在线状态心跳

- 之前：60 秒一次，活跃连接约 60 次/小时；加上 Cron 共约 120 次/小时（约 10 次/5 分钟）。
- 现在：`XB_STATUS_INTERVAL=120`，活跃连接约 30 次/小时；加上 Cron 约 50 次/小时（约 4.17 次/5 分钟）。
- 降幅约 58%。Xboard 侧在线 TTL 同步改为 `max(300, server_push_interval * 5)`。

Worker 内部把状态心跳定时器拆成 30 秒切片串联，累计达到配置间隔后再真正上报。实测在 Cloudflare Workers 中单次 120 秒 `setTimeout` 在 WebSocket 活动期间没有触发，而连续 30 秒切片可以稳定触发。

### 授权表缓存

- `XB_AUTH_TTL` 默认从 15 秒调整为 60 秒；稳定连接场景下 `/user` 请求频率最多可降低约 75%。
- `XB_AUTH_STALE_MAX` 默认从 60 秒调整为 180 秒；Xboard 短暂不可用时最多继续使用 3 分钟旧授权表。
- 代价：封禁、到期、套餐/权限变更正常最长约 60 秒生效；Xboard 不可用时最长约 180 秒。

## 实测验证方法

1. 确认 Worker 绑定：`XB_AUTH_TTL=60`、`XB_AUTH_STALE_MAX=180`、`XB_STATUS_INTERVAL=120`、`XB_FLUSH_BYTES=1048576`。
2. Cloudflare schedule 回读为 `*/3 * * * *`。
3. 部署 `xboard-overrides/ServerService.php` 并重启 Xboard 容器，使在线 TTL 生效。
4. 使用临时 Xboard 用户建立真实 VLESS WebSocket 连接，通过 Worker 转发到 `cp.cloudflare.com:80/generate_204`，保持连接 160 秒。
5. 读取 Redis 哈希 `xboard_node_online:vless:{node_id}` 中该用户的 `expireAt`：首次上报后为 `T+300`，120 秒后心跳更新为 `T+420`，确认周期心跳生效。
6. 测试完成后删除临时用户并清理临时在线条目。

## 回滚说明

- Worker 级回滚：将 `XB_STATUS_INTERVAL` 改回 60（或修改 Worker 默认值）并重新上传 Worker；将 schedule 改回 `* * * * *`；必要时把 `XB_AUTH_TTL`/`XB_AUTH_STALE_MAX` 改回 15/60。
- Xboard 级回滚：恢复原始 `app/Services/ServerService.php` 并重启容器；如保留覆写文件，可把 `$onlineTtl` 改回 180 秒。
- 插件页面「全部重新部署（同步最新模板）」会按照当前插件配置重新下发绑定和 Cron。
