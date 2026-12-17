# Cloudflare 多账号节点管理（cf_node_manager）

Xboard 功能插件：管理多个 Cloudflare 账号与域名节点，自动部署 `cmliu/edgetunnel` 多用户 Worker（VLESS/WS/TLS），并同步为 Xboard VLESS 节点、权限组、订阅和流量/在线统计链路。

## 绑定关系

每条记录严格对应：

- 1 个 Cloudflare 账号（`cf_accounts`，`cf_account_id` 唯一）
- 1 个已接入该账号的域名 Zone
- 1 个主机名 / Worker Custom Domain
- 1 个 Cloudflare KV Namespace、1 个 Worker 脚本、1 个 Cron 心跳（默认每 3 分钟）
- 1 个 Xboard `v2_server` VLESS 节点

同一 Cloudflare 账号不能重复添加第二条记录；同一主机名、同一 Zone 主机名也不允许冲突。

## 安装

1. Xboard 管理后台 → 插件管理 → 上传插件包（zip，小于 10MB）
2. 安装 `cf_node_manager`，然后启用
3. （完整版自定义页面启用）在 Xboard 的 `resources/views/admin.blade.php` 的 `</head>` 前注入侧边栏跳转脚本，或使用仓库提供的 `xboard-overrides/admin.blade.php` 覆写文件挂载到 `/www/resources/views/admin.blade.php`；然后刷新管理后台
4. 左侧菜单出现「CF 账号与节点」：完整版会跳转到插件独立管理页面 `/{secure_path}/cf-node-manager`；未注入脚本时降级到原生通用 CRUD 页面
5. 先确认 Xboard 系统设置已配置 `server_token`，并确认插件配置里的 `xb_base` 是 Worker 可访问的 Xboard HTTPS 基址（请填写实际可访问的地址）

## 管理页面

### 完整版自定义页面（v2.1.4）

独立页面路由：`/{secure_path}/cf-node-manager`（默认 `/<后台路径>/cf-node-manager`）。页面包含：

- 顶部统计卡片：节点记录、已部署、失败、在线节点、在线人数/连接、累计流量
- 搜索与节点表格：账号、Zone/主机名、Worker、部署状态/步骤、Xboard 节点、在线状态、流量、最近错误
- 新增/编辑弹窗：字段与原生表单一致，Token 输入后加密保存、不回显
- 行内操作：查看实时部署日志、重新部署、启用/停用、编辑、删除
- 批量操作：「全部重新部署（同步最新模板）」「同步 Xboard Token」（读取当前 `server_token` 重新上传所有 Worker）
- 通信设置弹窗：在页面直接填写或修改 Xboard 面板根地址（`xb_base`，支持 frp/内网穿透后的公网根地址）、授权缓存、在线心跳、Cron 和流量上报间隔，并可勾选保存后自动重新部署全部节点
- 每 3 秒自动刷新记录、统计与打开中的日志

页面是独立的无构建 HTML/CSS/JS，读取 Xboard 管理后台同源 localStorage 中的管理员 Token 调用插件 API；API 全部经过 Xboard `admin` 中间件校验。

### 原生 CRUD 降级页面

- 侧边栏菜单路径：`/plugins/cf_node_manager/manager`
- 由原生 `admin_crud` 通用组件渲染，支持列表/新增/编辑/删除；编辑时可勾选「保存后立即重新部署 Worker」重试
- 没有完整版的统计卡片、实时日志面板、批量操作按钮

## Cloudflare API Token 建议权限

建议单独创建窄权限 Token（短有效期）：

- Account → Workers Scripts: Edit
- Account → Workers KV Storage: Edit
- Account → Account Settings: Read（或可读取 Token 所属账号的权限）
- Zone → Zone: Read
- Zone → Workers Routes: Edit（若使用 Workers Domains 自定义域绑定，需要区域级 Workers 路由/自定义域写权限）

不要使用账号密码或 Global API Key。Token 保存时用 Laravel `APP_KEY` 对称加密写入插件表，列表接口和表单编辑场景不返回明文。

## 创建节点字段

- **Cloudflare 账号别名**：后台显示用
- **Cloudflare API Token**：创建必填；编辑时留空表示保持不变
- **Cloudflare Account ID（可选）**：Token 可访问多个账号时填写；留空则自动解析唯一账号
- **Cloudflare 域名（Zone）**：需已接入对应账号并 active；创建后不可改
- **节点主机名**：Zone 下主机名（子域或根域）；绑定 Worker Custom Domain；创建后不可改
- **Xboard 节点名称**、**权限组 ID**（逗号分隔）
- **启用节点**：关闭则 Xboard 节点 `enabled=0/show=0`，不进入用户订阅
- **保存后立即重新部署 Worker**：编辑时用于失败重试、模板刷新

保存后接口先做同步预检（Token 校验、账号解析、Zone 校验、本地冲突检查），通过后创建本地记录并投递 `DeployCfNodeJob` 队列任务。

## 部署步骤与失败处理

队列任务按顺序执行：

