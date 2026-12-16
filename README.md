# xboard-cf-jd

Xboard 的 Cloudflare 多账号 VLESS 节点管理插件：把多个 Cloudflare 账号下的域名节点（每个账号一个域名）统一交给 Xboard 管理，自动部署 `cmliu/edgetunnel` 多用户 Worker，并接入 Xboard 的节点、订阅、权限组、流量与在线统计链路。

插件代码代号：`cf_node_manager`  
当前版本：`2.1.1`

## 功能特性

- **多 Cloudflare 账号管理**：每个 Cloudflare 账号严格绑定一个域名（Zone）和一个 Xboard VLESS 节点，重复账号/主机名会被拒绝
- **自动部署**：保存后队列任务自动创建 Xboard `v2_server` 节点、Cloudflare KV Namespace、上传 edgetunnel Worker、设置每 3 分钟 Cron 心跳，并在活跃连接期间周期性上报在线状态心跳、绑定 Worker Custom Domain
- **流量与在线统计**：Worker 使用 Xboard 原生 `/api/v2/server/{user,push,report}` 接口做授权表拉取、流量上报、在线设备/连接上报
- **完整版管理页面**：独立自定义管理页面，包含统计卡片、节点表格、搜索、新增/编辑弹窗、实时部署日志、启用/停用、重新部署、删除
- **批量操作**：全部重新部署（同步最新 Worker 模板）、同步 Xboard `server_token` 到所有 Worker
- **安全存储**：Cloudflare API Token 与 Worker 管理密码使用 Laravel `APP_KEY` 加密存储，不回显、不写入日志
- **失败回滚与清理**：新节点部署失败自动回滚本次创建的资源；删除记录时同步清理 Cloudflare 自定义域、Worker、KV 与 Xboard 节点
- **原生 CRUD 降级**：未安装后台侧边栏跳转覆写时，插件仍保留原生 `admin_crud` 页面可操作

## 仓库结构

```text
.
├── README.md
├── dist/
│   └── cf_node_manager-2.1.1.zip        # 可直接上传到 Xboard 的插件包
├── plugins/
│   └── CfNodeManager/                  # 插件源码
│       ├── config.json                 # 配置、侧边栏菜单、原生 CRUD 声明
│       ├── Plugin.php
│       ├── Http/Controllers/
│       ├── Jobs/
│       ├── Models/
│       ├── Services/
│       ├── database/migrations/
│       ├── resources/views/admin/manager.blade.php  # 完整版独立管理页面
│       ├── resources/worker/edgetunnel.worker.js    # Worker 模板
│       └── routes/{api,web}.php
├── xboard-overrides/
│   ├── admin.blade.php                 # 带侧边栏跳转脚本的 Xboard 后台视图
│   ├── ServerService.php               # 去重在线人数统计与 300 秒在线 TTL 覆写
│   └── README.md
└── docs/
    ├── architecture.md                 # 架构、数据表与部署流程说明
    └── polling-optimization.md         # Worker 与 Xboard 通信频率优化说明
```

## 环境要求

- Xboard（Laravel 12 / PHP 8.2），已运行 Redis、Horizon 队列和调度器（官方镜像默认包含）
- Xboard 系统设置中已配置 `server_token`
- 插件配置 `xb_base` 为 Worker 可访问的 Xboard HTTPS 地址
- 可用的 Cloudflare API Token（建议窄权限、短有效期）

### Cloudflare API Token 建议权限

- Account → Workers Scripts: Edit
- Account → Workers KV Storage: Edit
- Account → Account Settings: Read
- Zone → Zone: Read
- Zone → Workers Routes: Edit（Workers Domains 自定义域绑定需要区域级 Workers 路由/自定义域写权限）

不要使用 Cloudflare 账号密码或 Global API Key。Token 在插件中使用 Laravel `APP_KEY` 对称加密后写入数据库。

## 安装

### 1. 上传安装插件

在 Xboard 管理后台 → 插件管理 → 上传 `dist/cf_node_manager-2.1.1.zip`，然后安装并启用 `cf_node_manager`。

