<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} — {{ $tenant->name }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #e2e8f0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 16px;
            max-width: 520px;
            width: 100%;
            padding: 36px 32px;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);
            text-align: center;
        }
        .badge {
            display: inline-block;
            background: rgba(239, 68, 68, 0.15);
            color: #f87171;
            border: 1px solid rgba(239, 68, 68, 0.35);
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 18px;
        }
        h1 { font-size: 24px; color: #f8fafc; margin-bottom: 10px; }
        .mun { font-size: 15px; color: #94a3b8; margin-bottom: 20px; }
        .msg {
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 16px;
            font-size: 14px;
            line-height: 1.6;
            color: #cbd5e1;
            margin-bottom: 22px;
        }
        .meta {
            font-size: 12px;
            color: #64748b;
            display: flex;
            justify-content: center;
            gap: 18px;
            flex-wrap: wrap;
        }
        .meta code { color: #94a3b8; font-family: monospace; }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge">Acesso Bloqueado</div>
        <h1>{{ $title }}</h1>
        <p class="mun">{{ $tenant->name }}</p>
        <div class="msg">{{ $message }}</div>
        <div class="meta">
            @if(!empty($tenant->license_key))
                <span>Licença: <code>{{ $tenant->license_key }}</code></span>
            @endif
            @if(!empty($tenant->expires_at))
                <span>Validade: <code>{{ date('d/m/Y', strtotime((string) $tenant->expires_at)) }}</code></span>
            @endif
        </div>
    </div>
</body>
</html>
