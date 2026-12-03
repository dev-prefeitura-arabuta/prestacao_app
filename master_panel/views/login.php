<?php
use MasterPanel\Helpers;
$error = Helpers::pullFlash('error');
$success = Helpers::pullFlash('success');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Master Panel (Projeto Isolado)</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: radial-gradient(circle at top, #1e293b 0%, #0b1120 65%); color: #f1f5f9; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #111827; border: 1px solid #263248; border-radius: 16px; width: 100%; max-width: 420px; padding: 32px 28px; box-shadow: 0 25px 50px -12px rgba(0,0,0,.6); }
        .badge { display: inline-block; background: linear-gradient(135deg, #2563eb, #0ea5e9); color: #fff; font-size: 11px; font-weight: 800; letter-spacing: .08em; padding: 4px 10px; border-radius: 6px; margin-bottom: 14px; }
        h1 { font-size: 21px; margin-bottom: 6px; }
        .sub { color: #94a3b8; font-size: 13px; margin-bottom: 22px; }
        label { display: block; font-size: 12px; font-weight: 600; color: #94a3b8; margin-bottom: 6px; }
        input { width: 100%; background: #0f172a; border: 1px solid #334155; color: #f8fafc; border-radius: 9px; padding: 11px 12px; font-size: 14px; margin-bottom: 16px; outline: none; }
        input:focus { border-color: #3b82f6; }
        button { width: 100%; background: #2563eb; color: #fff; border: none; border-radius: 9px; padding: 12px; font-size: 14px; font-weight: 700; cursor: pointer; }
        .alert { padding: 11px 13px; border-radius: 9px; font-size: 13px; margin-bottom: 16px; }
        .alert-error { background: rgba(239,68,68,.15); border: 1px solid rgba(239,68,68,.35); color: #fca5a5; }
        .alert-success { background: rgba(16,185,129,.15); border: 1px solid rgba(16,185,129,.35); color: #6ee7b7; }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge">MASTER ISOLADO · SERVIDOR DE LICENÇAS</div>
        <h1>Central dos Criadores</h1>
        <p class="sub">Painel independente para emissão de licenças (SaaS e On-Premise) e provisionamento de portais.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= Helpers::e((string) $error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?= Helpers::e((string) $success) ?></div><?php endif; ?>
        <form method="POST" action="/login">
            <input type="hidden" name="_csrf" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
            <label>E-mail Master</label>
            <input type="email" name="email" placeholder="master@sistema.local" required autofocus>
            <label>Senha</label>
            <input type="password" name="password" placeholder="••••••••" required>
            <button type="submit">Entrar na Central de Licenças</button>
        </form>
    </div>
</body>
</html>