0. 检查并自动初始化 Cloudflare 账号的 `workers.dev` 子域（新账号未初始化时 `schedules` 接口会返回 10063）
1. 创建 Xboard `v2_server` VLESS 节点（初始禁用）
2. 创建（或复用）Cloudflare KV Namespace
3. 上传 Worker 脚本（含 `KV`、`MODE=multi`、`XB_BASE`、`XB_NODE_ID`、`XB_AUTH_TTL`、`XB_AUTH_STALE_MAX`、`XB_STATUS_INTERVAL`、`XB_TRAFFIC_FLUSH_INTERVAL`、`XB_TOKEN`、`ADMIN`）
3.1 启用 Worker 的 `workers.dev` 路由，激活 Cron 触发器
4. 设置并回读确认 Cron `*/3 * * * *`
5. 绑定 Worker Custom Domain
6. 完成后启用 Xboard 节点（按记录 `enabled` 决定 `enabled/show`）

新节点部署失败时，会回滚本次新建的自定义域、Worker、KV 和 Xboard 节点并在 `last_error`/`cf_deploy_logs` 记录脱敏错误。已有过成功部署的节点重新部署失败时不删除其远程资源，保留记录供重试。若 Cloudflare 返回 `10405`，通常是 Token 缺少区域级 Workers 路由/自定义域权限；可补权限，或在 Cloudflare 控制台 Workers → 服务 → 域 手动添加主机名后重试。

## 删除

删除记录时同步执行：解绑 Custom Domain → 删除 Worker 脚本（及其 schedules）→ 删除 KV Namespace → 删除 Xboard `v2_server` 记录 → 删除本地账号/域名记录。

如果中途某步失败，记录保留并标记 `failed`，`last_error` 写明失败步骤，可再次点击删除重试。删除日志仍保留在 `cf_deploy_logs`。

## 插件配置项

可以在管理页面点击「通信设置」直接修改以下配置；也可以在 Xboard 插件管理配置中修改。`xb_base` 支持填写公网面板地址、反向代理地址或 frp/Cloudflare Tunnel 映射后的 HTTPS 根地址（只填根地址，不要包含 `/{secure_path}` 后台路径）：修改 `xb_base` 或心跳参数后，需要重新部署既有 Worker 才会写入新的 binding；在「通信设置」中勾选「保存后重新部署全部节点」会自动触发。

- `xb_base`：Worker 调用的 Xboard 面板根地址（例如 `https://xb.example.com`；建议 HTTPS；frp 内网穿透填映射后的公网根地址）
- `xb_auth_ttl`：Worker 授权表缓存秒数，默认 `60`（吊销/到期最晚延迟约 60 秒生效）
- `xb_auth_stale_max`：Xboard 不可用时旧授权表最长容忍秒数，默认 `180`
- `xb_status_interval`：Worker 在线状态心跳秒数，默认 `120`（Xboard 在线状态 TTL 同步为 300 秒）
- `xb_traffic_flush_interval`：Worker 流量上报间隔秒数，默认 `600`（10 分钟，范围 60–86400）。Worker 在活跃连接存在期间按该间隔批量上报累计流量，不再设置字节阈值；连接关闭或出错时会立即执行最终冲刷，避免已结束连接的流量滞留在内存中
- `worker_cron`：Worker 的 Cron 心跳表达式，默认 `*/3 * * * *`（每 3 分钟一次，仍小于 Xboard 300 秒离线判定阈值）
- `worker_compat_date`：Worker `compatibility_date`，默认 `2025-11-04`

流量上报说明：每个活跃连接会在 Worker 内存中累计上下行字节，并在固定时间窗到期时统一写入 Xboard 待补报队列后推送；用户关闭连接时会触发一次最终上报。由于没有额外的字节安全上限，单次按时间窗口批量上报的数据量取决于该窗口内的实际流量；孤立实例被 Cloudflare 回收时，尚未上报的内存计数可能丢失。

## Windows SSL 兼容性

在 Windows 上使用 PHP cURL + OpenSSL 调用 Cloudflare API 时，如果 PHP 没有自带可用的 PEM CA 证书包，可能出现 `cURL error 60: SSL certificate problem: unable to get local issuer certificate`。`CloudflareClient::request()` 在 Windows 且 PHP 支持 `CURLSSLOPT_NATIVE_CA` 时启用 Windows 系统原生可信证书库，同时保持 HTTPS 证书与主机名校验、禁止自动跟随 HTTP 重定向；Linux 和 macOS 保持原有 CA 验证方式。该修复不需要关闭 `verify`，也不需要修改全局 PHP 配置。

## 日志与排查

- 每条记录列表显示部署状态、Xboard 节点在线状态、在线人数、最近错误
- 部署日志写入 `cf_deploy_logs`，可通过 `GET /api/v2/{secure_path}/plugin/cf_node_manager/logs?domain_id=<id>` 查询（管理员鉴权）
- 日志消息会过滤 Token/密码/Bearer 等敏感内容

## 卸载

先在管理页删除所有节点记录（清理远程 Cloudflare 资源与 Xboard 节点），再禁用并卸载插件。直接卸载只会回滚插件自己的数据表，已在 Cloudflare/Xboard 创建的资源需要按上述删除流程清理。

## 安全

- Cloudflare Token、Worker 管理密码均使用应用 `APP_KEY` 加密存储；不要泄露数据库或 `.env` 中的 `APP_KEY`
- Worker 的 `XB_TOKEN` 来自 Xboard `server_token`，所有节点共用同一个 Xboard 回调鉴权 token
- 备份文件包含上述密钥，请妥善保管
