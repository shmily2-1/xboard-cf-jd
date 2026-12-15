<?php

use Illuminate\Support\Facades\Route;

$securePath = trim((string) admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key')))), '/');
$pagePath = '/' . ($securePath !== '' ? $securePath . '/' : '') . 'cf-node-manager';
$apiBase = '/api/v2/' . ($securePath !== '' ? $securePath . '/' : '') . 'plugin/cf_node_manager';

Route::get($pagePath, function () use ($securePath, $apiBase) {
    return response()->view('CfNodeManager::admin.manager', [
        'securePath' => $securePath,
        'apiBase' => $apiBase,
        'adminUrl' => '/' . $securePath,
    ]);
})->middleware('web');
