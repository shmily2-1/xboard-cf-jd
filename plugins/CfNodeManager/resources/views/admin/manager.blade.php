<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex,nofollow" />
    <title>CF 账号与节点 · Xboard</title>
    <script>
        window.CF_NODE_CONFIG = {!! json_encode([
            'apiBase' => $apiBase,
            'adminUrl' => $adminUrl,
            'securePath' => $securePath,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    </script>
    @verbatim
    <style>
        :root {
            --bg: #f3f5f9;
            --panel: #ffffff;
            --line: #e4e8f0;
            --line-strong: #d6dce8;
            --text: #0f172a;
            --muted: #64748b;
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-soft: #eff6ff;
            --ok: #15803d;
            --ok-bg: #ecfdf5;
            --err: #b91c1c;
            --err-bg: #fef2f2;
            --warn: #b45309;
            --warn-bg: #fffbeb;
            --info: #0369a1;
            --info-bg: #f0f9ff;
            --shadow: 0 10px 30px rgba(15, 23, 42, .08);
            --radius: 14px;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            background: var(--bg);
            color: var(--text);
            font: 14px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", Arial, sans-serif;
            min-height: 100vh;
        }
        button, input, select, textarea { font: inherit; }
        a { color: var(--primary); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .topbar {
            background: #0b1220;
            color: #fff;
            padding: 16px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            position: sticky;
            top: 0;
            z-index: 20;
            box-shadow: 0 4px 18px rgba(2, 6, 23, .18);
        }
        .brand { display: flex; align-items: center; gap: 12px; min-width: 0; }
        .brand-mark {
            width: 36px; height: 36px; border-radius: 10px;
            background: linear-gradient(135deg, #38bdf8, #2563eb);
            display: grid; place-items: center; color: #fff; font-weight: 800; font-size: 15px;
            flex: none;
        }
        .brand h1 { margin: 0; font-size: 17px; font-weight: 700; letter-spacing: .2px; }
        .brand p { margin: 2px 0 0; font-size: 12px; color: #94a3b8; }
        .top-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .top-link {
            color: #dbeafe; font-size: 13px; padding: 8px 12px; border-radius: 9px;
            border: 1px solid rgba(148, 163, 184, .28); background: rgba(15, 23, 42, .3);
        }
        .top-link:hover { background: rgba(30, 41, 59, .85); text-decoration: none; }
        .page { max-width: 1440px; margin: 0 auto; padding: 22px 24px 60px; }
        .banner {
            display: none; align-items: center; justify-content: space-between; gap: 12px;
            padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; border: 1px solid;
        }
        .banner.show { display: flex; }
        .banner.error { background: var(--err-bg); border-color: #fecaca; color: #991b1b; }
        .banner.warn { background: var(--warn-bg); border-color: #fde68a; color: #92400e; }
        .stats {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .stat {
            background: var(--panel); border: 1px solid var(--line); border-radius: var(--radius);
            padding: 15px 16px; box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
            min-width: 0;
        }
        .stat .label { font-size: 12px; color: var(--muted); margin-bottom: 7px; display: flex; align-items: center; gap: 6px; }
        .stat .value { font-size: 25px; font-weight: 750; letter-spacing: -.5px; line-height: 1.15; }
        .stat .sub { font-size: 11px; color: var(--muted); margin-top: 6px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .stat.ok .value { color: var(--ok); }
        .stat.err .value { color: var(--err); }
        .stat.info .value { color: var(--primary); }
        .toolbar {
            background: var(--panel); border: 1px solid var(--line); border-radius: var(--radius);
            padding: 12px; margin-bottom: 14px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
        }
        .search {
            flex: 1 1 240px; min-width: 180px; height: 38px; border: 1px solid var(--line-strong);
            border-radius: 9px; padding: 0 12px; background: #fff; outline: none;
        }
        .search:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, .1); }
        .btn {
            height: 38px; padding: 0 14px; border-radius: 9px; border: 1px solid var(--line-strong);
            background: #fff; color: var(--text); cursor: pointer; display: inline-flex; align-items: center;
            justify-content: center; gap: 6px; font-weight: 600; font-size: 13px; white-space: nowrap;
            transition: background .15s, border-color .15s, opacity .15s;
        }
        .btn:hover { background: #f8fafc; border-color: #cbd5e1; }
        .btn:disabled { opacity: .55; cursor: not-allowed; }
        .btn.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        .btn.primary:hover { background: var(--primary-dark); }
        .btn.danger { color: var(--err); border-color: #fecaca; }
        .btn.danger:hover { background: #fef2f2; }
        .btn.small { height: 31px; padding: 0 10px; font-size: 12px; border-radius: 8px; }
        .btn.ghost { background: transparent; border-color: transparent; color: var(--muted); }
        .btn.ghost:hover { background: #f1f5f9; color: var(--text); }
        .table-wrap {
            background: var(--panel); border: 1px solid var(--line); border-radius: var(--radius);
            overflow: hidden; box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
        }
        .table-head-note { padding: 11px 16px; border-bottom: 1px solid var(--line); color: var(--muted); font-size: 12px; display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead th {
            text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .5px;
            color: var(--muted); padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid var(--line);
            white-space: nowrap;
        }
        tbody td { padding: 13px 14px; border-bottom: 1px solid #eef2f7; vertical-align: top; }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover { background: #fbfdff; }
        .cell-main { font-weight: 650; color: var(--text); word-break: break-word; }
        .cell-sub { font-size: 12px; color: var(--muted); margin-top: 3px; word-break: break-all; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }
        .badge {
            display: inline-flex; align-items: center; gap: 5px; padding: 2px 8px; border-radius: 999px;
            font-size: 11px; font-weight: 650; white-space: nowrap; border: 1px solid transparent;
        }
        .badge.ok { background: var(--ok-bg); color: var(--ok); border-color: #bbf7d0; }
        .badge.err { background: var(--err-bg); color: var(--err); border-color: #fecaca; }
        .badge.warn { background: var(--warn-bg); color: var(--warn); border-color: #fde68a; }
        .badge.info { background: var(--info-bg); color: var(--info); border-color: #bae6fd; }
        .badge.gray { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
        .dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; display: inline-block; }
        .pulse { animation: pulse 1.2s ease-in-out infinite; }
        @keyframes pulse { 0%,100% { opacity: 1; } 50% { opacity: .45; } }
        .actions { display: flex; flex-wrap: wrap; gap: 6px; }
        .error-text { color: var(--err); font-size: 12px; word-break: break-word; max-height: 60px; overflow: auto; }
        .empty { padding: 52px 20px; text-align: center; color: var(--muted); }
        .empty h3 { margin: 0 0 8px; color: var(--text); font-size: 16px; }
        .empty p { margin: 0 0 18px; font-size: 13px; }
        .modal-overlay {
            position: fixed; inset: 0; background: rgba(2, 6, 23, .5); z-index: 100;
            display: none; align-items: flex-start; justify-content: center; padding: 40px 16px;
            overflow: auto;
        }
        .modal-overlay.show { display: flex; }
        .modal {
            width: 100%; max-width: 640px; background: #fff; border-radius: 16px;
            box-shadow: 0 24px 70px rgba(2, 6, 23, .35); overflow: hidden;
        }
        .modal.wide { max-width: 860px; }
        .modal-head { padding: 18px 20px; border-bottom: 1px solid var(--line); display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .modal-head h2 { margin: 0; font-size: 17px; }
        .modal-head p { margin: 4px 0 0; color: var(--muted); font-size: 12px; word-break: break-all; }
        .modal-body { padding: 18px 20px; max-height: 70vh; overflow: auto; }
        .modal-foot { padding: 14px 20px; border-top: 1px solid var(--line); display: flex; justify-content: flex-end; gap: 8px; background: #fbfcfe; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .field { display: flex; flex-direction: column; gap: 6px; }
        .field.full { grid-column: 1 / -1; }
        .field label { font-size: 12px; font-weight: 650; color: #334155; }
        .field input[type="text"], .field input[type="password"], .field select, .field textarea {
            height: 38px; border: 1px solid var(--line-strong); border-radius: 9px; padding: 0 11px;
            width: 100%; outline: none; background: #fff;
        }
        .field textarea { height: auto; min-height: 80px; padding: 9px 11px; resize: vertical; }
        .field input:focus, .field textarea:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, .1); }
        .field input:disabled { background: #f1f5f9; color: #64748b; }
        .field .hint { font-size: 11px; color: var(--muted); line-height: 1.5; }
        .check { display: flex; align-items: flex-start; gap: 9px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; background: #f8fafc; }
        .check input { margin-top: 3px; }
        .check .t { font-weight: 650; font-size: 13px; }
        .check .h { color: var(--muted); font-size: 11px; margin-top: 2px; }
        .log-list { display: flex; flex-direction: column; gap: 10px; }
        .log-item { border: 1px solid var(--line); border-radius: 11px; padding: 11px 12px; background: #fff; }
        .log-item.failed { border-color: #fecaca; background: #fffafa; }
        .log-top { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; margin-bottom: 6px; }
        .log-time { font-size: 11px; color: var(--muted); margin-left: auto; white-space: nowrap; }
        .log-step { font-size: 12px; font-weight: 650; color: #334155; }
        .log-msg { font-size: 12px; color: #475569; word-break: break-word; white-space: pre-wrap; }
        .toast-wrap { position: fixed; right: 18px; bottom: 18px; z-index: 200; display: flex; flex-direction: column; gap: 8px; max-width: min(420px, calc(100vw - 36px)); }
        .toast {
            background: #0f172a; color: #fff; padding: 11px 14px; border-radius: 10px;
            box-shadow: var(--shadow); font-size: 13px; animation: toastIn .18s ease-out; word-break: break-word;
        }
        .toast.error { background: #991b1b; }
        .toast.ok { background: #14532d; }
        @keyframes toastIn { from { transform: translateY(8px); opacity: 0; } to { transform: none; opacity: 1; } }
        .confirm-box { max-width: 430px; }
        .spinner {
            width: 14px; height: 14px; border: 2px solid rgba(255,255,255,.35); border-top-color: currentColor;
            border-radius: 50%; animation: spin .7s linear infinite; display: inline-block;
        }
        .btn:not(.primary) .spinner { border-color: rgba(15, 23, 42, .18); border-top-color: var(--text); }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (max-width: 1120px) {
            .stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            table { min-width: 1020px; }
            .table-wrap { overflow-x: auto; }
        }
        @media (max-width: 700px) {
            .page { padding: 14px 12px 40px; }
            .topbar { padding: 12px 14px; }
            .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .form-grid { grid-template-columns: 1fr; }
            .modal-overlay { padding: 12px 8px; }
            .brand p { display: none; }
        }
    </style>
    @endverbatim
</head>
<body>
<div class="topbar">
    <div class="brand">
        <div class="brand-mark">CF</div>
        <div>
            <h1>CF 账号与节点</h1>
            <p>Cloudflare × Xboard 多账号 · edgetunnel VLESS 节点管理</p>
        </div>
    </div>
    <div class="top-actions">
        <a class="top-link" id="backAdminLink" href="#">← 返回 Xboard 后台</a>
        <button class="btn" id="refreshBtn" type="button">刷新</button>
    </div>
</div>

<div class="page">
    <div id="banner" class="banner"></div>

    <div class="stats" id="stats">
        <div class="stat"><div class="label">节点记录</div><div class="value" id="statDomains">-</div><div class="sub" id="statEnabled">已启用 -</div></div>
        <div class="stat ok"><div class="label">已部署</div><div class="value" id="statActive">-</div><div class="sub">Worker / Cron / 域名已就绪</div></div>
        <div class="stat err"><div class="label">失败</div><div class="value" id="statFailed">-</div><div class="sub">可查看错误并重试</div></div>
        <div class="stat info"><div class="label">在线节点</div><div class="value" id="statOnlineNodes">-</div><div class="sub" id="statDeploying">部署中 - · 等待 -</div></div>
        <div class="stat"><div class="label">在线人数 / 连接</div><div class="value" id="statOnlineUsers">-</div><div class="sub" id="statOnlineConn">连接数 -</div></div>
        <div class="stat"><div class="label">累计流量</div><div class="value" id="statTraffic">-</div><div class="sub" id="statTrafficSplit">上行 - · 下行 -</div></div>
    </div>

    <div class="toolbar">
        <input class="search" id="searchInput" type="search" placeholder="搜索账号、Zone、主机名、节点名、Worker 或错误..." />
        <button class="btn primary" id="addBtn" type="button">＋ 新增账号节点</button>
        <button class="btn" id="redeployAllBtn" type="button">全部重新部署（同步最新模板）</button>
        <button class="btn" id="syncTokenBtn" type="button">同步 Xboard Token</button>
        <button class="btn" id="settingsBtn" type="button">通信设置</button>
    </div>

    <div class="table-wrap">
        <div class="table-head-note">
            <span id="recordSummary">加载中...</span>
            <span>Token 仅用于插件后端调用 Cloudflare，不会回显；日志中的密钥已脱敏</span>
        </div>
        <div id="tableContainer"></div>
    </div>
</div>

<!-- 新增 / 编辑弹窗 -->
<div class="modal-overlay" id="formModal">
    <div class="modal">
        <div class="modal-head">
            <div>
                <h2 id="formTitle">新增账号节点</h2>
                <p id="formSubtitle">每个 Cloudflare 账号只能绑定一个域名和一个 Xboard VLESS 节点</p>
            </div>
            <button class="btn ghost small" data-close="formModal" type="button">关闭</button>
        </div>
        <form id="nodeForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId" />
                <div class="form-grid">
                    <div class="field">
                        <label for="fieldAccountName">Cloudflare 账号别名 *</label>
                        <input type="text" id="fieldAccountName" maxlength="100" placeholder="例如：主力账号" required />
                    </div>
                    <div class="field">
                        <label for="fieldToken">Cloudflare API Token <span id="tokenReq" style="color:#dc2626">*</span></label>
                        <input type="password" id="fieldToken" autocomplete="new-password" placeholder="创建时必填；编辑留空表示不修改" />
                        <div class="hint" id="tokenHint">保存后加密存储，不会回显；建议使用窄权限、短有效期 Token</div>
                    </div>
                    <div class="field">
                        <label for="fieldAccountId">Cloudflare Account ID（可选）</label>
                        <input type="text" id="fieldAccountId" placeholder="令牌可访问多个账号时填写" />
                        <div class="hint">留空自动解析唯一可访问账号；创建后不可修改</div>
                    </div>
                    <div class="field">
                        <label for="fieldZone">Cloudflare 域名（Zone）*</label>
                        <input type="text" id="fieldZone" placeholder="example.com" required />
                        <div class="hint">需已接入对应账号且状态为 active；创建后不可修改</div>
                    </div>
                    <div class="field">
                        <label for="fieldHostname">节点主机名 *</label>
                        <input type="text" id="fieldHostname" placeholder="node.example.com 或 example.com" required />
                        <div class="hint">必须位于该 Zone 下，将绑定为 Worker Custom Domain；创建后不可修改</div>
                    </div>
                    <div class="field">
                        <label for="fieldNodeName">Xboard 节点名称 *</label>
                        <input type="text" id="fieldNodeName" maxlength="100" placeholder="CF-主力-VLESS" required />
                    </div>
                    <div class="field">
                        <label for="fieldGroups">Xboard 权限组 ID *</label>
                        <input type="text" id="fieldGroups" placeholder="1" value="1" required />
                        <div class="hint">多个权限组用逗号分隔，例如 1,2</div>
                    </div>
                    <div class="field full">
                        <label class="check" for="fieldEnabled">
                            <input type="checkbox" id="fieldEnabled" checked />
                            <span>
                                <span class="t">启用节点</span>
                                <span class="h" style="display:block">关闭后在 Xboard 订阅中隐藏该节点；创建后仍会部署 Worker，便于后续启用</span>
                            </span>
                        </label>
                    </div>
                    <div class="field full" id="redeployRow" style="display:none">
                        <label class="check" for="fieldRedeploy">
                            <input type="checkbox" id="fieldRedeploy" />
                            <span>
                                <span class="t">保存后立即重新部署 Worker</span>
                                <span class="h" style="display:block">用于部署失败重试、刷新模板或重新下发 Xboard server_token</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn" data-close="formModal" type="button">取消</button>
                <button class="btn primary" id="saveBtn" type="submit">保存</button>
            </div>
        </form>
    </div>
</div>

<!-- 日志弹窗 -->
<div class="modal-overlay" id="logsModal">
    <div class="modal wide">
        <div class="modal-head">
            <div>
                <h2>部署日志</h2>
                <p id="logsSubtitle"></p>
            </div>
            <div style="display:flex;gap:6px">
                <button class="btn small" id="logsRefreshBtn" type="button">刷新日志</button>
                <button class="btn ghost small" data-close="logsModal" type="button">关闭</button>
            </div>
        </div>
        <div class="modal-body">
            <div id="logsContainer" class="log-list"></div>
        </div>
    </div>
</div>

<!-- 通用确认弹窗 -->
<div class="modal-overlay" id="confirmModal">
    <div class="modal confirm-box">
        <div class="modal-head">
            <div>
                <h2 id="confirmTitle">确认操作</h2>
                <p id="confirmText"></p>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn" id="confirmCancel" type="button">取消</button>
            <button class="btn danger" id="confirmOk" type="button">确认</button>
        </div>
    </div>
</div>

<!-- 通信与心跳设置弹窗 -->
<div class="modal-overlay" id="settingsModal">
    <div class="modal">
        <div class="modal-head">
            <div>
                <h2>通信与心跳设置</h2>
                <p>Worker 通过该根地址调用 Xboard 的 /api/v2/server/user、/push、/report 接口</p>
            </div>
            <button class="btn ghost small" data-close="settingsModal" type="button">关闭</button>
        </div>
        <form id="settingsForm">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field full">
                        <label for="settingBase">Xboard 面板根地址（XB_BASE）*</label>
                        <input type="text" id="settingBase" placeholder="https://xb.example.com" required />
                        <div class="hint">填写 Cloudflare Worker 可访问的公网 HTTPS 根地址；如果使用 frpc/内网穿透，填映射后的公网根地址，不要包含 /{secure_path} 等后台路径。保存后需重新部署全部节点才会写入 Worker。</div>
                    </div>
                    <div class="field">
                        <label for="settingAuthTtl">授权缓存秒数（XB_AUTH_TTL）</label>
                        <input type="text" id="settingAuthTtl" inputmode="numeric" placeholder="60" />
                        <div class="hint">5 到 3600 秒；越短封禁/到期生效越快</div>
                    </div>
                    <div class="field">
                        <label for="settingStaleMax">旧授权表容忍秒数（XB_AUTH_STALE_MAX）</label>
                        <input type="text" id="settingStaleMax" inputmode="numeric" placeholder="180" />
                        <div class="hint">不能小于授权缓存秒数</div>
                    </div>
                    <div class="field">
                        <label for="settingStatusInterval">在线状态心跳秒数（XB_STATUS_INTERVAL）</label>
                        <input type="text" id="settingStatusInterval" inputmode="numeric" placeholder="120" />
                        <div class="hint">30 到 290 秒，必须小于 Xboard 300 秒在线 TTL</div>
                    </div>
                    <div class="field">
                        <label for="settingCron">Worker Cron 心跳表达式</label>
                        <input type="text" id="settingCron" placeholder="*/3 * * * *" />
                        <div class="hint">默认每 3 分钟，必须小于 5 分钟离线阈值</div>
                    </div>
                    <div class="field">
                        <label for="settingTrafficInterval">流量上报间隔（秒）</label>
                        <input type="text" id="settingTrafficInterval" inputmode="numeric" placeholder="600" />
                        <div class="hint">60 到 86400 秒，默认 600（10 分钟）；连接关闭时仍会最终冲刷，不设字节阈值</div>
                    </div>
                    <div class="field">
                        <label for="settingCompatDate">Worker compatibility_date</label>
                        <input type="text" id="settingCompatDate" placeholder="2025-11-04" />
                        <div class="hint">格式 YYYY-MM-DD</div>
                    </div>
                    <div class="field full">
                        <label class="check" for="settingsRedeploy">
                            <input type="checkbox" id="settingsRedeploy" checked />
                            <span>
                                <span class="t">保存后重新部署全部节点</span>
                                <span class="h" style="display:block">将新的 XB_BASE、心跳参数和 Worker 模板下发到已安装节点；仅修改参数也必须重新部署才会写入 Worker</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn" data-close="settingsModal" type="button">取消</button>
                <button class="btn primary" id="settingsSaveBtn" type="submit">保存设置</button>
            </div>
        </form>
    </div>
</div>

<div class="toast-wrap" id="toastWrap"></div>

@verbatim
<script>
(function () {
    'use strict';
    var CFG = window.CF_NODE_CONFIG || {};
    var API = CFG.apiBase || '';
    var state = {
        records: [],
        overview: {},
        logsDomainId: null,
        logs: [],
        logsTimer: null,
        refreshTimer: null,
        loading: false,
        busy: false
    };

    function $(id) { return document.getElementById(id); }
    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function getToken() {
        try {
            var raw = localStorage.getItem('XBOARD_ACCESS_TOKEN');
            if (!raw) return null;
            var obj = JSON.parse(raw);
            return obj && obj.value ? obj.value : null;
        } catch (e) { return null; }
    }
    function showToast(message, type) {
        var el = document.createElement('div');
        el.className = 'toast' + (type ? ' ' + type : '');
        el.textContent = message;
        $('toastWrap').appendChild(el);
        setTimeout(function () { el.remove(); }, type === 'error' ? 6500 : 3800);
    }
    function showBanner(message, type, withLogin) {
        var b = $('banner');
        if (!message) { b.className = 'banner'; b.textContent = ''; return; }
        b.className = 'banner show ' + (type || 'error');
        b.innerHTML = '<span>' + esc(message) + '</span>' +
            (withLogin ? '<a class="btn small" href="' + esc(CFG.adminUrl || '/') + '">去登录后台</a>' : '');
    }
    async function api(path, options) {
        options = options || {};
        var headers = { 'Accept': 'application/json' };
        var token = getToken();
        if (!token) {
            var e = new Error('未检测到管理员登录状态，请先登录 Xboard 后台后重新打开本页');
            e.auth = true;
            throw e;
        }
        headers['Authorization'] = token;
        if (options.body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }
        headers['Content-Language'] = 'zh-CN';
        var resp = await fetch(API + path, {
            method: options.method || 'GET',
            headers: headers,
            body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
            cache: 'no-store'
        });
        var data = null;
        try { data = await resp.json(); } catch (e) {}
        if (resp.status === 401 || resp.status === 403) {
            var ae = new Error((data && data.message) || '管理员鉴权失败，请重新登录 Xboard 后台');
            ae.auth = true;
            throw ae;
        }
        if (!resp.ok) {
            throw new Error((data && data.message) || ('请求失败 HTTP ' + resp.status));
        }
        return data || {};
    }

    function formatTime(ts) {
        if (!ts) return '-';
        try {
            return new Date(ts * 1000).toLocaleString('zh-CN', { hour12: false });
        } catch (e) { return String(ts); }
    }
    function formatBytes(n) {
        n = Number(n || 0);
        if (!isFinite(n) || n <= 0) return '0 B';
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var i = Math.min(units.length - 1, Math.floor(Math.log(n) / Math.log(1024)));
        return (n / Math.pow(1024, i)).toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
    }
    function statusMeta(status) {
        switch (status) {
            case 'active': return { label: '已部署', cls: 'ok' };
            case 'failed': return { label: '失败', cls: 'err' };
            case 'deploying': return { label: '部署中', cls: 'info pulse' };
            case 'deleting': return { label: '清理中', cls: 'info pulse' };
            case 'pending': return { label: '等待部署', cls: 'warn' };
            default: return { label: status || '未知', cls: 'gray' };
        }
    }
    function stepLabel(step) {
        var map = {
            created: '已创建记录', start: '开始', xboard_node: 'Xboard 节点', kv_namespace: 'KV Namespace',
            worker_upload: 'Worker 上传', cron_schedule: 'Cron 心跳', custom_domain: '自定义域',
            finalize: '完成启用', delete_start: '开始清理', delete_failed: '清理失败', delete_done: '清理完成',
            lock: '并发锁', queue: '任务入队'
        };
        return map[step] || step || '-';
    }
    function actionLabel(action) {
        var map = {
            deploy: '部署', redeploy: '重新部署', template_sync: '模板升级', token_sync: 'Token 同步',
            rollback: '回滚', delete: '删除'
        };
        return map[action] || action || '-';
    }
    function logStatusMeta(status) {
        if (status === 'success') return { label: '成功', cls: 'ok' };
        if (status === 'failed') return { label: '失败', cls: 'err' };
        return { label: status || '进行中', cls: 'info' };
    }
    function boolVal(v) { return v === true || v === 1 || v === '1'; }

    function renderStats() {
        var o = state.overview || {};
        $('statDomains').textContent = o.domains !== undefined ? o.domains : '-';
        $('statEnabled').textContent = '已启用 ' + (o.enabled !== undefined ? o.enabled : '-');
        $('statActive').textContent = o.active !== undefined ? o.active : '-';
        $('statFailed').textContent = o.failed !== undefined ? o.failed : '-';
        $('statOnlineNodes').textContent = o.online_nodes !== undefined ? o.online_nodes : '-';
        $('statDeploying').textContent = '部署中 ' + (o.deploying !== undefined ? o.deploying : '-') + ' · 等待 ' + (o.pending !== undefined ? o.pending : '-');
        $('statOnlineUsers').textContent = o.online_users !== undefined ? o.online_users : '-';
        $('statOnlineConn').textContent = '连接数 ' + (o.online_conn !== undefined ? o.online_conn : '-');
        $('statTraffic').textContent = formatBytes((Number(o.traffic_up || 0) + Number(o.traffic_down || 0)));
        $('statTrafficSplit').textContent = '上行 ' + formatBytes(o.traffic_up) + ' · 下行 ' + formatBytes(o.traffic_down);
    }

    function filteredRecords() {
        var q = ($('searchInput').value || '').trim().toLowerCase();
        if (!q) return state.records;
        return state.records.filter(function (r) {
            return ['account_name', 'cf_account_id', 'zone_name', 'hostname', 'node_name', 'worker_name', 'deploy_status', 'last_error', 'group_ids']
                .some(function (k) { return String(r[k] || '').toLowerCase().indexOf(q) >= 0; });
        });
    }

    function renderTable() {
        var container = $('tableContainer');
        var rows = filteredRecords();
        $('recordSummary').textContent = '共 ' + state.records.length + ' 条记录' + (rows.length !== state.records.length ? '，筛选后 ' + rows.length + ' 条' : '') + ' · 每 3 秒自动刷新';
        if (!rows.length) {
            container.innerHTML = '<div class="empty"><h3>' + (state.records.length ? '没有匹配的记录' : '还没有 Cloudflare 节点') + '</h3>' +
                '<p>' + (state.records.length ? '换一个关键词试试。' : '点击上方「新增账号节点」开始接入一个已添加域名的 Cloudflare 账号。') + '</p>' +
                '<button class="btn primary" type="button" onclick="document.getElementById(\'addBtn\').click()">＋ 新增账号节点</button></div>';
            return;
        }
        var html = '<table><thead><tr>' +
            '<th style="width:21%">节点 / 账号</th>' +
            '<th style="width:24%">域名 / Worker</th>' +
            '<th style="width:16%">部署 / Xboard</th>' +
            '<th style="width:14%">在线 / 流量</th>' +
            '<th style="width:15%">更新 / 错误</th>' +
            '<th style="width:10%">操作</th>' +
            '</tr></thead><tbody>';
        rows.forEach(function (r) {
            var st = statusMeta(r.deploy_status);
            var onlineCls = r.node_online ? 'ok' : 'gray';
            var onlineText = r.node_online ? '在线' : '离线';
            var errHtml = r.last_error ? '<div class="error-text">' + esc(r.last_error) + '</div>' : '<div class="cell-sub">无</div>';
            html += '<tr data-row-id="' + esc(r.id) + '">' +
                '<td>' +
                    '<div class="cell-main">#' + esc(r.id) + ' · ' + esc(r.node_name) + '</div>' +
                    '<div class="cell-sub">' + esc(r.account_name) + ' · <span class="mono">' + esc(r.cf_account_id || '-') + '</span></div>' +
                    '<div class="cell-sub">权限组 <span class="mono">' + esc(r.group_ids) + '</span>' + (r.enabled ? '' : ' · <span class="badge gray">已停用</span>') + '</div>' +
                '</td>' +
                '<td>' +
                    '<div class="cell-main mono">' + esc(r.hostname) + '</div>' +
                    '<div class="cell-sub">Zone：' + esc(r.zone_name) + '</div>' +
                    '<div class="cell-sub mono">' + esc(r.worker_name || '尚未生成 Worker') + '</div>' +
                '</td>' +
                '<td>' +
                    '<span class="badge ' + st.cls + '"><span class="dot"></span>' + esc(st.label) + '</span>' +
                    '<div class="cell-sub">步骤：' + esc(stepLabel(r.deploy_step)) + '</div>' +
                    '<div class="cell-sub">Xboard 节点：' + (r.xboard_server_id ? '#' + esc(r.xboard_server_id) : '未创建') + '</div>' +
                '</td>' +
                '<td>' +
                    '<span class="badge ' + onlineCls + '"><span class="dot"></span>' + onlineText + '</span>' +
                    '<div class="cell-sub">在线 ' + esc(r.online_users) + ' 人 / ' + esc(r.online_conn) + ' 连接</div>' +
                    '<div class="cell-sub">↑ ' + esc(formatBytes(r.traffic_up)) + ' · ↓ ' + esc(formatBytes(r.traffic_down)) + '</div>' +
                '</td>' +
                '<td>' +
                    '<div class="cell-sub" style="margin-top:0">' + esc(formatTime(r.updated_at)) + '</div>' +
                    '<div class="cell-sub">部署：' + esc(r.deployed_at ? formatTime(r.deployed_at) : '尚未完成') + '</div>' +
                    errHtml +
                '</td>' +
                '<td>' +
                    '<div class="actions">' +
                        '<button class="btn small" type="button" data-action="logs" data-id="' + esc(r.id) + '">日志</button>' +
                        '<button class="btn small" type="button" data-action="redeploy" data-id="' + esc(r.id) + '">重部署</button>' +
                        '<button class="btn small" type="button" data-action="toggle" data-id="' + esc(r.id) + '" data-enabled="' + (r.enabled ? '1' : '0') + '">' + (r.enabled ? '停用' : '启用') + '</button>' +
                        '<button class="btn small" type="button" data-action="edit" data-id="' + esc(r.id) + '">编辑</button>' +
                        '<button class="btn small danger" type="button" data-action="delete" data-id="' + esc(r.id) + '">删除</button>' +
                    '</div>' +
                '</td>' +
                '</tr>';
        });
        html += '</tbody></table>';
        container.innerHTML = html;
    }

    async function refresh(silent) {
        if (state.loading && silent) return;
        state.loading = true;
        if (!silent) $('refreshBtn').disabled = true;
        try {
            var results = await Promise.all([
                api('/records?current=1&pageSize=100'),
                api('/overview')
            ]);
            state.records = results[0].data || [];
            state.overview = results[1].data || {};
            showBanner('', '');
            renderStats();
            renderTable();
        } catch (e) {
            if (e && e.auth) {
                showBanner(e.message, 'error', true);
            } else {
                showBanner('刷新失败：' + (e && e.message ? e.message : '未知错误'), 'error', false);
            }
        } finally {
            state.loading = false;
            $('refreshBtn').disabled = false;
        }
    }

    function startRefreshTimer() {
        if (state.refreshTimer) clearInterval(state.refreshTimer);
        state.refreshTimer = setInterval(function () {
            refresh(true);
            if (state.logsDomainId !== null) loadLogs(true);
        }, 3000);
    }

    function findRecord(id) {
        id = Number(id);
        for (var i = 0; i < state.records.length; i++) {
            if (Number(state.records[i].id) === id) return state.records[i];
        }
        return null;
    }

    function openModal(id) { $(id).classList.add('show'); }
    function closeModal(id) { $(id).classList.remove('show'); }

    function openForm(record) {
        var isEdit = !!record;
        $('formTitle').textContent = isEdit ? '编辑账号节点' : '新增账号节点';
        $('formSubtitle').textContent = isEdit ? ('记录 #' + record.id + ' · ' + record.hostname + '（Zone 与主机名创建后不可修改）') : '每个 Cloudflare 账号只能绑定一个域名和一个 Xboard VLESS 节点';
        $('fieldId').value = isEdit ? record.id : '';
        $('fieldAccountName').value = isEdit ? (record.account_name || '') : '';
        $('fieldToken').value = '';
        $('tokenReq').style.display = isEdit ? 'none' : '';
        $('fieldToken').placeholder = isEdit ? '留空表示不修改现有 Token' : '粘贴 Cloudflare API Token';
        $('fieldAccountId').value = isEdit ? (record.cf_account_id || '') : '';
        $('fieldAccountId').disabled = isEdit;
        $('fieldZone').value = isEdit ? (record.zone_name || '') : '';
        $('fieldZone').disabled = isEdit;
        $('fieldHostname').value = isEdit ? (record.hostname || '') : '';
        $('fieldHostname').disabled = isEdit;
        $('fieldNodeName').value = isEdit ? (record.node_name || '') : '';
        $('fieldGroups').value = isEdit ? (record.group_ids || '') : '1';
        $('fieldEnabled').checked = isEdit ? boolVal(record.enabled) : true;
        $('fieldRedeploy').checked = false;
        $('redeployRow').style.display = isEdit ? '' : 'none';
        openModal('formModal');
        setTimeout(function () { $('fieldAccountName').focus(); }, 30);
    }

    async function submitForm(ev) {
        ev.preventDefault();
        if (state.busy) return;
        var id = Number($('fieldId').value || 0);
        var body = {
            account_name: $('fieldAccountName').value.trim(),
            cf_token: $('fieldToken').value.trim(),
            cf_account_id: $('fieldAccountId').value.trim(),
            zone_name: $('fieldZone').value.trim(),
            hostname: $('fieldHostname').value.trim(),
            node_name: $('fieldNodeName').value.trim(),
            group_ids: $('fieldGroups').value.trim(),
            enabled: $('fieldEnabled').checked
        };
        if (id > 0) {
            body.id = id;
            body.redeploy_now = $('fieldRedeploy').checked;
        }
        var btn = $('saveBtn');
        var old = btn.textContent;
        state.busy = true; btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> 保存中...';
        try {
            var res = await api('/save', { method: 'POST', body: body });
            closeModal('formModal');
            showToast((res && res.message) || '已保存', 'ok');
            await refresh(true);
            startRefreshTimer();
        } catch (e) {
            if (e && e.auth) showBanner(e.message, 'error', true);
            showToast((e && e.message) || '保存失败', 'error');
        } finally {
            state.busy = false; btn.disabled = false; btn.textContent = old;
        }
    }

    async function openSettings() {
        try {
            var res = await api('/settings');
            var d = res.data || {};
            $('settingBase').value = d.xb_base || '';
            $('settingAuthTtl').value = d.xb_auth_ttl !== undefined ? d.xb_auth_ttl : '';
            $('settingStaleMax').value = d.xb_auth_stale_max !== undefined ? d.xb_auth_stale_max : '';
            $('settingStatusInterval').value = d.xb_status_interval !== undefined ? d.xb_status_interval : '';
            $('settingCron').value = d.worker_cron || '';
            $('settingTrafficInterval').value = d.xb_traffic_flush_interval !== undefined ? d.xb_traffic_flush_interval : '';
            $('settingCompatDate').value = d.worker_compat_date || '';
            $('settingsRedeploy').checked = true;
            openModal('settingsModal');
        } catch (e) {
            if (e && e.auth) showBanner(e.message, 'error', true);
            showToast((e && e.message) || '加载设置失败', 'error');
        }
    }

    async function submitSettings(ev) {
        ev.preventDefault();
        if (state.busy) return;
        var body = {
            xb_base: $('settingBase').value.trim(),
            xb_auth_ttl: $('settingAuthTtl').value.trim(),
            xb_auth_stale_max: $('settingStaleMax').value.trim(),
            xb_status_interval: $('settingStatusInterval').value.trim(),
            worker_cron: $('settingCron').value.trim(),
            xb_traffic_flush_interval: $('settingTrafficInterval').value.trim(),
            worker_compat_date: $('settingCompatDate').value.trim()
        };
        var btn = $('settingsSaveBtn');
        var old = btn.textContent;
        state.busy = true; btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> 保存中...';
        try {
            var res = await api('/settings', { method: 'POST', body: body });
            var msg = (res && res.message) || '设置已保存';
            if ($('settingsRedeploy').checked) {
                var rr = await api('/redeploy-all', { method: 'POST', body: {} });
                if (rr && rr.message) msg += '；' + rr.message;
            }
            closeModal('settingsModal');
            showToast(msg, 'ok');
            await refresh(true);
            startRefreshTimer();
        } catch (e) {
            if (e && e.auth) showBanner(e.message, 'error', true);
            showToast((e && e.message) || '保存设置失败', 'error');
        } finally {
            state.busy = false; btn.disabled = false; btn.textContent = old;
        }
    }

    function openLogs(record) {
        state.logsDomainId = record.id;
        $('logsSubtitle').textContent = '#' + record.id + ' · ' + record.node_name + ' · ' + record.hostname;
        $('logsContainer').innerHTML = '<div class="cell-sub">加载日志中...</div>';
        openModal('logsModal');
        loadLogs(false);
    }

    async function loadLogs(silent) {
        if (state.logsDomainId === null) return;
        var id = state.logsDomainId;
        try {
            var res = await api('/logs?domain_id=' + encodeURIComponent(id) + '&limit=200');
            if (state.logsDomainId !== id) return;
            state.logs = res.data || [];
            renderLogs();
        } catch (e) {
            if (!silent) $('logsContainer').innerHTML = '<div class="error-text">' + esc(e.message || '加载日志失败') + '</div>';
        }
    }

    function renderLogs() {
        var box = $('logsContainer');
        if (!state.logs.length) {
            box.innerHTML = '<div class="cell-sub" style="padding:14px">该节点还没有日志记录。</div>';
            return;
        }
        box.innerHTML = state.logs.map(function (l) {
            var ls = logStatusMeta(l.status);
            return '<div class="log-item ' + (l.status === 'failed' ? 'failed' : '') + '">' +
                '<div class="log-top">' +
                    '<span class="badge gray">' + esc(actionLabel(l.action)) + '</span>' +
                    '<span class="log-step">' + esc(stepLabel(l.step)) + '</span>' +
                    '<span class="badge ' + ls.cls + '">' + esc(ls.label) + '</span>' +
                    (l.http_status ? '<span class="badge gray">HTTP ' + esc(l.http_status) + '</span>' : '') +
                    '<span class="log-time">' + esc(formatTime(l.created_at)) + '</span>' +
                '</div>' +
                '<div class="log-msg">' + esc(l.message || '') + '</div>' +
                '</div>';
        }).join('');
    }

    var confirmResolver = null;
    function confirmAction(title, message, danger) {
        return new Promise(function (resolve) {
            confirmResolver = resolve;
            $('confirmTitle').textContent = title;
            $('confirmText').textContent = message;
            $('confirmOk').className = 'btn ' + (danger ? 'danger' : 'primary');
            $('confirmOk').textContent = danger ? '确认删除' : '确认';
            openModal('confirmModal');
        });
    }
    function closeConfirm(result) {
        closeModal('confirmModal');
        if (confirmResolver) { var r = confirmResolver; confirmResolver = null; r(result); }
    }
    $('confirmCancel').addEventListener('click', function () { closeConfirm(false); });
    $('confirmOk').addEventListener('click', function () { closeConfirm(true); });
    $('confirmModal').addEventListener('click', function (e) { if (e.target === this) closeConfirm(false); });

    async function doToggle(record) {
        var willEnable = !record.enabled;
        if (!willEnable) {
            var ok = await confirmAction('停用节点', '停用后节点将从 Xboard 订阅中隐藏，Worker 不会被删除。确认停用 ' + record.node_name + '？', false);
            if (!ok) return;
        }
        try {
            var res = await api('/toggle', { method: 'POST', body: { id: record.id, enabled: willEnable } });
            showToast(res.message || '操作成功', 'ok');
            await refresh(true);
        } catch (e) { showToast(e.message || '操作失败', 'error'); }
    }

    async function doRedeploy(record) {
        var ok = await confirmAction('重新部署 Worker', '将重新上传 Worker、设置 Cron 并检查自定义域：' + record.hostname + '。确认继续？', false);
        if (!ok) return;
        try {
            var res = await api('/redeploy', { method: 'POST', body: { id: record.id } });
            showToast(res.message || '重新部署任务已加入队列', 'ok');
            await refresh(true);
            startRefreshTimer();
        } catch (e) { showToast(e.message || '重新部署失败', 'error'); }
    }

    async function doDelete(record) {
        var ok = await confirmAction('删除账号节点', '将删除 Cloudflare 自定义域、Worker 脚本、KV Namespace、Xboard 节点 #' + (record.xboard_server_id || '-') + ' 以及本地记录，且不可恢复。确认删除 ' + record.hostname + '？', true);
        if (!ok) return;
        showToast('正在清理远程资源，请稍候...', '');
        try {
            var res = await api('/delete', { method: 'POST', body: { id: record.id } });
            showToast(res.message || '已删除', 'ok');
            if (state.logsDomainId === record.id) { state.logsDomainId = null; closeModal('logsModal'); }
            await refresh(true);
        } catch (e) { showToast(e.message || '删除失败', 'error'); await refresh(true); }
    }

    async function doBatch(path, title, message, confirmText) {
        if (state.busy) return;
        var ok = await confirmAction(title, message, false);
        if (!ok) return;
        state.busy = true;
        var btn = path === '/redeploy-all' ? $('redeployAllBtn') : $('syncTokenBtn');
        var old = btn.textContent;
        btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> 处理中...';
        try {
            var res = await api(path, { method: 'POST', body: {} });
            showToast((res && res.message) || '任务已加入队列', 'ok');
            await refresh(true);
            startRefreshTimer();
        } catch (e) {
            if (e && e.auth) showBanner(e.message, 'error', true);
            showToast((e && e.message) || '操作失败', 'error');
        } finally {
            state.busy = false; btn.disabled = false; btn.textContent = old;
        }
    }

    document.addEventListener('click', function (e) {
        var closer = e.target.closest ? e.target.closest('[data-close]') : null;
        if (closer) { closeModal(closer.getAttribute('data-close')); return; }
        var btn = e.target.closest ? e.target.closest('[data-action]') : null;
        if (btn) {
            var id = btn.getAttribute('data-id');
            var record = findRecord(id);
            if (!record) return;
            var action = btn.getAttribute('data-action');
            if (action === 'logs') openLogs(record);
            else if (action === 'redeploy') doRedeploy(record);
            else if (action === 'toggle') doToggle(record);
            else if (action === 'edit') openForm(record);
            else if (action === 'delete') doDelete(record);
            return;
        }
        if (e.target === $('formModal')) closeModal('formModal');
        if (e.target === $('logsModal')) { state.logsDomainId = null; closeModal('logsModal'); }
        if (e.target === $('settingsModal')) closeModal('settingsModal');
    });

    $('addBtn').addEventListener('click', function () { openForm(null); });
    $('nodeForm').addEventListener('submit', submitForm);
    $('settingsBtn').addEventListener('click', openSettings);
    $('settingsForm').addEventListener('submit', submitSettings);
    $('refreshBtn').addEventListener('click', function () { refresh(false); });
    $('logsRefreshBtn').addEventListener('click', function () { loadLogs(false); });
    $('searchInput').addEventListener('input', renderTable);
    $('redeployAllBtn').addEventListener('click', function () {
        doBatch('/redeploy-all', '批量重新部署', '将对全部节点重新上传最新 Worker 模板、重设 Cron 并检查自定义域，任务逐个进入队列。确认继续？');
    });
    $('syncTokenBtn').addEventListener('click', function () {
        doBatch('/sync-token', '同步 Xboard Token', '将读取 Xboard 当前 server_token，并重新上传所有 Worker 的 XB_TOKEN 绑定。确认继续？');
    });
    $('backAdminLink').href = CFG.adminUrl || '/';

    refresh(false);
    startRefreshTimer();
})();
</script>
@endverbatim
</body>
</html>
