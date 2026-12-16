<?php

use Illuminate\Support\Facades\Route;
use Plugin\CfNodeManager\Http\Controllers\NodeController;

$securePath = trim((string) admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key')))), '/');
$prefix = 'api/v2/' . ($securePath !== '' ? $securePath . '/' : '') . 'plugin/cf_node_manager';

Route::prefix($prefix)->middleware(['admin'])->group(function () {
    Route::get('/overview', [NodeController::class, 'overview']);
    Route::get('/records', [NodeController::class, 'records']);
    Route::post('/save', [NodeController::class, 'save']);
    Route::post('/delete', [NodeController::class, 'delete']);
    Route::post('/toggle', [NodeController::class, 'toggle']);
    Route::post('/redeploy', [NodeController::class, 'redeploy']);
    Route::post('/redeploy-all', [NodeController::class, 'redeployAll']);
    Route::post('/sync-token', [NodeController::class, 'syncToken']);
    Route::get('/settings', [NodeController::class, 'settings']);
    Route::post('/settings', [NodeController::class, 'saveSettings']);
    Route::get('/logs', [NodeController::class, 'logs']);
});
