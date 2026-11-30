<?php
$genSettings = \App\Models\GeneralSettings::getSettings();
$appName     = $genSettings['app_name'] ?? 'Sistema Patrimonial';
$companyName = $genSettings['company_name'] ?? 'Município de Arabutã';
$companyCnpj = trim((string) ($genSettings['cnpj'] ?? ''));
$logoUrl     = site_url('app-logo') . (! empty($genSettings['app_logo']) ? '?v=' . md5((string) $genSettings['app_logo']) : '');
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.pwa')
    <title><?= esc($appName) ?> - <?= esc($companyName) ?></title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 55%, #f1f5f9 100%);
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .top-bar {
            width: 100%;
            padding: 1.15rem 2.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #e2e8f0;
            background-color: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(8px);
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 0.85rem;
        }

        .brand-wrap img {
            height: 40px;
            width: auto;
            display: block;
        }

        .brand-name {
            font-size: 1rem;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: 0.01em;
        }

        .btn-login-nav {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 1.15rem;
            background-color: #dd4814;
            color: #ffffff;
            text-decoration: none;
            border-radius: 6px;
            font-size: 0.88rem;
            font-weight: 600;
            transition: background-color 0.15s ease;
        }

        .btn-login-nav:hover {
            background-color: #c23c0f;
        }

        .hero {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3rem 1.5rem;
        }

        .hero-card {
            width: 100%;
            max-width: 720px;
            text-align: center;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 3.25rem 2.5rem;
            box-shadow: 0 20px 40px -15px rgba(15, 23, 42, 0.1);
        }

        .hero-logo {
            max-width: 240px;
            width: 100%;
            height: auto;
            margin: 0 auto 1.75rem;
            display: block;
        }

        .hero-tag {
            display: inline-block;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #c2410c;
            background-color: #fff7ed;
            border: 1px solid #fed7aa;
            padding: 0.3rem 0.8rem;
            border-radius: 999px;
            margin-bottom: 1.15rem;
        }

        .hero-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
            margin-bottom: 0.85rem;
        }

        .hero-subtitle {
            font-size: 1rem;
            color: #475569;
            line-height: 1.65;
            max-width: 540px;
            margin: 0 auto 2.25rem;
        }

        .hero-actions {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.85rem;
            flex-wrap: wrap;
        }

        .btn-primary-lg {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.85rem 2rem;
            background-color: #dd4814;
            color: #ffffff;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.96rem;
            font-weight: 700;
            transition: background-color 0.15s ease, transform 0.12s ease;
        }

        .btn-primary-lg:hover {
            background-color: #c23c0f;
            transform: translateY(-1px);
        }

        .btn-secondary-lg {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.85rem 1.6rem;
            background-color: #ffffff;
            color: #0b4ea2;
            border: 1px solid #0b4ea2;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.96rem;
            font-weight: 700;
            transition: background-color 0.15s ease, transform 0.12s ease;
        }

        .btn-secondary-lg:hover {
            background-color: #eff6ff;
            transform: translateY(-1px);
        }

        .btn-secondary-lg svg {
            width: 20px;
            height: 20px;
            fill: currentColor;
            flex-shrink: 0;
        }

        .btn-secondary-lg small {
            font-weight: 500;
            color: #475569;
        }

        .btn-android-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.5rem 1.15rem 0.5rem 0.9rem;
            background-color: #000000;
            color: #ffffff;
            border: 1px solid #a6a6a6;
            border-radius: 10px;
            text-decoration: none;
            line-height: 1.1;
            transition: background-color 0.15s ease, transform 0.12s ease;
        }

        .btn-android-badge:hover {
            background-color: #1f1f1f;
            transform: translateY(-1px);
        }

        .btn-android-badge svg {
            width: 30px;
            height: 30px;
            fill: #3ddc84; /* verde oficial do Android */
            flex-shrink: 0;
        }

        .btn-android-badge .badge-text {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .btn-android-badge .badge-small {
            font-size: 0.68rem;
            font-weight: 500;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .btn-android-badge .badge-big {
            font-size: 1.2rem;
            font-weight: 700;
        }

        .btn-android-badge .badge-big small {
            font-size: 0.72rem;
            font-weight: 500;
            color: #cbd5e1;
        }

        .btn-secondary-lg[hidden],
        .install-help[hidden] {
            display: none;
        }

        button.btn-secondary-lg {
            font-family: inherit;
            cursor: pointer;
        }

        .install-help {
            margin-top: 1.25rem;
            padding: 1rem 1.15rem;
            text-align: left;
            font-size: 0.92rem;
            line-height: 1.5;
            color: #334155;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }

        .install-help ol {
            margin: 0.4rem 0 0 1.2rem;
        }

        .footer {
            text-align: center;
            padding: 1.25rem;
            font-size: 0.8rem;
            color: #64748b;
            border-top: 1px solid #e2e8f0;
            background-color: #ffffff;
        }

        @media (max-width: 640px) {
            .top-bar {
                padding: 1rem 1.25rem;
            }

            .hero-card {
                padding: 2.25rem 1.5rem;
            }

            .hero-title {
                font-size: 1.9rem;
            }
        }
    </style>
</head>

<body>
    <header class="top-bar">
        <div class="brand-wrap">
            <span class="brand-name"><?= esc($appName) ?></span>
        </div>
        <a href="<?= site_url('login') ?>" class="btn-login-nav">Entrar no Sistema</a>
    </header>

    <main class="hero">
        <section class="hero-card">
            <img src="<?= esc($logoUrl) ?>" alt="<?= esc($companyName) ?>" class="hero-logo">
            <span class="hero-tag">Portal Institucional</span>
            <h1 class="hero-title"><?= esc($appName) ?></h1>
            <p class="hero-subtitle">
                Plataforma oficial para gestão, controle documental, prestação de contas e auditoria patrimonial de <?= esc($companyName) ?>.
            </p>
            <div class="hero-actions">
                <a href="<?= site_url('login') ?>" class="btn-primary-lg">
                    Acessar Sistema →
                </a>
                <?php if (! empty($apkAvailable)): ?>
                <a href="<?= site_url('download/android') ?>" class="btn-android-badge" download aria-label="Baixar app para Android">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17.6 9.48l1.84-3.18a.38.38 0 0 0-.66-.38l-1.86 3.22a11.4 11.4 0 0 0-9.84 0L5.22 5.92a.38.38 0 0 0-.66.38L6.4 9.48A10.8 10.8 0 0 0 1 18h22a10.8 10.8 0 0 0-5.4-8.52zM7 15.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5zm10 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5z"/></svg>
                    <span class="badge-text">
                        <span class="badge-small">Baixar app para</span>
                        <span class="badge-big">Android<?php if (! empty($apkSizeMb)): ?> <small>· <?= esc((string) $apkSizeMb) ?> MB</small><?php endif; ?></span>
                    </span>
                </a>
                <?php endif; ?>
                <button type="button" id="pwa-install" class="btn-secondary-lg" hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a1 1 0 0 1 1 1v9.59l3.3-3.3a1 1 0 1 1 1.4 1.42l-5 5a1 1 0 0 1-1.4 0l-5-5a1 1 0 1 1 1.4-1.42l3.3 3.3V4a1 1 0 0 1 1-1zM5 19h14a1 1 0 1 1 0 2H5a1 1 0 1 1 0-2z"/></svg>
                    Instalar app
                </button>
            </div>
            <div id="pwa-ios-help" class="install-help" hidden>
                <strong>Instalar no iPhone / iPad</strong>
                <ol>
                    <li>Abra esta página no <strong>Safari</strong>.</li>
                    <li>Toque em <strong>Compartilhar</strong> (quadrado com seta para cima).</li>
                    <li>Escolha <strong>Adicionar à Tela de Início</strong> e confirme.</li>
                </ol>
            </div>
        </section>
    </main>

    <footer class="footer">
        &copy; <?= date('Y') ?> <?= esc($companyName) ?><?= $companyCnpj !== '' ? ' • CNPJ: ' . esc($companyCnpj) : '' ?> — <?= esc($appName) ?>
    </footer>
    <script>
        (function () {
            var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
            if (standalone) return;

            var btn = document.getElementById('pwa-install');
            var help = document.getElementById('pwa-ios-help');
            var ua = navigator.userAgent;
            var isIos = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            var deferred = null;

            // Android/Chrome/Edge: o navegador oferece o prompt de instalação.
            window.addEventListener('beforeinstallprompt', function (e) {
                e.preventDefault();
                deferred = e;
                btn.hidden = false;
            });
            window.addEventListener('appinstalled', function () {
                btn.hidden = true;
                deferred = null;
            });

            // iPhone/iPad: não há prompt; a instalação é pelo menu Compartilhar do Safari.
            if (isIos) btn.hidden = false;

            btn.addEventListener('click', function () {
                if (deferred) {
                    deferred.prompt();
                    deferred.userChoice.finally(function () { deferred = null; btn.hidden = true; });
                } else {
                    help.hidden = !help.hidden;
                }
            });
        })();
    </script>
</body>

</html>