### 2. 接入完整版自定义页面（可选，推荐）

完整版管理页面路由为 `/{secure_path}/cf-node-manager`。侧边栏菜单仍由 `admin_menus` 生成，需要给后台入口加一段跳转脚本：

1. 将本仓库 `xboard-overrides/admin.blade.php` 作为 Xboard `resources/views/admin.blade.php` 的覆写（或在现有 `admin.blade.php` 的 `</head>` 前加入其中的脚本）
2. 如果用 docker compose 部署，可在 `compose.yaml` 添加只读挂载，例如：

```yaml
volumes:
  - ./overrides/resources/views/admin.blade.php:/www/resources/views/admin.blade.php:ro
```

3. 重启或重载 Xboard 容器

未接入该覆写时，侧边栏进入的是插件保留的原生 CRUD 降级页面。

### 3. 接入在线统计覆写（推荐）

为了让 120 秒在线状态心跳下的用户/连接数准确，需要让 Xboard 使用本仓库的 `xboard-overrides/ServerService.php`：

1. 将 `ServerService.php` 放到覆写目录，例如 `/opt/xboard/overrides/app/Services/ServerService.php`
2. 在 `compose.yaml` 添加只读挂载：

```yaml
volumes:
  - ./overrides/app/Services/ServerService.php:/www/app/Services/ServerService.php:ro
```

3. 执行 `docker compose up -d` 并确认容器已重建或重启以加载新的 PHP 代码

该覆写提供去重在线人数/连接数统计，在线 TTL 默认至少 300 秒；如果未使用该覆写，Xboard 仍可能使用旧的在线统计逻辑，在线人数展示可能不准确。

### 4. 插件配置

在后台插件设置中确认：

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `xb_base` | `https://your-xboard.example.com` | Worker 调用的 Xboard 基址，请改为自己的 HTTPS 地址 |
| `xb_auth_ttl` | `60` | Worker 授权表缓存秒数（吊销/到期最多延迟该值） |
| `xb_auth_stale_max` | `180` | Xboard 不可用时允许使用旧授权表的最长秒数 |
| `xb_status_interval` | `120` | Worker 活跃连接在线状态心跳秒数（需小于 Xboard 在线统计 TTL 300 秒） |
| `worker_cron` | `*/3 * * * *` | Worker Cron 心跳表达式（默认每 3 分钟，小于 Xboard 离线阈值 300 秒） |
| `xb_flush_bytes` | `1048576` | Worker 向 Xboard 冲刷流量的字节阈值 |
| `worker_compat_date` | `2025-11-04` | Worker 上传时的 `compatibility_date` |

## 使用

进入后台侧边栏「CF 账号与节点」，点击「新增账号节点」填写：

- Cloudflare 账号别名
- Cloudflare API Token（创建必填；编辑时留空表示不修改）
- Cloudflare Account ID（可选；Token 可访问多个账号时填写，留空则自动解析唯一账号）
- Cloudflare 域名（Zone，需已接入该账号且状态 active）
- 节点主机名（Zone 下的子域或根域，将绑定为 Worker Custom Domain）
- Xboard 节点名称
- Xboard 权限组 ID（多个用逗号分隔）
- 是否启用节点

保存后先做同步预检（Token 校验、账号/Zone 校验、本地冲突检查），随后本地记录入队 `DeployCfNodeJob`，队列任务依次执行：

1. 创建 Xboard `v2_server` VLESS 节点（初始禁用）
2. 创建/复用 Cloudflare KV Namespace
3. 上传 edgetunnel Worker（含 `KV`、`MODE=multi`、`XB_BASE`、`XB_NODE_ID`、`XB_AUTH_TTL`、`XB_AUTH_STALE_MAX`、`XB_STATUS_INTERVAL`、`XB_FLUSH_BYTES`、`XB_TOKEN`、`ADMIN` 绑定）
4. 设置并回读 `*/3 * * * *` Cron 心跳
5. 绑定 Worker Custom Domain
6. 完成后启用 Xboard 节点（按记录启用状态写入 `enabled/show`）

