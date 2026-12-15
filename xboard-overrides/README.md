# xboard-overrides

此目录保存接入完整版插件管理页面所需的最小 Xboard 后台视图覆写。

## admin.blade.php

基于 Xboard 原始 `resources/views/admin.blade.php`，仅在 `</head>` 前添加一段脚本：

- 拦截指向 `#/plugins/cf_node_manager/...` 的侧边栏链接，跳转到插件独立页面 `/{secure_path}/cf-node-manager`
- 如果直接打开该 hash 路径，也同样重定向到独立页面

## 使用方式

1. 将 `admin.blade.php` 放到 Xboard 覆写目录（例如 `/opt/xboard/overrides/resources/views/admin.blade.php`）
2. 在 `compose.yaml` 添加只读挂载：

```yaml
volumes:
  - ./overrides/resources/views/admin.blade.php:/www/resources/views/admin.blade.php:ro
```

3. `docker compose up -d` 重建容器
4. 后台侧边栏「CF 账号与节点」即打开完整版页面

如果后续升级 Xboard 镜像后后台视图有新字段，请把本文件中的脚本段重新合并到新版 `admin.blade.php`。未使用本覆写时，插件仍可使用原生 `admin_crud` 降级页面。
