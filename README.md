# xboard-cf-jd

Xboard 的 Cloudflare 多账号 VLESS 节点管理插件，把多个 Cloudflare 账号下的域名节点统一接入 Xboard 管理，自动部署基于 [cmliu/edgetunnel](https://github.com/cmliu/edgetunnel) 的多用户 Worker，并打通 Xboard 的节点、订阅、权限组、流量统计和在线人数统计。

- 插件代码：`cf_node_manager`
- 当前版本：`2.1.4`
- 插件安装包：`dist/cf_node_manager-2.1.4.zip`
- 适用面板：[Xboard](https://github.com/cedar2025/Xboard)（Laravel 12 / PHP 8.2）

> 本项目通过 Cloudflare Workers + Xboard 原生节点接口实现真实 VLESS 节点，不使用本地自建 Shadowsocks 节点替代，也不模拟用户授权和流量上报流程。

---

## 目录

- [架构概览](#架构概览)
- [功能特性](#功能特性)
- [环境要求](#环境要求)
- [仓库结构](#仓库结构)
- [快速开始](#快速开始)
- [插件配置项](#插件配置项)
- [使用说明](#使用说明)
- [自动部署流程](#自动部署流程)
- [Xboard 后台覆写说明](#xboard-后台覆写说明)
- [Worker 与 Xboard 通信机制](#worker-与-xboard-通信机制)
- [后端管理 API](#后端管理-api)
- [数据表说明](#数据表说明)
- [安全说明](#安全说明)
- [常见问题与排查](#常见问题与排查)
- [升级、卸载与回滚](#升级卸载与回滚)
- [开发与打包](#开发与打包)
- [版本记录](#版本记录)
- [致谢与声明](#致谢与声明)

---

## 架构概览

```text
                 ┌──────────────────────────────────────────────┐
                 │              Xboard 管理后台                  │
                 │  侧边栏「CF 账号与节点」→ 独立管理页面          │
                 │  /{secure_path}/cf-node-manager               │
                 └──────────────────────┬───────────────────────┘
                                        │ 管理员 Token（Sanctum admin 中间件）
                                        ▼
                 ┌──────────────────────────────────────────────┐
                 │         cf_node_manager 插件管理 API          │
                 │  overview / records / save / delete / toggle  │
                 │  redeploy / redeploy-all / sync-token / logs  │
                 └───────┬───────────────────────┬──────────────┘
                         │                       │
                         ▼                       ▼
              ┌────────────────────┐   ┌─────────────────────────────┐
              │  Xboard 数据库      │   │   DeployCfNodeJob 队列任务   │
              │  cf_accounts       │   │  Xboard 节点 / Cloudflare    │
              │  cf_domains        │   │  KV / Worker / Cron / 域名   │
              │  cf_deploy_logs    │   └──────────────┬──────────────┘
              └────────────────────┘                  │
                                                      ▼
                                  ┌───────────────────────────────────┐
                                  │   Cloudflare 账号（每账号一域名）   │
                                  │  Worker (edgetunnel 多用户版)      │
                                  │  KV Namespace                      │
                                  │  Cron Trigger */3 * * * *          │
                                  │  Custom Domain → 节点主机名         │
                                  └─────────────────┬─────────────────┘
                                                    │ HTTPS WebSocket VLESS
                                                    ▼
                                  ┌───────────────────────────────────┐
                                  │           用户客户端               │
                                  │  通过 Xboard 订阅获取节点配置       │
                                  └─────────────────┬─────────────────┘
                                                    │
                                                    ▼
                                  ┌───────────────────────────────────┐
                                  │             Xboard                  │
                                  │  /api/v2/server/user  授权表        │
                                  │  /api/v2/server/push  流量上报      │
                                  │  /api/v2/server/report 心跳/在线    │
                                  │  Redis 在线哈希 + 去重在线人数       │
                                  └───────────────────────────────────┘
```

每个 Cloudflare 账号只能绑定一个 Zone（域名），每个 Zone 下的一个主机名对应一个 Xboard VLESS 节点、一个 Worker、一个 KV Namespace 和一条部署记录。

---

## 功能特性

### 多账号与节点管理

- 支持多个 Cloudflare 账号，每个账号严格绑定一个域名 Zone 和一个节点，数据库唯一约束与保存预检双重限制重复账号、重复主机名。
- 一条记录自动生成并持有：
  - Xboard `v2_server` VLESS 节点
  - Cloudflare KV Namespace
  - edgetunnel 多用户 Worker 脚本
  - Worker Cron 定时心跳
  - Worker Custom Domain 自定义域绑定
- 支持启用/停用节点，不删除远程资源；停用会同步更新 Xboard 节点 `enabled/show`。

### 完整版自定义管理页面

- 独立无构建单文件页面，路由 `/{secure_path}/cf-node-manager`。
- 顶部统计卡片：账号数、域名记录数、活跃/失败/等待/部署中数量、启用数、在线节点、在线人数、连接数、累计流量。
- 节点列表展示：账号、权限组、Zone、主机名、Worker、部署状态与步骤、Xboard 节点 ID、在线状态、在线人数、流量、更新时间、最近错误。
- 搜索、表格排序、每 3 秒自动刷新记录和统计。
- 新增/编辑弹窗：账号别名、Cloudflare API Token（加密保存、编辑不回显）、可选 Account ID、Zone、主机名、节点名称、权限组 ID、启用状态、编辑后是否立即重新部署。
- 行内操作：实时部署日志弹窗、重新部署、启用/停用、编辑、删除。
- 批量操作：全部重新部署（同步最新 Worker 模板）、同步 Xboard `server_token` 到所有 Worker。
- 日志弹窗按时间线展示 action、step、状态、HTTP 状态码、脱敏消息，并自动刷新。

### 自动部署与可靠清理

- 保存记录前同步预检 Cloudflare Token、账号、Zone 状态与本地冲突，不创建任何远程资源。
- 队列任务化部署，支持失败回滚：
  - 新节点首次部署失败时，回滚本次新建的自定义域、Worker、KV、Xboard 节点。
  - 已部署成功的节点重新部署失败时，保留远程资源并记录错误，可修复后重试。
- 删除记录时同步清理 Worker Custom Domain、Worker 脚本、KV Namespace、Xboard 节点和本地记录；中途失败会保留记录并标记失败原因。
- 自动初始化新 Cloudflare 账号的 `workers.dev` 子域并启用 Worker 脚本路由，解决新账号首次部署的 `10063` 错误和 Cron 不触发问题。

### 流量与在线统计

- Worker 通过 Xboard 原生服务端接口通信，所有节点共享同一个 Xboard `server_token`，通过 `XB_NODE_ID` 区分节点。
- 按连接用户 UUID 校验授权表，支持套餐、权限组、到期、封禁等由 Xboard 统一控制。
- 流量达到阈值（默认 1 MiB）或连接关闭时冲刷上报，避免计费丢量。
- 在线状态按连接和设备 IP 上报，Xboard 通过 Redis 哈希按用户去重统计在线人数和连接数。
- 支持多用户同时在线，在线 TTL 与 Worker 心跳间隔匹配，活跃长连接不会误掉线。

### 通信频率优化

- Cron 节点心跳默认每 3 分钟一次，空闲节点请求量比每分钟一次下降约 67%。
- 在线状态心跳默认每 120 秒一次，活跃节点综合请求量下降约 58%。
- 授权表缓存默认 60 秒，Xboard 不可用时许可旧缓存最长 180 秒。
- Worker 内部使用 30 秒切片串联定时器，确保 120 秒心跳在 Cloudflare Workers 中可靠触发。

### 安全与运维

- Cloudflare API Token 与每个节点的 Worker 管理密码使用 Laravel `APP_KEY` 加密存储。
- 管理 API 需要 Xboard 管理员鉴权；列表和编辑接口不返回 Token 明文；部署日志会自动脱敏 Token、Bearer 与密码等敏感值。
- 支持批量同步 `server_token`，便于 Xboard 密钥轮换。
- 部署日志完整保留在 `cf_deploy_logs`，便于排查与审计。

---

## 环境要求

| 项目 | 要求 |
| --- | --- |
| Xboard | Laravel 12 / PHP 8.2，推荐官方镜像 |
| 队列与缓存 | Redis、Horizon 队列正常运行的官方环境 |
| 插件目录 | 可写，默认挂载在容器 `/www/plugins` |
| Xboard 密钥 | 系统设置中已配置 `server_token` |
| 插件回调地址 | `xb_base` 必须是 Worker 可访问的 Xboard HTTPS 地址 |
| Cloudflare 权限 | 可创建和管理 Workers、KV、Zone 与 Workers Domains 的 API Token |
| 域名 | 域名 Zone 已接入对应 Cloudflare 账号且状态为 `active` |

### Cloudflare API Token 建议权限

建议创建窄权限、短有效期的 API Token，不要使用 Cloudflare 账号密码或 Global API Key：

- Account → Workers Scripts: Edit
- Account → Workers KV Storage: Edit
- Account → Account Settings: Read
- Zone → Zone: Read
- Zone → Workers Routes: Edit（Workers Domains 自定义域绑定需要区域级 Workers 路由/自定义域写权限）

Token 在插件中使用 Laravel `APP_KEY` 对称加密后保存到数据库；请妥善保护 Xboard 的 `.env` 与数据库备份。

---

## 仓库结构

```text
.
├── README.md
├── dist/
│   └── cf_node_manager-2.1.4.zip        # 可直接上传到 Xboard 的插件安装包
├── plugins/
│   └── CfNodeManager/                   # 插件源码
│       ├── config.json                  # 配置项、侧边栏菜单、原生 CRUD 声明
│       ├── Plugin.php                   # 插件入口
│       ├── Http/Controllers/
│       │   └── NodeController.php       # 管理 API 控制器
│       ├── Jobs/
│       │   └── DeployCfNodeJob.php      # 队列部署任务
│       ├── Models/
│       │   ├── CfAccount.php
│       │   ├── CfDomain.php
│       │   └── CfDeployLog.php
│       ├── Services/
│       │   ├── CloudflareClient.php     # Cloudflare API 封装
│       │   ├── CloudflareException.php
│       │   ├── NodeManager.php          # 业务编排与预检
│       │   ├── PluginSettings.php
│       │   ├── SecretCipher.php         # 凭据加密与日志脱敏
│       │   ├── WorkerDeployer.php       # 部署、回滚、删除流程
│       │   └── XboardNodeManager.php    # Xboard 节点 CRUD
│       ├── database/migrations/         # 三张插件数据表迁移
│       ├── resources/views/admin/
│       │   └── manager.blade.php        # 完整版独立管理页面
│       ├── resources/worker/
│       │   └── edgetunnel.worker.js     # 多用户 Worker 模板
│       └── routes/
│           ├── api.php
│           └── web.php
├── xboard-overrides/
│   ├── admin.blade.php                  # 后台侧边栏跳转脚本覆写
│   ├── ServerService.php                # 去重在线人数与 300 秒在线 TTL 覆写
│   └── README.md
└── docs/
    ├── architecture.md                  # 架构、数据表与部署流程
    └── polling-optimization.md          # Worker 与 Xboard 通信频率优化说明
```

---

## 快速开始

### 第一步：安装插件

在 Xboard 管理后台进入「插件管理」，上传 `dist/cf_node_manager-2.1.4.zip`，安装并启用 `cf_node_manager`。

插件会自动创建三张表：

- `cf_accounts`
- `cf_domains`
- `cf_deploy_logs`

### 第二步：接入完整版自定义页面（推荐）

完整版管理页面地址为：

```text
/{secure_path}/cf-node-manager
```

其中 `secure_path` 是 Xboard 后台路径。为了让侧边栏「CF 账号与节点」直接进入完整版页面，需要将仓库的 `xboard-overrides/admin.blade.php` 作为 Xboard `resources/views/admin.blade.php` 的覆写。

Docker Compose 部署示例：

```yaml
services:
  xboard:
    volumes:
      - ./overrides/resources/views/admin.blade.php:/www/resources/views/admin.blade.php:ro
```

重启或重载 Xboard 容器：

```bash
docker compose up -d
```

如果不使用该覆写，侧边栏仍会进入插件保留的原生通用 CRUD 页面，功能可用但界面较简单。

### 第三步：接入在线统计覆写（推荐）

为了让 120 秒在线心跳下的在线人数和连接数统计准确，建议同时使用 `xboard-overrides/ServerService.php`：

```yaml
services:
  xboard:
    volumes:
      - ./overrides/app/Services/ServerService.php:/www/app/Services/ServerService.php:ro
```

```bash
docker compose up -d
```

该覆写实现：

- Redis 哈希 `xboard_node_online:{type}:{id}` 按用户保存 `expireAt:conn`
- 在线 TTL 为 `max(300, server_push_interval * 5)`，默认至少 300 秒
- `getOnlineSummary` 按用户去重统计在线人数与总连接数，并清理过期条目

如果不使用该覆写，Xboard 可能仍使用旧在线统计逻辑，面板在线人数可能不准确。

### 第四步：配置插件

后台进入 `CF 账号与节点` 页面或插件设置，确认 `xb_base` 为 Worker 可访问的 Xboard HTTPS 地址，例如：

```text
https://your-xboard.example.com
```

同时在 Xboard 系统设置中确认已配置 `server_token`，并确认目标权限组已存在。

### 第五步：创建第一个节点

点击「新增账号节点」，填写：

- Cloudflare 账号别名
- Cloudflare API Token
- Cloudflare Account ID（可选；Token 只对应一个账号时可留空）
- Cloudflare 域名 Zone，例如 `example.com`
- 节点主机名，例如 `node1.example.com`（必须位于该 Zone 下）
- Xboard 节点名称，例如 `智能节点A1`
- Xboard 权限组 ID，例如 `1`（多个用逗号分隔）
- 是否启用节点

保存后会先执行同步预检，成功后创建本地记录并投递 `DeployCfNodeJob` 队列任务。等待列表中部署状态变为 `active`、步骤变为 `finalize`，即可在 Xboard 节点管理和用户订阅中看到该节点。

---

## 插件配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `xb_base` | `https://your-xboard.example.com` | Worker 调用 Xboard `/api/v2/server/*` 的基址，请改为自己的可访问 HTTPS 地址 |
| `xb_auth_ttl` | `60` | Worker 授权表缓存秒数；缓存越短封禁/到期生效越快，请求越多 |
| `xb_auth_stale_max` | `180` | Xboard 短暂不可用时允许继续使用旧授权表的最长秒数 |
| `xb_status_interval` | `120` | 活跃连接在线状态心跳间隔秒数；必须小于 Xboard 在线统计 TTL（300 秒） |
| `worker_cron` | `*/3 * * * *` | Worker Cron 表达式；需小于 Xboard 节点 300 秒离线判定阈值 |
| `xb_traffic_flush_interval` | `600` | 流量上报间隔秒数（60–86400）；按时间窗批量上报，连接关闭时仍会最终冲刷，不设字节阈值 |
| `worker_compat_date` | `2025-11-04` | Worker 上传使用的 `compatibility_date` |

### 参数调整建议

- 不建议将 Cron 周期调到超过 4 分钟，否则 Cloudflare 调度延迟可能导致节点被 Xboard 误判离线。
- 不建议将状态心跳间隔调到大于在线 TTL 的一半左右，否则长连接容易在两次心跳之间掉线。
- 若更看重封禁及时性，可将 `xb_auth_ttl` 调低到 30 秒，代价是 `/api/v2/server/user` 请求增加。
- 流量上报间隔默认 600 秒（10 分钟），可按需调整（60–86400 秒）。间隔越长，Xboard 流量统计和套餐用量更新越滞后；该版本不设字节阈值，连接关闭时会立即执行最终冲刷。若 Worker 实例被 Cloudflare 回收，内存中尚未上报的计数可能丢失，因此不建议把间隔设得过长。

---

## 使用说明

### 完整版管理页面

进入后台侧边栏「CF 账号与节点」后，页面功能包括：

- **统计卡片**：账号数、域名记录数、活跃/失败/等待/部署中数量、启用节点数、在线节点数、在线用户数、连接数、累计流量。
- **节点表格**：账号、权限组、Zone、主机名、Worker 名称、部署状态、部署步骤、Xboard 节点 ID、在线状态、在线人数、流量、更新时间、最近错误。
- **搜索与排序**：按主机名、节点名、账号等快速定位。
- **新增/编辑**：Token 输入后加密保存，不回显明文；编辑时可勾选保存后立即重新部署。
- **启用/停用**：同步修改 Xboard 节点 `enabled/show`，不会删除 Cloudflare 资源。
- **重新部署**：重新执行完整部署流程，复用已有 Xboard 节点、KV 和自定义域。
- **删除**：解绑 Custom Domain、删除 Worker、删除 KV、删除 Xboard 节点，再删除本地记录。
- **日志弹窗**：查看每个步骤的状态、HTTP 状态码、脱敏消息和错误信息。
- **批量操作**：
  - 「全部重新部署（同步最新模板）」：批量下发最新 Worker 模板。
  - 「同步 Xboard Token」：读取当前 `server_token`，重新上传所有 Worker 的 `XB_TOKEN` 绑定。

### 原生 CRUD 降级页面

未安装 `admin.blade.php` 覆写时，插件使用 `config.json` 中声明的原生 `admin_crud` 页面，保留相同的后端 API 和部署功能。

---

## 自动部署流程

队列任务 `DeployCfNodeJob` 调用 `WorkerDeployer::deploy()`，按顺序执行：

| 步骤 | 名称 | 说明 |
| --- | --- | --- |
| 0 | `workers_subdomain` | 检查 Cloudflare 账号是否已有 `workers.dev` 子域，没有则自动创建；避免新账号 schedules 接口返回 10063 |
| 1 | `xboard_node` | 创建 Xboard `v2_server` VLESS 节点（初始禁用）；重新部署时复用已有节点 |
| 2 | `kv_namespace` | 创建或复用 Cloudflare KV Namespace |
| 3 | `worker_upload` | 上传 edgetunnel 多用户 Worker 及全部绑定和密钥 |
| 3.1 | `worker_subdomain` | 启用 Worker 脚本的 `workers.dev` 路由，激活 Cron 触发器 |
| 4 | `cron_schedule` | 设置 Cron 表达式并回读确认，默认 `*/3 * * * *` |
| 5 | `custom_domain` | 检查或绑定 Workers Domain 自定义域到节点主机名 |
| 6 | `finalize` | 更新模板版本、哈希、部署时间、状态与 Xboard 节点启用状态 |

Worker 上传时写入以下绑定：

| 绑定名 | 类型 | 说明 |
| --- | --- | --- |
| `KV` | kv_namespace | 多用户授权缓存/配置用 KV Namespace |
| `MODE` | plain_text | 固定 `multi`，多用户模式 |
| `XB_BASE` | plain_text | Xboard 回调 HTTPS 基址 |
| `XB_NODE_ID` | plain_text | 对应的 Xboard `v2_server.id` |
| `XB_AUTH_TTL` | plain_text | 授权表缓存秒数 |
| `XB_AUTH_STALE_MAX` | plain_text | 旧授权表容忍秒数 |
| `XB_STATUS_INTERVAL` | plain_text | 在线状态心跳秒数 |
| `XB_TRAFFIC_FLUSH_INTERVAL` | plain_text | 流量上报间隔秒数，默认 600 |
| `XB_TOKEN` | secret_text | Xboard 当前 `server_token` |
| `ADMIN` | secret_text | 随机生成的 Worker 管理密码 |

### 失败回滚

- 记录首次部署且尚未激活时失败：按已创建标记删除本次新建的 Worker、KV、自定义域和 Xboard 节点。
- 记录已经 `active` 后重新部署失败：保留原有远程资源，把状态和错误信息写入记录与日志，供修复后重试。
- 常见失败原因会写入 `last_error` 和 `cf_deploy_logs`，包括 Token 权限不足、Zone 状态异常、主机名冲突、自定义域占用、Cloudflare API 403 等。

### 重新部署与模板同步

- 单节点「重新部署」复用已有 Xboard 节点、KV、自定义域和 Worker 名称。
- 「全部重新部署」会把插件内置的最新 Worker 模板与最新配置下发到所有节点。
- 修改 `server_token` 后，使用「同步 Xboard Token」批量更新所有 Worker 的 `XB_TOKEN`。

---

## Xboard 后台覆写说明

### `admin.blade.php`

基于 Xboard 原始后台视图，仅在 `</head>` 前加入一小段脚本：

- 拦截侧边栏指向 `#/plugins/cf_node_manager/...` 的链接，跳转到独立页面 `/{secure_path}/cf-node-manager`。
- 直接访问该 hash 路径时同样重定向到独立页面。
- 升级 Xboard 镜像后若后台视图变化，需要把脚本段重新合并到新版 `admin.blade.php`。

### `ServerService.php`

基于 Xboard `App\Services\ServerService`，增加 Redis 哈希在线统计逻辑：

- `processOnline` 为每个用户写入 `xboard_node_online:{type}:{id}`，值为 `过期时间:连接数`。
- 在线 TTL 默认 `max(300, server_push_interval * 5)` 秒。
- `getOnlineSummary` 读取并清理过期条目，返回 `[在线用户数, 在线连接数]`。
- 该覆写让插件管理页和 Xboard 节点模型的 `online`、`online_conn`、`is_online` 等统计在 120 秒心跳下保持准确。

---

## 内网穿透与面板根地址

如果 Xboard 所在机器没有公网 IP，或者通过 frp、Cloudflare Tunnel、反向代理提供给外网访问，只需要把插件的 `xb_base` 设置为 Worker 可访问的公网根地址：

```text
xb_base = https://xb.example.com
```

要求：

- 填写面板根地址，不要包含 `/{secure_path}` 后台路径，例如不要填 `https://xb.example.com/{secure_path}`。
- 使用带有效证书的 HTTPS，优先标准 443 端口；`http://` 仅建议在受控内网测试使用。
- 外部入口必须能访问 `/api/v2/server/user`、`/api/v2/server/push`、`/api/v2/server/report`。
- 如果入口启用了 Cloudflare Access，需要放行 `/api/v2/server/*`，Worker 不会走浏览器登录流程。
- 修改 `xb_base` 后，在页面「通信设置」勾选「保存后重新部署全部节点」，或手动点击「全部重新部署（同步最新模板）」，新地址才会写入已有 Worker。
- `server_token` 仍然来自 Xboard 系统设置，不需要填写管理员密码；它会被写入 Worker 的 `XB_TOKEN` 绑定。

---

## Worker 与 Xboard 通信机制

Worker 在请求生命周期和定时任务中使用 Xboard 原生服务端接口：

| 接口 | 方法 | 用途 | 触发时机 |
| --- | --- | --- | --- |
| `/api/v2/server/user` | GET | 拉取当前节点可用用户授权表 | 首个连接或授权缓存过期时 |
| `/api/v2/server/push` | POST | 上报用户上下行流量 | 时间窗 `XB_TRAFFIC_FLUSH_INTERVAL` 到期或连接关闭 |
| `/api/v2/server/report` | POST | 上报在线状态、设备、连接数、空心跳 | 首次连接、IP 变化、周期心跳、Cron |

默认时间参数：

- Cron 心跳：`*/3 * * * *`
- 在线状态心跳：`XB_STATUS_INTERVAL=120` 秒
- 授权表缓存：`XB_AUTH_TTL=60` 秒
- 旧授权表容忍：`XB_AUTH_STALE_MAX=180` 秒
- 流量上报间隔：`XB_TRAFFIC_FLUSH_INTERVAL=600` 秒（每 10 分钟批量上报，连接关闭时最终冲刷，不设字节阈值）

Worker 内部在线心跳使用连续 30 秒定时切片串联，避免 Cloudflare Workers 中单次超长 `setTimeout` 不触发的问题。更多分析见 [docs/polling-optimization.md](docs/polling-optimization.md)。

---

## 后端管理 API

除独立管理页面外，插件提供以下后端 API，全部经过 Xboard `admin` 中间件鉴权：

```text
GET  /api/v2/{secure_path}/plugin/cf_node_manager/overview
GET  /api/v2/{secure_path}/plugin/cf_node_manager/records
POST /api/v2/{secure_path}/plugin/cf_node_manager/save
POST /api/v2/{secure_path}/plugin/cf_node_manager/delete
POST /api/v2/{secure_path}/plugin/cf_node_manager/toggle
POST /api/v2/{secure_path}/plugin/cf_node_manager/redeploy
POST /api/v2/{secure_path}/plugin/cf_node_manager/redeploy-all
POST /api/v2/{secure_path}/plugin/cf_node_manager/sync-token
GET  /api/v2/{secure_path}/plugin/cf_node_manager/settings
POST /api/v2/{secure_path}/plugin/cf_node_manager/settings
GET  /api/v2/{secure_path}/plugin/cf_node_manager/logs
```

独立页面路由：

```text
GET /{secure_path}/cf-node-manager
```

该页面仅返回静态管理页面壳，页面 JS 从同源 `localStorage` 读取 Xboard 管理员令牌调用上述受保护 API。

---

## 数据表说明

### `cf_accounts`

保存 Cloudflare 账号记录：

- `name`：账号别名
- `cf_account_id`：Cloudflare Account ID（唯一）
- `token_ciphertext`：Laravel 加密后的 API Token
- `token_last4`：Token 尾号，仅用于界面展示
- `token_expires_at`：Token 到期时间
- `status` / `last_error` / `last_verified_at`：状态与最近校验信息

### `cf_domains`

保存节点域名与部署状态：

- `account_id`：关联 `cf_accounts.id`，唯一（每个账号一个域名节点）
- `zone_id` / `zone_name`：Cloudflare Zone
- `hostname`：节点主机名（唯一）
- `node_name`：Xboard 节点名称
- `group_ids`：Xboard 权限组 ID 数组
- `worker_name` / `kv_namespace_id` / `xboard_server_id`：远程资源标识
- `worker_admin_ciphertext`：Worker 管理密码加密值
- `cron_expression`：Cron 表达式，默认 `*/3 * * * *`
- `template_version` / `template_sha256`：Worker 模板版本与哈希
- `deploy_status` / `deploy_step` / `last_error`：部署状态与错误
- `enabled` / `deployed_at` / `last_verified_at`：节点启用与时间信息

### `cf_deploy_logs`

记录部署、重新部署、模板同步、Token 同步、回滚和删除等步骤日志，包含动作、步骤名称、状态、HTTP 状态码、脱敏消息和时间戳。

---

## 安全说明

- **Token 加密存储**：Cloudflare API Token 和 Worker `ADMIN` 密码使用 Laravel `APP_KEY` 对称加密保存；不要泄露 Xboard `.env` 与数据库备份。
- **不回显 Token**：管理页面列表和编辑接口不返回 Token 明文；编辑时 Token 留空表示保持不变。
- **日志脱敏**：部署日志会脱敏已知密钥、`token=` 查询参数和 Bearer 值，避免凭据进入日志。
- **`server_token` 轮换**：Worker 的 `XB_TOKEN` 来自 Xboard 当前 `server_token`。如果修改了 Xboard `server_token`，必须使用「同步 Xboard Token」重新上传所有 Worker，否则 Worker 调用 Xboard 接口会失败。
- **最小权限原则**：建议为 Cloudflare 创建窄权限、短有效期的 API Token，并定期轮换；不要使用账号密码或 Global API Key。
- **卸载清理**：直接禁用或卸载插件不会自动删除已创建的 Cloudflare Worker、KV、Custom Domain 和 Xboard 节点，应先通过页面删除全部节点记录。
- **合规提示**：Cloudflare 服务条款可能限制代理/VPN 类用途，请根据自身业务和所在地区法规合规评估使用场景；管理凭据和备份文件应妥善保管。

---

## 常见问题与排查

### 1. 部署报错 `code 10063: You need a workers.dev subdomain`

**原因**：新 Cloudflare 账号尚未初始化 `workers.dev` 子域。

**处理**：插件 v2.1.1 起会自动通过 Cloudflare API 创建子域。若仍失败，请确认 Token 具备 Workers Scripts Edit 权限，或登录 Cloudflare 控制台打开一次 Workers & Pages 页面初始化子域后重新部署。

### 2. 节点显示已部署，但一直离线、没有心跳

**原因**：Worker 的 `schedules` 设置成功但 Cron 未触发，通常是 Worker 脚本的 `workers.dev` 路由未启用，或 Cron 表达式周期超过 Xboard 300 秒离线阈值。

**处理**：升级到 v2.1.2 或更新版插件后重新部署；插件会自动启用 Worker 脚本的 `workers.dev` 路由。检查 `cf_deploy_logs` 中是否存在成功的 `worker_subdomain` 和 `cron_schedule` 步骤，并确认 Cron 为 `*/3 * * * *`。

### 3. 自定义域绑定失败，返回 `10405`

**原因**：Token 缺少区域级 Workers 路由/自定义域写权限，或主机名已被其他 Worker/路由占用。

**处理**：补充 Zone → Workers Routes: Edit 权限，或在 Cloudflare 控制台 Workers → 服务 → 域 中手动添加主机名后重试。先用 Cloudflare 控制台确认该主机名没有冲突的 Worker Route、Custom Domain 或 DNS 记录。

### 4. 用户客户端能看到节点但无法连接

排查顺序：

1. 确认插件记录为 `active`，Xboard 节点 `enabled=1`、`show=1`，且节点已在线。
2. 确认 Xboard 系统设置 `server_token` 与 Worker 中的 `XB_TOKEN` 一致；必要时点击「同步 Xboard Token」。
3. 确认节点主机名 HTTPS 可访问，例如 `curl -I https://node1.example.com/` 返回 200。
4. 在客户端更新/刷新订阅，确认使用的是最新节点配置。
5. 检查 Xboard 用户套餐/权限组是否包含该节点权限组，用户是否过期、封禁或流量耗尽。
6. 如自定义订阅在客户端缓存了旧配置，删除旧订阅重新导入。

### 5. 在线人数不准确或多人同时在线只显示一个

**原因**：未使用 `xboard-overrides/ServerService.php`，或者在线 TTL 与 Worker 状态心跳不匹配。

**处理**：按 [Xboard 后台覆写说明](#xboard-后台覆写说明) 接入 `ServerService.php` 并重启 Xboard；确认插件配置 `xb_status_interval=120`、在线 TTL 至少 300 秒。

### 6. 修改了 Xboard `server_token` 后用户全部无法连接

**原因**：Worker 仍持有旧 `XB_TOKEN`，无法拉取授权表。

**处理**：在插件管理页面点击「同步 Xboard Token」，等待日志出现 `token_sync` 成功，再让用户重试。

### 7. 删除节点时提示失败

**原因**：Cloudflare 自定义域、Worker 或 KV 删除接口可能因 Token 权限、资源已不存在或 Cloudflare 最终一致性暂时失败。

**处理**：查看日志中失败步骤；修复权限或等待片刻后在列表重新点击删除。KV 刚删除后短时间回读可能仍可见，属于正常最终一致性现象。

### 8. 升级 Xboard 镜像后侧边栏跳转失效

**原因**：`admin.blade.php` 覆写基于旧版后台视图，镜像升级后视图可能变化。

**处理**：将 `xboard-overrides/admin.blade.php` 中的跳转脚本重新合并到新版 `resources/views/admin.blade.php`，或暂时使用原生 CRUD 降级页面。

### 9. 如何确认部署真正成功

查看 `cf_deploy_logs` 最后几条日志，应依次包含：

```text
workers_subdomain success
xboard_node success
kv_namespace success
worker_upload success
worker_subdomain success
cron_schedule success（已回读确认）
custom_domain success
finalize success
```

并在 Xboard 节点管理确认节点启用、用户订阅已包含该节点、节点心跳正常更新。

### 10. Windows 环境报 cURL error 60 SSL 证书错误

**原因**：Windows 下的 PHP/OpenSSL 可能没有配置可用的 CA 证书包，导致验证 Cloudflare API HTTPS 证书时提示 `unable to get local issuer certificate (20)`。

**处理**：当前版本的 `CloudflareClient::request()` 已在 Windows 且 PHP 支持 `CURLSSLOPT_NATIVE_CA` 时启用 Windows 原生可信证书库，保留 HTTPS 证书和主机名校验并禁止自动跟随 HTTP 重定向；Linux 和 macOS 保持原有 CA 验证方式。无需关闭 SSL 校验，也不需要修改全局 `php.ini`。

---

## 升级、卸载与回滚

### 升级插件

1. 上传新版本 zip 并在 Xboard 插件管理执行升级。
2. 确认插件设置中的周期参数和新配置项。
3. 进入「CF 账号与节点」页面，对需要更新 Worker 模板或绑定的节点执行「重新部署」或「全部重新部署」。
4. 如果修改了 `server_token`，执行「同步 Xboard Token」。

### 卸载插件

1. 先进入插件页面删除全部节点记录，等待每条记录删除成功，确保远程 Worker、KV、自定义域和 Xboard 节点已清理。
2. 在 Xboard 插件管理禁用 `cf_node_manager`。
3. 执行卸载，插件会回滚 `cf_accounts`、`cf_domains`、`cf_deploy_logs` 迁移并删除插件目录。
4. 如使用了后台覆写，恢复原始 `resources/views/admin.blade.php` 与 `app/Services/ServerService.php`，删除 compose 中的对应挂载并重启 Xboard。

### 回滚说明

- 插件版本回滚：上传旧版插件包并重新安装/升级，必要时恢复旧版数据库备份。
- 后台页面覆写回滚：恢复备份的原始 `admin.blade.php`，重新执行 `docker compose up -d`。
- 在线统计覆写回滚：恢复原始 `ServerService.php` 并重启 Xboard 容器。
- Worker 配置回滚：在插件配置中恢复旧参数后点击「全部重新部署」；或使用旧模板重新上传对应 Worker。
- 操作前建议备份 Xboard 数据库、`.env`、插件目录和覆写文件；备份包含加密密钥，应按敏感文件保管。

---

## 开发与打包

插件命名空间为 `Plugin\CfNodeManager`，遵循 PSR-4 目录结构，无需前端构建步骤。

### 打包插件 zip

将 `plugins/CfNodeManager` 目录作为 zip 顶层目录打包：

```bash
python - <<'PY'
from pathlib import Path
import zipfile

root = Path('plugins/CfNodeManager')
out = Path('dist/cf_node_manager-2.1.4.zip')
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for p in sorted(root.rglob('*')):
        if p.is_file():
            z.write(p, (Path('CfNodeManager') / p.relative_to(root)).as_posix())
print('built', out)
PY
```

### 本地修改建议

- 修改 Worker 逻辑时，同步更新 `plugins/CfNodeManager/resources/worker/edgetunnel.worker.js` 与文档中的模板说明。
- 修改管理页面前端后，用 `node --check` 或浏览器检查内联 JS 语法。
- 修改 PHP 文件后执行 `php -l` 检查语法。
- 避免在仓库、zip 或日志中写入真实 Cloudflare Token、`server_token`、管理员密码、订阅链接或员工 SSH 凭据。

### 进一步文档

- [架构与部署流程](docs/architecture.md)
- [Worker 与 Xboard 通信频率优化](docs/polling-optimization.md)
- [Xboard 覆写安装说明](xboard-overrides/README.md)

---

## 版本记录

### v2.1.4

- 流量上报改为纯时间窗批量冲洗：新增 `xb_traffic_flush_interval`（默认 600 秒，范围 60–86400 秒），移除 `xb_flush_bytes` 字节阈值，不再按字节数触发上报，也不增加额外字节安全上限。
- Worker 维护活跃连接计量集合，按时间窗批量冲刷到既有待补报队列并上报 `/api/v2/server/push`；连接关闭或出错时仍立即执行最终冲刷。
- 时间调度使用 30 秒切片串联定时器，活跃连接到期后统一批量上报；多用户在同一时间窗到期时合并到一次推送，降低请求次数。
- 通信设置页面与插件配置同步改为「流量上报间隔（秒）」；重新部署已有节点后新绑定 `XB_TRAFFIC_FLUSH_INTERVAL` 生效。

### v2.1.3

- 管理页面新增「通信设置」弹窗，可直接配置并保存 `xb_base`、授权缓存、在线心跳、Cron、流量阈值和 compatibility_date。
- 新增 `GET/POST /api/v2/{secure_path}/plugin/cf_node_manager/settings` 管理接口。
- 支持填写 frp、内网穿透、反向代理后的 Xboard 公网根地址；`xb_base` 会自动补全 `https://` 并校验根路径。
- 支持保存设置后自动重新部署全部节点，使新的通信地址和 Worker 参数立即下发。

### v2.1.2

- 自动初始化 Cloudflare 账号 `workers.dev` 子域（修复 `10063`）。
- 自动启用 Worker 脚本 `workers.dev` 路由，修复 Cron 触发器不激活导致节点离线的问题。
- 完整部署流程增加 `workers_subdomain`、`worker_subdomain` 步骤并写入日志。

### v2.1.1

- 新增 `CloudflareClient::ensureWorkersSubdomain`，部署前检查/创建 workers.dev 子域。
- 增加部署失败提示，引导检查 Workers Scripts Edit 权限。

### v2.1.0

- Cron 心跳从每分钟调整为每 3 分钟，空闲请求量下降约 67%。
- 在线状态心跳从 60 秒调整为 120 秒，活跃节点综合请求量下降约 58%。
- 授权表缓存默认调整为 60 秒，旧授权表容忍调整为 180 秒。
- Worker 在线心跳改为 30 秒切片串联定时器，解决 Cloudflare Workers 中 120 秒单定时器不触发问题。
- Xboard 在线 TTL 调整为 300 秒。
- 插件版本更新为 2.1.0，安装包与文档同步更新。

### v2.0.0

- 新增完整版独立管理页面与后端 API：overview、records、save、delete、toggle、redeploy、redeploy-all、sync-token、logs。
- 新增发布日志、批量操作、表格式节点列表、搜索和统计卡片。
- 支持未接入侧边栏覆写时回退原生 CRUD 页面。
- 提供可直接上传的插件 zip 包。

### v1.0.0

- 初始版本：Cloudflare 多账号、单账号单域名单节点管理。
- 自动创建 Xboard VLESS 节点、Cloudflare KV、edgetunnel Worker、Cron 和 Custom Domain。
- 接入 Xboard 用户授权、流量上报和在线统计基础链路。

---

## 致谢与声明

- Worker 模板基于 [cmliu/edgetunnel](https://github.com/cmliu/edgetunnel)，版权归原作者及上游项目所有。
- 管理后台覆写基于 [Xboard](https://github.com/cedar2025/Xboard)（MIT），仅增加侧边栏跳转脚本和在线统计逻辑。
- 本项目按现状提供，不保证适用于所有 Xboard 版本、Cloudflare 账号类型或地区网络环境；部署前请阅读并遵守 Cloudflare 服务条款及当地法律法规。
