# 架构与实现说明

## 1. 总体架构

```text
Xboard 管理后台（侧边栏「CF 账号与节点」）
  └─ 完整版独立页面 /{secure_path}/cf-node-manager
       └─ 插件管理 API（Xboard admin 中间件）
            ├─ cf_accounts / cf_domains / cf_deploy_logs
            ├─ CloudflareClient（Cloudflare API v4）
            ├─ XboardNodeManager（v2_server）
            ├─ DeployCfNodeJob（Horizon 队列）
            └─ WorkerDeployer（部署、回滚、删除）
                 └─ 每个节点一个 edgetunnel Worker + KV + Cron + Custom Domain

Xboard 原生节点 API /api/v2/server/{user,push,report}
  └─ 所有 Worker 使用同一个 XB_BASE 与 XB_TOKEN，通过 XB_NODE_ID 区分节点
```

## 2. 数据表

### cf_accounts

| 字段 | 说明 |
| --- | --- |
| `id` | 主键 |
| `name` | 账号别名 |
| `cf_account_id` | Cloudflare Account ID，唯一 |
| `token_ciphertext` | Cloudflare API Token，Laravel Crypt 加密 |
| `token_last4` | Token 尾号，仅用于展示 |
| `token_expires_at` | Token 过期时间（CF 返回时记录） |
| `status` | `pending`/`active`/`error`/`disabled` |
| `last_error` | 脱敏后的最近错误 |
| `last_verified_at` | 最近校验时间 |

### cf_domains

| 字段 | 说明 |
| --- | --- |
| `id` | 主键 |
| `account_id` | 关联 `cf_accounts.id`，唯一（1 账号 1 域名） |
| `zone_id` / `zone_name` | Cloudflare Zone |
| `hostname` | Worker Custom Domain 主机名，唯一 |
| `node_name` | Xboard 节点显示名 |
| `group_ids` | Xboard 权限组 ID JSON 数组 |
| `worker_name` | Worker 脚本名 |
| `kv_namespace_id` | Cloudflare KV Namespace ID |
| `worker_admin_ciphertext` | Worker `ADMIN` 密码加密值 |
| `xboard_server_id` | 对应 `v2_server.id`，唯一 |
| `cron_expression` | 默认 `*/3 * * * *` |
| `template_version` / `template_sha256` | Worker 模板版本与哈希 |
| `deploy_status` | `pending`/`deploying`/`active`/`failed`/`deleting` |
| `deploy_step` | 当前/最后步骤，用于排查与重试 |
| `last_error` | 最近错误（脱敏） |
| `enabled` | 节点启用状态（同步 Xboard `enabled/show`） |
| `deployed_at` / `last_verified_at` | 时间戳 |

### cf_deploy_logs

记录 `deploy` / `redeploy` / `template_sync` / `token_sync` / `rollback` / `delete` 等动作的步骤、状态、HTTP 状态与脱敏消息。

## 3. 部署流程

1. 保存记录时同步预检：
   - `GET /user/tokens/verify` 校验 Token
   - `GET /accounts` 解析唯一账号（或校验用户填写的 Account ID）
   - `GET /zones?name=...` 校验 Zone 属于该账号且状态 active
   - 检查 `cf_accounts.cf_account_id`、`cf_domains.hostname`、`v2_server.host` 冲突
2. 创建本地 `cf_accounts` / `cf_domains` 记录（状态 `pending`）
3. 投递 `DeployCfNodeJob` 到 Horizon `default` 队列
4. 队列任务步骤：
   - `workers_subdomain`：检查并自动初始化 Cloudflare 账号 `workers.dev` 子域（新账号未初始化时 schedules 会返回 10063）
   - `xboard_node`：创建（或复用）Xboard `v2_server` VLESS 节点，初始禁用
   - `kv_namespace`：复用或创建 KV Namespace
   - `worker_upload`：上传 Worker（multipart `metadata` + `_worker.js`）
   - `worker_subdomain`：启用 Worker 的 `workers.dev` 路由，否则 Cloudflare Cron 触发器不会激活
   - `cron_schedule`：`PUT .../schedules` 设置 `[{"cron":"*/3 * * * *"}]` 并回读
   - `custom_domain`：检查已有 Workers Domain，无冲突则绑定
   - `finalize`：更新模板哈希/部署时间，状态设为 `active`，按 `enabled` 更新节点可见性
5. 新节点首次部署失败时，回滚本次新建的自定义域、Worker、KV、Xboard 节点；已经 `active` 过的节点重新部署失败时保留原有资源，记录失败信息供重试

### 协议配置

新建的 Xboard 节点 `protocol_settings` 与 edgetunnel Worker 匹配：

- VLESS over WebSocket + TLS
- 端口 443，WebSocket path `/`，Host/SNI 为主机名
- uTLS `chrome`，encryption none

## 4. 删除流程

同步执行（接口请求内完成）：

1. 解绑该主机名对应的 Worker Custom Domain
2. 删除 Worker 脚本（同时移除 schedules）
3. 删除 KV Namespace
4. 删除 Xboard `v2_server` 记录
5. 删除本地记录

任一步失败会保留记录并标记 `failed`，`last_error` 写入失败原因，可再次删除重试。

## 5. 安全设计

- Cloudflare Token 与 Worker `ADMIN` 使用 Laravel `Crypt::encryptString` 加密存储（依赖 Xboard `.env` 的 `APP_KEY`）
- 列表 API 不返回 Token；编辑表单不预填 Token；日志写入前通过 `SecretCipher::redact` 替换已知密钥、`token=` 查询参数与 Bearer 值
- 管理 API 使用 Xboard `admin` 中间件校验 Sanctum 管理员令牌
- 独立管理页面是静态 HTML/CSS/JS Shell，不内嵌任何数据；页面 JS 从同源 localStorage 读取 `XBOARD_ACCESS_TOKEN` 调用受保护 API
- 队列任务通过缓存锁防止同一节点并发部署

## 6. 管理页面

完整版页面为无构建单文件 Blade 视图 `resources/views/admin/manager.blade.php`：

- 每 3 秒调用 `records` 与 `overview` 刷新
- 日志弹窗按 `domain_id` 拉取 `logs`，同样每 3 秒刷新
- 所有写操作调用对应 POST API；成功后刷新列表
- 页面所有动态文本使用转义函数渲染，避免日志或错误消息造成 XSS
- 侧边栏跳转通过 `xboard-overrides/admin.blade.php` 中的脚本实现，兼容 HashRouter 的 `#/plugins/cf_node_manager/...` 链接

## 7. 已知约束

- 每账号只能绑定一个域名节点（数据库唯一约束 + 预检双重限制）
- 自定义域绑定依赖 Cloudflare API 权限；若返回 `10405`，需要补充区域级 Workers 路由/自定义域写权限，或在 Cloudflare 控制台手动添加 Custom Domain 后重试
- Cloudflare KV 删除存在最终一致性延迟，刚删除后短时间回读可能仍可见
- 在线人数与流量展示来自 Xboard `Server` 模型；节点首次心跳前显示离线属于正常现象
- Worker 状态心跳内部以 30 秒切片串联定时器（兼容 Cloudflare Workers 单次定时器时长限制），默认每 120 秒上报一次活跃连接；Xboard 在线状态 TTL 为 300 秒
- 完整版侧边栏跳转依赖 `admin.blade.php` 覆写，Xboard 升级后如后台视图变化需要重新合并脚本