节点列表每 3 秒自动刷新，可查看部署状态、步骤、在线状态、在线人数、流量和最近错误。完整版页面支持：

- 查看实时部署日志
- 单节点重新部署
- 启用/停用（更新 Xboard 节点 `enabled/show`，不删除 Worker）
- 编辑（修改名称、权限组、状态、Token；可勾选保存后重新部署）
- 删除（解绑自定义域、删除 Worker、删除 KV、删除 Xboard 节点、删除本地记录）
- 全部重新部署（同步最新 Worker 模板）
- 同步 Xboard Token（读取当前 `server_token` 重新上传所有 Worker）

## 后端 API

除侧边栏页面外，插件提供以下管理 API（全部经过 Xboard `admin` 中间件鉴权）：

```text
GET  /api/v2/{secure_path}/plugin/cf_node_manager/overview
GET  /api/v2/{secure_path}/plugin/cf_node_manager/records
POST /api/v2/{secure_path}/plugin/cf_node_manager/save
POST /api/v2/{secure_path}/plugin/cf_node_manager/delete
POST /api/v2/{secure_path}/plugin/cf_node_manager/toggle
POST /api/v2/{secure_path}/plugin/cf_node_manager/redeploy
POST /api/v2/{secure_path}/plugin/cf_node_manager/redeploy-all
POST /api/v2/{secure_path}/plugin/cf_node_manager/sync-token
GET  /api/v2/{secure_path}/plugin/cf_node_manager/logs
```

此外独立页面路由为 `GET /{secure_path}/cf-node-manager`（仅返回管理页面壳，数据接口仍需要管理员鉴权）。

## 安全说明

- Cloudflare Token 与每个域名随机生成的 Worker `ADMIN` 密码使用 Laravel `APP_KEY` 加密保存；请勿泄露 `.env` 或数据库
- 列表接口和编辑表单一律不返回 Token 明文；部署日志会脱敏 Token、Bearer、密码等值
- Worker 的 `XB_TOKEN` 来自 Xboard 当前 `server_token`，同一 Xboard 下所有节点共享
- 若修改 Xboard `server_token`，请使用「同步 Xboard Token」批量重新上传 Worker 绑定
- 卸载插件前请先在页面删除全部节点记录；直接禁用/卸载插件不会自动删除已创建的 Cloudflare 资源
- Cloudflare 服务条款可能限制代理/VPN 类用途，请根据自身合规要求评估使用场景

## 卸载与回滚

- 插件：后台插件管理 → 禁用 → 卸载（回滚插件自带三张数据表迁移并删除插件目录）；卸载前先删除全部节点记录以清理远程资源
- 完整版侧边栏覆写：恢复原始 `resources/views/admin.blade.php`，删除 compose 中对应挂载后重新 `docker compose up -d`
- 管理员 Token 与 Worker 模板升级：使用插件页面按钮即可；不建议随意删除 `cf_deploy_logs` 以便排查问题

## 开发与打包

插件命名空间为 `Plugin\CfNodeManager`，遵循 PSR-4 目录结构。打包时将 `plugins/CfNodeManager` 目录作为 zip 顶层目录：

```bash
python - <<'PY'
from pathlib import Path
import zipfile
root = Path('plugins/CfNodeManager')
with zipfile.ZipFile('dist/cf_node_manager-2.1.1.zip', 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for p in sorted(root.rglob('*')):
        if p.is_file():
            z.write(p, (Path('CfNodeManager') / p.relative_to(root)).as_posix())
PY
```

更多架构说明见 [docs/architecture.md](docs/architecture.md)。

## 致谢

- Worker 模板基于 [cmliu/edgetunnel](https://github.com/cmliu/edgetunnel)，版权归原作者及上游项目所有
- 管理后台覆写基于 [Xboard](https://github.com/cedar2025/Xboard)（MIT）
