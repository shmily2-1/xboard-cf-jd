# xboard-overrides

此目录保存接入完整版插件管理页面和稳定在线人数统计所需的 Xboard 覆写文件。

## admin.blade.php

基于 Xboard 原始 `resources/views/admin.blade.php`，仅在 `</head>` 前添加一段脚本：

- 拦截指向 `#/plugins/cf_node_manager/...` 的侧边栏链接，跳转到插件独立页面 `/{secure_path}/cf-node-manager`
- 如果直接打开该 hash 路径，也同样重定向到独立页面

### 接入方式

1. 将 `admin.blade.php` 放到 Xboard 覆写目录，例如 `/opt/xboard/overrides/resources/views/admin.blade.php`
2. 在 `compose.yaml` 添加只读挂载：

```yaml
volumes:
  - ./overrides/resources/views/admin.blade.php:/www/resources/views/admin.blade.php:ro
```

3. 执行 `docker compose up -d`
4. 后台侧边栏「CF 账号与节点」即打开完整版页面

如果后续升级 Xboard 镜像后后台视图有新字段，请把本文件中的脚本段重新合并到新版 `admin.blade.php`。未使用本覆写时，插件仍可使用原生 `admin_crud` 降级页面。

## ServerService.php

插件依赖该覆写提供稳定的去重在线人数与连接数统计：

- `processOnline` 将每个用户的 `expireAt:conn` 写入 Redis 哈希 `xboard_node_online:{type}:{id}`
- 在线 TTL 为 `max(300, server_push_interval * 5)`，默认至少 300 秒，用于匹配 Worker 120 秒在线状态心跳，避免活跃用户在两次心跳之间被误判离线
- `getOnlineSummary` 按用户去重统计仍有效的在线用户数和连接数，并清理过期条目

### 接入方式

1. 将 `ServerService.php` 放到 `overrides/app/Services/ServerService.php`
2. 在 `compose.yaml` 添加只读挂载：

```yaml
volumes:
  - ./overrides/app/Services/ServerService.php:/www/app/Services/ServerService.php:ro
```

3. 执行 `docker compose up -d`，并确认容器已重建或重启以加载新的 PHP 代码
4. 回滚时恢复原始 `app/Services/ServerService.php` 并重启容器

该覆写基于 Xboard（MIT）的 `App\Services\ServerService`，仅增加 Redis 在线哈希与 TTL 统计逻辑。
