<?php

namespace Plugin\CfNodeManager;

use App\Services\Plugin\AbstractPlugin;

class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        // 管理端通过 config.json 的 admin_menus/admin_crud 暴露页面；
        // Cloudflare 部署与 Xboard 节点操作由插件自有 API 和队列任务完成。
    }
}
