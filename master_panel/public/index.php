<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Config.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Helpers.php';
require_once __DIR__ . '/../src/Provisioner.php';

use MasterPanel\Config;
use MasterPanel\Database;
use MasterPanel\Helpers;
use MasterPanel\Provisioner;

Config::load(__DIR__ . '/../.env');
date_default_timezone_set('America/Sao_Paulo');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim($uriPath, '/');
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

// =========================================================================
// 1. API DE LICENÇAS & RESOLUÇÃO DE TENANTS (consumida pelos portais web/)
// =========================================================================
if (str_starts_with($path, '/api/')) {
    if ($path === '/api/health') {
        try {
            Database::pdo()->query('SELECT 1');
            Helpers::json(['ok' => true, 'service' => 'master_panel', 'database' => Config::get('DB_DATABASE', 'master_licenses')]);
        } catch (Throwable $e) {
            Helpers::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    $expectedSecret = Config::get('LICENSE_API_SECRET', '');
    $sentSecret = (string) ($_SERVER['HTTP_X_LICENSE_SECRET'] ?? '');
    if ($expectedSecret !== '' && ! hash_equals($expectedSecret, $sentSecret)) {
        Helpers::json(['ok' => false, 'error' => 'Unauthorized: X-License-Secret inválido.'], 401);
    }

    $pdo = Database::pdo();

    if ($path === '/api/tenants/resolve' && $method === 'GET') {
        $rawHost = strtolower(trim((string) ($_GET['host'] ?? '')));
        $rawHost = preg_replace('/:\d+$/', '', $rawHost) ?? $rawHost;
        if (str_starts_with($rawHost, 'www.')) {
            $rawHost = substr($rawHost, 4);
        }
        if ($rawHost === '' || $rawHost === 'localhost' || $rawHost === '127.0.0.1') {
            Helpers::json(['ok' => true, 'matched' => false]);
        }

        $tenant = findTenantByHost($pdo, $rawHost);
        if ($tenant === null) {
            Helpers::json(['ok' => true, 'matched' => false]);
        }

        Helpers::json(buildLicenseEvaluation($pdo, $tenant, true));
    }

    if ($path === '/api/licenses/validate' && $method === 'POST') {
        $rawBody = file_get_contents('php://input') ?: '';
        $json = json_decode($rawBody, true);
        $licenseKey = strtoupper(trim((string) ($json['license_key'] ?? $_POST['license_key'] ?? '')));
        if ($licenseKey === '') {
            Helpers::json(['ok' => false, 'allowed' => false, 'title' => 'Licença não informada', 'message' => 'Chave de licença ausente.'], 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM municipality_tenants WHERE UPPER(license_key) = ? LIMIT 1');
        $stmt->execute([$licenseKey]);
        $tenant = $stmt->fetch() ?: null;

        if ($tenant === null) {
            Helpers::json([
                'ok'      => true,
                'matched' => false,
                'allowed' => false,
                'title'   => 'Licença Inválida',
                'message' => 'A chave de licença configurada neste servidor não foi encontrada na Central de Licenças.',
            ], 403);
        }

        Helpers::json(buildLicenseEvaluation($pdo, $tenant, false));
    }

    Helpers::json(['ok' => false, 'error' => 'Endpoint não encontrado.'], 404);
}

// =========================================================================
// 2. PAINEL WEB DOS CRIADORES (SESSÃO PRÓPRIA)
// =========================================================================
session_name('MASTER_PANEL_SESSID');
session_start();

$pdo = Database::pdo();

if ($path === '/login' && $method === 'GET') {
    if (! empty($_SESSION['master_admin_id'])) {
        Helpers::redirect('/');
    }
    render('login');
}

if ($path === '/login' && $method === 'POST') {
    Helpers::verifyCsrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass  = (string) ($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM master_admins WHERE LOWER(email) = ? AND is_active = TRUE LIMIT 1');
    $stmt->execute([$email]);
    $admin = $stmt->fetch() ?: null;

    if ($admin === null || ! password_verify($pass, (string) $admin['password_hashed'])) {
        Helpers::flash('error', 'E-mail ou senha inválidos.');
        Helpers::redirect('/login');
    }

    $upd = $pdo->prepare('UPDATE master_admins SET last_login_at = NOW() WHERE id = ?');
    $upd->execute([(int) $admin['id']]);

    $_SESSION['master_admin_id']    = (int) $admin['id'];
    $_SESSION['master_admin_name']  = (string) $admin['name'];
    $_SESSION['master_admin_email'] = (string) $admin['email'];

    Database::audit('master_login', "Acesso ao Painel Master por {$admin['name']} ({$admin['email']})", null, (int) $admin['id'], [], $ip);
    Helpers::flash('success', "Bem-vindo, {$admin['name']}!");
    Helpers::redirect('/');
}

if ($path === '/logout' && $method === 'POST') {
    Helpers::verifyCsrf();
    session_destroy();
    session_start();
    Helpers::flash('success', 'Sessão encerrada com sucesso.');
    Helpers::redirect('/login');
}

// Requer autenticação daqui para baixo
if (empty($_SESSION['master_admin_id'])) {
    Helpers::redirect('/login');
}

$adminId = (int) $_SESSION['master_admin_id'];

// Dashboard principal
if ($path === '/' && $method === 'GET') {
    $search = trim((string) ($_GET['q'] ?? ''));
    $statusFilter = trim((string) ($_GET['status'] ?? ''));

    $sql = 'SELECT * FROM municipality_tenants WHERE 1=1';
    $params = [];
    if ($search !== '') {
        $like = '%' . strtolower($search) . '%';
        $sql .= ' AND (LOWER(name) LIKE ? OR LOWER(slug) LIKE ? OR LOWER(license_key) LIKE ? OR LOWER(COALESCE(subdomain, \'\')) LIKE ? OR LOWER(COALESCE(custom_domain, \'\')) LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($statusFilter !== '') {
        $sql .= ' AND status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tenants = $stmt->fetchAll();

    // Atualiza licenças expiradas
    foreach ($tenants as &$t) {
        if ($t['status'] === 'active' && Helpers::isExpired($t)) {
            $pdo->prepare('UPDATE municipality_tenants SET status = \'expired\' WHERE id = ?')->execute([(int) $t['id']]);
            $t['status'] = 'expired';
        }
    }
    unset($t);

    $all = $pdo->query('SELECT * FROM municipality_tenants')->fetchAll();
    $kpis = [
        'total'       => count($all),
        'active'      => 0,
        'expiring_30' => 0,
        'blocked'     => 0,
    ];
    foreach ($all as $row) {
        if (Helpers::isLicenseValid($row)) {
            $kpis['active']++;
            $days = Helpers::daysRemaining($row);
            if ($days !== null && $days >= 0 && $days <= 30) {
                $kpis['expiring_30']++;
            }
        } else {
            $kpis['blocked']++;
        }
    }

    $statsByTenant = [];
    foreach ($tenants as $t) {
        $statsByTenant[(int) $t['id']] = Provisioner::getTenantStats($t);
    }

    render('index', [
        'tenants'       => $tenants,
        'statsByTenant' => $statsByTenant,
        'kpis'          => $kpis,
        'search'        => $search,
        'statusFilter'  => $statusFilter,
    ]);
}

// Formulário de criação
if ($path === '/tenants/create' && $method === 'GET') {
    render('create', [
        'suggestedKey'      => Helpers::generateLicenseKey(),
        'defaultBaseDomain' => Config::get('TENANT_BASE_DOMAIN', 'localhost'),
        'defaultExpiresAt'  => date('Y-m-d', strtotime('+1 year')),
    ]);
}

// Salvar novo município & provisionar
if ($path === '/tenants' && $method === 'POST') {
    Helpers::verifyCsrf();

    $name = trim((string) ($_POST['name'] ?? ''));
    $slug = Helpers::sanitizeSlug((string) ($_POST['slug'] ?: $name));
    $hostingMode = in_array($_POST['hosting_mode'] ?? 'saas', ['saas', 'on_premise'], true) ? (string) $_POST['hosting_mode'] : 'saas';
    $domainType = in_array($_POST['domain_type'] ?? 'subdomain', ['subdomain', 'custom_domain', 'both'], true) ? (string) $_POST['domain_type'] : 'subdomain';
    $subdomain = Helpers::sanitizeSlug((string) ($_POST['subdomain'] ?: $slug));
    $customDomain = strtolower(trim((string) ($_POST['custom_domain'] ?? '')));
    $customDomain = preg_replace('#^https?://#', '', $customDomain) ?? $customDomain;
    $customDomain = rtrim($customDomain, '/');
    $baseDomain = strtolower(trim((string) ($_POST['base_domain'] ?: Config::get('TENANT_BASE_DOMAIN', 'localhost'))));
    $licenseKey = strtoupper(trim((string) ($_POST['license_key'] ?: Helpers::generateLicenseKey())));

    $errors = [];
    if (strlen($name) < 3) {
        $errors[] = 'Informe o nome do município/entidade (mínimo 3 caracteres).';
    }
    if ($slug === '') {
        $errors[] = 'Identificador (slug) inválido.';
    }
    if (in_array($domainType, ['subdomain', 'both'], true) && $subdomain === '') {
        $errors[] = 'Informe o subdomínio do município.';
    }
    if (in_array($domainType, ['custom_domain', 'both'], true) && $customDomain === '') {
        $errors[] = 'Informe o domínio próprio (ex: prestacao.municipio.sc.gov.br).';
    }
    if ($hostingMode === 'saas') {
        if (trim((string) ($_POST['admin_email'] ?? '')) === '' || strlen((string) ($_POST['admin_password'] ?? '')) < 6) {
            $errors[] = 'No modo SaaS, informe o e-mail e uma senha inicial (mínimo 6 caracteres) para o 1º administrador do portal.';
        }
    }

    if (! empty($errors)) {
        Helpers::flash('errors_list', $errors);
        Helpers::redirect('/tenants/create');
    }

    $dbName = Helpers::buildDbName($slug);

    try {
        $ins = $pdo->prepare('
            INSERT INTO municipality_tenants (
                name, slug, cnpj, city, uf, contact_name, contact_email, contact_phone,
                hosting_mode, domain_type, subdomain, custom_domain, base_domain,
                db_name, db_provisioned, license_key, plan, status, starts_at, expires_at,
                max_users, max_accountabilities, notes, app_name, primary_color, accent_color
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, FALSE, ?, ?, ?, CURRENT_DATE, ?,
                ?, ?, ?, ?, ?, ?
            ) RETURNING id
        ');
        $ins->execute([
            $name,
            $slug,
            trim((string) ($_POST['cnpj'] ?? '')) ?: null,
            trim((string) ($_POST['city'] ?? '')) ?: null,
            strtoupper(trim((string) ($_POST['uf'] ?? ''))) ?: null,
            trim((string) ($_POST['contact_name'] ?? '')) ?: null,
            trim((string) ($_POST['contact_email'] ?? '')) ?: null,
            trim((string) ($_POST['contact_phone'] ?? '')) ?: null,
            $hostingMode,
            $domainType,
            $subdomain !== '' ? $subdomain : null,
            $customDomain !== '' ? $customDomain : null,
            $baseDomain,
            $dbName,
            $licenseKey,
            (string) ($_POST['plan'] ?? 'professional'),
            (string) ($_POST['status'] ?? 'active'),
            (string) ($_POST['expires_at'] ?: date('Y-m-d', strtotime('+1 year'))),
            max(1, (int) ($_POST['max_users'] ?? 25)),
            ($_POST['max_accountabilities'] ?? '') !== '' ? (int) $_POST['max_accountabilities'] : null,
            trim((string) ($_POST['notes'] ?? '')) ?: null,
            trim((string) ($_POST['app_name'] ?: ("Prestação de Contas — {$name}"))),
            trim((string) ($_POST['primary_color'] ?: '#0f172a')),
            trim((string) ($_POST['accent_color'] ?: '#dd4814')),
        ]);
        $newId = (int) $ins->fetchColumn();
    } catch (Throwable $e) {
        Helpers::flash('error', 'Erro ao salvar registro (slug, domínio ou chave duplicada): ' . $e->getMessage());
        Helpers::redirect('/tenants/create');
    }

    $tenant = fetchTenantOr404($pdo, $newId);

    if ($hostingMode === 'saas') {
        try {
            $prov = Provisioner::provisionSaas($tenant, [
                'name'     => (string) ($_POST['admin_name'] ?? ''),
                'email'    => (string) ($_POST['admin_email'] ?? ''),
                'whatsapp' => (string) ($_POST['admin_whatsapp'] ?? ''),
                'password' => (string) ($_POST['admin_password'] ?? ''),
            ]);
            Database::audit('provisioned', "Portal SaaS criado e banco '{$prov['db_name']}' provisionado para {$name}", $newId, $adminId, ['license_key' => $licenseKey], $ip);
            Helpers::flash('success', "Portal SaaS de {$name} provisionado com sucesso! Banco PostgreSQL '{$prov['db_name']}' criado e pronto para uso.");
        } catch (Throwable $e) {
            Database::audit('provision_failed', "Erro ao provisionar banco '{$dbName}' para {$name}: " . $e->getMessage(), $newId, $adminId, [], $ip);
            Helpers::flash('error', 'Licença criada, mas falhou ao provisionar banco SaaS: ' . $e->getMessage());
        }
    } else {
        Database::audit('created_on_premise', "Licença On-Premise emitida para {$name} ({$licenseKey})", $newId, $adminId, ['license_key' => $licenseKey], $ip);
        Helpers::flash('success', "Licença On-Premise emitida para {$name}! Copie o snippet .env abaixo para instalar no servidor do município.");
    }

    Helpers::redirect("/tenants/{$newId}");
}

// Detalhes e ações de um tenant específico
if (preg_match('#^/tenants/(\d+)(?:/(update|renew|toggle-suspend|migrate|delete))?$#', $path, $m)) {
    $tenantId = (int) $m[1];
    $action = $m[2] ?? '';
    $tenant = fetchTenantOr404($pdo, $tenantId);

    if ($action === '' && $method === 'GET') {
        $stats = Provisioner::getTenantStats($tenant);
        $logStmt = $pdo->prepare('SELECT * FROM license_audit_logs WHERE tenant_id = ? ORDER BY created_at DESC LIMIT 30');
        $logStmt->execute([$tenantId]);
        render('show', [
            'tenant'       => $tenant,
            'stats'        => $stats,
            'nginxConfig'  => Provisioner::generateNginxConfig($tenant),
            'onPremiseEnv' => Provisioner::generateOnPremiseEnvSnippet($tenant),
            'logs'         => $logStmt->fetchAll(),
        ]);
    }

    if ($method === 'POST') {
        Helpers::verifyCsrf();

        if ($action === 'update') {
            $subdomain = Helpers::sanitizeSlug((string) ($_POST['subdomain'] ?? ''));
            $customDomain = strtolower(trim((string) ($_POST['custom_domain'] ?? '')));
            $customDomain = preg_replace('#^https?://#', '', $customDomain) ?? $customDomain;
            $customDomain = rtrim($customDomain, '/');

            try {
                $upd = $pdo->prepare('
                    UPDATE municipality_tenants SET
                        name = ?, cnpj = ?, city = ?, uf = ?,
                        hosting_mode = ?, domain_type = ?, subdomain = ?, custom_domain = ?, base_domain = ?,
                        plan = ?, status = ?, expires_at = ?, max_users = ?,
                        suspension_reason = ?, notes = ?, app_name = ?, updated_at = NOW()
                    WHERE id = ?
                ');
                $upd->execute([
                    trim((string) ($_POST['name'] ?: $tenant['name'])),
                    trim((string) ($_POST['cnpj'] ?? '')) ?: null,
                    trim((string) ($_POST['city'] ?? '')) ?: null,
                    strtoupper(trim((string) ($_POST['uf'] ?? ''))) ?: null,
                    in_array($_POST['hosting_mode'] ?? $tenant['hosting_mode'], ['saas', 'on_premise'], true) ? (string) $_POST['hosting_mode'] : $tenant['hosting_mode'],
                    (string) ($_POST['domain_type'] ?: $tenant['domain_type']),
                    $subdomain !== '' ? $subdomain : null,
                    $customDomain !== '' ? $customDomain : null,
                    strtolower(trim((string) ($_POST['base_domain'] ?: 'localhost'))),
                    (string) ($_POST['plan'] ?: $tenant['plan']),
                    (string) ($_POST['status'] ?: $tenant['status']),
                    (string) ($_POST['expires_at'] ?: $tenant['expires_at']),
                    max(1, (int) ($_POST['max_users'] ?? $tenant['max_users'])),
                    trim((string) ($_POST['suspension_reason'] ?? '')) ?: null,
                    trim((string) ($_POST['notes'] ?? '')) ?: null,
                    trim((string) ($_POST['app_name'] ?: $tenant['app_name'])),
                    $tenantId,
                ]);
                Database::audit('updated', "Licença/domínio atualizados para {$tenant['name']}", $tenantId, $adminId, [], $ip);
                Helpers::flash('success', 'Alterações salvas com sucesso.');
            } catch (Throwable $e) {
                Helpers::flash('error', 'Erro ao atualizar: ' . $e->getMessage());
            }
            Helpers::redirect("/tenants/{$tenantId}");
        }

        if ($action === 'renew') {
            $months = max(1, min(60, (int) ($_POST['months'] ?? 12)));
            $baseTs = (! empty($tenant['expires_at']) && strtotime((string) $tenant['expires_at']) > time())
                ? strtotime((string) $tenant['expires_at'])
                : time();
            $newExpires = date('Y-m-d', strtotime("+{$months} months", $baseTs));

            $pdo->prepare('UPDATE municipality_tenants SET expires_at = ?, status = \'active\', suspension_reason = NULL, updated_at = NOW() WHERE id = ?')
                ->execute([$newExpires, $tenantId]);
            Database::audit('renewed', "Licença renovada +{$months} mês(es) para {$tenant['name']} (validade: {$newExpires})", $tenantId, $adminId, [], $ip);
            Helpers::flash('success', 'Licença renovada! Nova validade: ' . Helpers::formatDateBr($newExpires) . '.');
            Helpers::redirect("/tenants/{$tenantId}");
        }

        if ($action === 'toggle-suspend') {
            if (Helpers::isSuspended($tenant)) {
                $newStatus = Helpers::isExpired($tenant) ? 'expired' : 'active';
                $pdo->prepare('UPDATE municipality_tenants SET status = ?, suspension_reason = NULL, updated_at = NOW() WHERE id = ?')
                    ->execute([$newStatus, $tenantId]);
                Database::audit('activated', "Licença reativada para {$tenant['name']}", $tenantId, $adminId, [], $ip);
                Helpers::flash('success', "Portal de {$tenant['name']} reativado.");
            } else {
                $reason = trim((string) ($_POST['reason'] ?? 'Licença suspensa pela administração central.'));
                $pdo->prepare('UPDATE municipality_tenants SET status = \'suspended\', suspension_reason = ?, updated_at = NOW() WHERE id = ?')
                    ->execute([$reason, $tenantId]);
                Database::audit('suspended', "Licença suspensa para {$tenant['name']}: {$reason}", $tenantId, $adminId, [], $ip);
                Helpers::flash('success', "Portal de {$tenant['name']} suspenso imediatamente.");
            }
            Helpers::redirect($_SERVER['HTTP_REFERER'] ?: "/tenants/{$tenantId}");
        }

        if ($action === 'migrate') {
            try {
                if (empty($tenant['db_provisioned'])) {
                    Provisioner::provisionSaas($tenant);
                    $msg = "Banco '{$tenant['db_name']}' provisionado e migrations aplicadas.";
                } else {
                    Provisioner::runPortalMigrations((string) $tenant['db_name']);
                    $msg = "Migrations atualizadas no banco '{$tenant['db_name']}'.";
                }
                Database::audit('migrations_run', $msg, $tenantId, $adminId, [], $ip);
                Helpers::flash('success', $msg);
            } catch (Throwable $e) {
                Helpers::flash('error', 'Erro nas migrations: ' . $e->getMessage());
            }
            Helpers::redirect("/tenants/{$tenantId}");
        }

        if ($action === 'delete') {
            $dropDb = ! empty($_POST['drop_database']);
            try {
                if ($dropDb && ($tenant['hosting_mode'] ?? 'saas') === 'saas' && ! empty($tenant['db_provisioned'])) {
                    Provisioner::dropDatabase((string) $tenant['db_name']);
                }
                Database::audit('deleted', "Portal {$tenant['name']} removido" . ($dropDb ? " (banco excluído)" : ''), null, $adminId, ['db_name' => $tenant['db_name']], $ip);
                $pdo->prepare('DELETE FROM municipality_tenants WHERE id = ?')->execute([$tenantId]);
                Helpers::flash('success', "Portal {$tenant['name']} removido com sucesso.");
                Helpers::redirect('/');
            } catch (Throwable $e) {
                Helpers::flash('error', 'Erro ao remover portal: ' . $e->getMessage());
                Helpers::redirect("/tenants/{$tenantId}");
            }
        }
    }
}

// Auditoria global
if ($path === '/audit' && $method === 'GET') {
    $logs = $pdo->query('
        SELECT l.*, t.name AS tenant_name
        FROM license_audit_logs l
        LEFT JOIN municipality_tenants t ON t.id = l.tenant_id
        ORDER BY l.created_at DESC
        LIMIT 150
    ')->fetchAll();
    render('audit', ['logs' => $logs]);
}

http_response_code(404);
echo 'Página não encontrada no Master Panel.';
exit;

// =========================================================================
// Funções auxiliares locais
// =========================================================================
function render(string $view, array $data = []): never
{
    extract($data, EXTR_SKIP);
    if ($view === 'login') {
        require __DIR__ . '/../views/login.php';
        exit;
    }
    ob_start();
    require __DIR__ . "/../views/{$view}.php";
    $content = ob_get_clean();
    require __DIR__ . '/../views/layout.php';
    exit;
}

function fetchTenantOr404(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM municipality_tenants WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (! $row) {
        http_response_code(404);
        echo 'Portal não encontrado.';
        exit;
    }
    return $row;
}

function findTenantByHost(PDO $pdo, string $host): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM municipality_tenants WHERE LOWER(custom_domain) = ? LIMIT 1');
    $stmt->execute([$host]);
    $byCustom = $stmt->fetch();
    if ($byCustom) {
        return $byCustom;
    }

    $parts = explode('.', $host);
    if (count($parts) >= 2) {
        $sub = $parts[0];
        $rest = implode('.', array_slice($parts, 1));
        $stmt2 = $pdo->prepare("
            SELECT * FROM municipality_tenants
            WHERE LOWER(subdomain) = ?
              AND (LOWER(base_domain) = ? OR ? IN ('localhost', 'local', '127.0.0.1.nip.io'))
            LIMIT 1
        ");
        $stmt2->execute([$sub, $rest, $rest]);
        $bySub = $stmt2->fetch();
        if ($bySub) {
            return $bySub;
        }
    }

    return null;
}

function buildLicenseEvaluation(PDO $pdo, array $tenant, bool $requireProvisioned): array
{
    $tenantId = (int) $tenant['id'];
    $pdo->prepare('UPDATE municipality_tenants SET last_accessed_at = NOW() WHERE id = ?')->execute([$tenantId]);

    $payload = [
        'id'            => $tenantId,
        'name'          => (string) $tenant['name'],
        'slug'          => (string) $tenant['slug'],
        'hosting_mode'  => (string) ($tenant['hosting_mode'] ?? 'saas'),
        'db_name'       => (string) $tenant['db_name'],
        'license_key'   => (string) $tenant['license_key'],
        'plan'          => (string) $tenant['plan'],
        'status'        => (string) $tenant['status'],
        'expires_at'    => $tenant['expires_at'],
        'max_users'     => (int) $tenant['max_users'],
        'app_name'      => (string) $tenant['app_name'],
        'primary_color' => (string) $tenant['primary_color'],
        'accent_color'  => (string) $tenant['accent_color'],
    ];

    if ($requireProvisioned && ($tenant['hosting_mode'] ?? 'saas') === 'saas' && empty($tenant['db_provisioned'])) {
        return [
            'ok'      => true,
            'matched' => true,
            'allowed' => false,
            'title'   => 'Portal em Provisionamento',
            'message' => 'O banco de dados deste município ainda está sendo inicializado.',
            'tenant'  => $payload,
        ];
    }

    if (Helpers::isSuspended($tenant)) {
        return [
            'ok'      => true,
            'matched' => true,
            'allowed' => false,
            'title'   => 'Licença Suspensa',
            'message' => (string) ($tenant['suspension_reason'] ?: 'O acesso ao portal deste município está temporariamente suspenso pela administração central.'),
            'tenant'  => $payload,
        ];
    }

    if (Helpers::isExpired($tenant)) {
        if ($tenant['status'] !== 'expired') {
            $pdo->prepare('UPDATE municipality_tenants SET status = \'expired\' WHERE id = ?')->execute([$tenantId]);
            $payload['status'] = 'expired';
        }
        $expBr = Helpers::formatDateBr($tenant['expires_at']);
        return [
            'ok'      => true,
            'matched' => true,
            'allowed' => false,
            'title'   => 'Licença Expirada',
            'message' => "A licença de uso deste portal venceu em {$expBr}. Entre em contato com o suporte para renovação.",
            'tenant'  => $payload,
        ];
    }

    return [
        'ok'      => true,
        'matched' => true,
        'allowed' => true,
        'tenant'  => $payload,
    ];
}
