<?php
use MasterPanel\Helpers;
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$success = Helpers::pullFlash('success');
$error = Helpers::pullFlash('error');
$errorsList = Helpers::pullFlash('errors_list');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Helpers::e($pageTitle ?? 'Master Panel — Central de Licenças') ?></title>
    <style>
        :root {
            --bg: #0b1120; --surface: #111827; --surface-2: #1e293b; --border: #263248;
            --text: #f1f5f9; --muted: #94a3b8; --primary: #3b82f6;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; line-height: 1.5; }
        a { color: #60a5fa; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .topbar { background: var(--surface); border-bottom: 1px solid var(--border); padding: 14px 28px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; font-size: 16px; color: #fff; }
        .brand-badge { background: linear-gradient(135deg, #2563eb, #0ea5e9); color: #fff; font-size: 11px; font-weight: 800; letter-spacing: .06em; padding: 4px 9px; border-radius: 6px; }
        .nav { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .nav a { color: var(--muted); font-size: 14px; font-weight: 500; padding: 6px 10px; border-radius: 8px; }
        .nav a:hover, .nav a.active { color: #fff; background: var(--surface-2); text-decoration: none; }
        .container { max-width: 1260px; margin: 0 auto; padding: 28px 24px 60px; }
        .card { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 22px; margin-bottom: 20px; }
        .card-title { font-size: 16px; font-weight: 700; color: #fff; margin-bottom: 14px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid transparent; border-radius: 9px; padding: 9px 15px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn:hover { text-decoration: none; filter: brightness(1.08); }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-secondary { background: var(--surface-2); color: var(--text); border-color: var(--border); }
        .btn-success { background: rgba(16,185,129,.18); color: #34d399; border-color: rgba(16,185,129,.35); }
        .btn-warning { background: rgba(245,158,11,.18); color: #fbbf24; border-color: rgba(245,158,11,.35); }
        .btn-danger { background: rgba(239,68,68,.18); color: #f87171; border-color: rgba(239,68,68,.35); }
        .btn-sm { padding: 6px 10px; font-size: 12px; border-radius: 7px; }
        .alert { padding: 13px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 14px; }
        .alert-success { background: rgba(16,185,129,.14); border: 1px solid rgba(16,185,129,.35); color: #6ee7b7; }
        .alert-error { background: rgba(239,68,68,.14); border: 1px solid rgba(239,68,68,.35); color: #fca5a5; }
        .badge { display: inline-flex; align-items: center; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; }
        .badge-active { background: rgba(16,185,129,.18); color: #34d399; }
        .badge-trial { background: rgba(59,130,246,.2); color: #60a5fa; }
        .badge-suspended { background: rgba(245,158,11,.2); color: #fbbf24; }
        .badge-expired { background: rgba(239,68,68,.2); color: #f87171; }
        .badge-mode { background: rgba(148,163,184,.16); color: #cbd5e1; margin-left: 6px; }
        .grid-4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
        .grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
        .kpi { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 18px 20px; }
        .kpi-label { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; }
        .kpi-value { font-size: 28px; font-weight: 800; color: #fff; margin-top: 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
        th { color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
        label { display: block; font-size: 12px; font-weight: 600; color: var(--muted); margin-bottom: 6px; }
        input[type=text], input[type=email], input[type=password], input[type=date], input[type=number], select, textarea {
            width: 100%; background: #0f172a; border: 1px solid var(--border); color: var(--text); border-radius: 9px; padding: 10px 12px; font-size: 13px; outline: none;
        }
        input:focus, select:focus, textarea:focus { border-color: var(--primary); }
        .field { margin-bottom: 14px; }
        .hint { font-size: 11px; color: var(--muted); margin-top: 4px; }
        code.key { background: #0f172a; border: 1px solid var(--border); padding: 3px 7px; border-radius: 6px; font-family: ui-monospace, Menlo, monospace; font-size: 12px; color: #93c5fd; }
        pre.code-box { background: #020617; border: 1px solid var(--border); border-radius: 10px; padding: 14px; font-size: 12px; color: #cbd5e1; overflow-x: auto; font-family: ui-monospace, Menlo, monospace; }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="brand">
            <span class="brand-badge">MASTER ISOLADO</span>
            <span>Central de Licenças &amp; Portais Municipais</span>
        </div>
        <nav class="nav">
            <a href="/" class="<?= $currentPath === '/' ? 'active' : '' ?>">Portais &amp; Licenças</a>
            <a href="/tenants/create" class="<?= $currentPath === '/tenants/create' ? 'active' : '' ?>">+ Novo Município</a>
            <a href="/audit" class="<?= $currentPath === '/audit' ? 'active' : '' ?>">Auditoria</a>
            <span style="color: var(--muted); font-size: 12px;"><?= Helpers::e($_SESSION['master_admin_email'] ?? '') ?></span>
            <form method="POST" action="/logout" style="display:inline;">
                <input type="hidden" name="_csrf" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sair</button>
            </form>
        </nav>
    </header>
    <main class="container">
        <?php if ($success): ?><div class="alert alert-success"><?= Helpers::e((string) $success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= Helpers::e((string) $error) ?></div><?php endif; ?>
        <?php if (is_array($errorsList) && $errorsList): ?>
            <div class="alert alert-error"><ul style="margin-left:18px;"><?php foreach ($errorsList as $err): ?><li><?= Helpers::e((string) $err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <?= $content ?>
    </main>
</body>
</html>
