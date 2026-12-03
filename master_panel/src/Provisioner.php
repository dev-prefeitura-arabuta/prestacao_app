<?php

declare(strict_types=1);

namespace MasterPanel;

use PDO;
use RuntimeException;
use Throwable;

final class Provisioner
{
    public static function provisionSaas(array $tenant, ?array $initialAdmin = null): array
    {
        $dbName = self::validateDbName((string) $tenant['db_name']);
        $created = self::createDatabaseIfMissing($dbName);
        self::enablePgVector($dbName);
        $migrationOutput = self::runPortalMigrations($dbName);
        self::seedSettingsAndAdmin($tenant, $initialAdmin);

        $stmt = Database::pdo()->prepare(
            'UPDATE municipality_tenants SET db_provisioned = TRUE, db_provisioned_at = NOW(), updated_at = NOW() WHERE id = ?'
        );
        $stmt->execute([(int) $tenant['id']]);

        return [
            'database_created' => $created,
            'db_name'          => $dbName,
            'migration_output' => trim($migrationOutput),
        ];
    }

    public static function runPortalMigrations(string $dbName): string
    {
        $dbName = self::validateDbName($dbName);
        $portalPath = rtrim(Config::get('PORTAL_WEB_PATH', ''), '/\\');
        $phpBin = Config::get('PHP_BINARY', PHP_BINARY ?: 'php');

        if ($portalPath === '' || ! is_file($portalPath . DIRECTORY_SEPARATOR . 'artisan')) {
            throw new RuntimeException("PORTAL_WEB_PATH não aponta para um projeto Laravel válido ({$portalPath}).");
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = array_merge($_ENV, getenv() ?: [], [
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST'       => Config::get('DB_HOST', '127.0.0.1'),
            'DB_PORT'       => Config::get('DB_PORT', '5432'),
            'DB_DATABASE'   => $dbName,
            'DB_USERNAME'   => Config::get('DB_USERNAME', 'postgres'),
            'DB_PASSWORD'   => Config::get('DB_PASSWORD', 'postgres'),
        ]);

        $cmd = escapeshellarg($phpBin) . ' artisan migrate --force';
        $proc = proc_open($cmd, $descriptors, $pipes, $portalPath, $env);
        if (! is_resource($proc)) {
            throw new RuntimeException('Não foi possível iniciar o processo de migrations do portal.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0) {
            throw new RuntimeException("Falha nas migrations (exit {$code}): " . trim($stderr . "\n" . $stdout));
        }

        return $stdout;
    }

    public static function getTenantStats(array $tenant): array
    {
        if (($tenant['hosting_mode'] ?? 'saas') !== 'saas' || empty($tenant['db_provisioned'])) {
            return ['users' => 0, 'accountabilities' => 0, 'rag_chunks' => 0, 'online' => false];
        }

        try {
            $pdo = self::connectTenant((string) $tenant['db_name']);
            $users = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE COALESCE(is_developer, FALSE) = FALSE')->fetchColumn();
            $accs  = (int) $pdo->query('SELECT COUNT(*) FROM public_accountability')->fetchColumn();
            $rag   = 0;
            try {
                $rag = (int) $pdo->query('SELECT COUNT(*) FROM rag_document_chunks')->fetchColumn();
            } catch (Throwable) {
            }
            return ['users' => $users, 'accountabilities' => $accs, 'rag_chunks' => $rag, 'online' => true];
        } catch (Throwable) {
            return ['users' => 0, 'accountabilities' => 0, 'rag_chunks' => 0, 'online' => false];
        }
    }

    public static function dropDatabase(string $dbName): void
    {
        $dbName = self::validateDbName($dbName);
        $pdo = Database::serverPdo();
        $stmt = $pdo->prepare('SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ? AND pid <> pg_backend_pid()');
        $stmt->execute([$dbName]);
        $pdo->exec("DROP DATABASE IF EXISTS \"{$dbName}\"");
    }

    public static function generateNginxConfig(array $tenant): string
    {
        $domains = [];
        if (! empty($tenant['custom_domain'])) {
            $domains[] = strtolower(trim((string) $tenant['custom_domain']));
        }
        if (! empty($tenant['subdomain'])) {
            $base = trim((string) ($tenant['base_domain'] ?: Config::get('TENANT_BASE_DOMAIN', 'seudominio.com.br')));
            $domains[] = strtolower(trim((string) $tenant['subdomain']) . '.' . $base);
        }
        $serverNames = implode(' ', array_unique($domains)) ?: Helpers::primaryHost($tenant);

        return <<<NGINX
server {
    listen 80;
    server_name {$serverNames};

    root /var/www/prestacao_app/web/public_html;
    index index.php index.html;

    client_max_body_size 50M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
    }
}
NGINX;
    }

    public static function generateOnPremiseEnvSnippet(array $tenant): string
    {
        $url = rtrim(Config::get('APP_URL', 'http://127.0.0.1:8100'), '/');
        $secret = Config::get('LICENSE_API_SECRET', '');
        $key = (string) $tenant['license_key'];

        return <<<ENV
# Cole estas linhas no arquivo web/.env do servidor do município
LICENSE_SERVER_URL={$url}
LICENSE_API_SECRET={$secret}
TENANT_LICENSE_KEY={$key}
ENV;
    }

    private static function createDatabaseIfMissing(string $dbName): bool
    {
        $pdo = Database::serverPdo();
        $stmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $stmt->execute([$dbName]);
        if ($stmt->fetchColumn() !== false) {
            return false;
        }
        $pdo->exec("CREATE DATABASE \"{$dbName}\" WITH ENCODING 'UTF8'");
        return true;
    }

    private static function enablePgVector(string $dbName): void
    {
        try {
            $pdo = self::connectTenant($dbName);
            $pdo->exec('CREATE EXTENSION IF NOT EXISTS vector');
        } catch (Throwable) {
        }
    }

    private static function seedSettingsAndAdmin(array $tenant, ?array $initialAdmin): void
    {
        $pdo = self::connectTenant((string) $tenant['db_name']);

        $existing = $pdo->query('SELECT id FROM general_settings LIMIT 1')->fetchColumn();
        if ($existing === false) {
            $stmt = $pdo->prepare('
                INSERT INTO general_settings (app_name, company_name, cnpj, pdf_cover_primary_color, pdf_cover_accent_color, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, NOW(), NOW())
            ');
            $stmt->execute([
                (string) ($tenant['app_name'] ?: 'Sistema de Prestação de Contas'),
                (string) $tenant['name'],
                (string) ($tenant['cnpj'] ?? ''),
                (string) ($tenant['primary_color'] ?: '#0f172a'),
                (string) ($tenant['accent_color'] ?: '#dd4814'),
            ]);
        } else {
            $stmt = $pdo->prepare('
                UPDATE general_settings
                SET app_name = ?, company_name = ?, cnpj = ?, pdf_cover_primary_color = ?, pdf_cover_accent_color = ?, updated_at = NOW()
                WHERE id = ?
            ');
            $stmt->execute([
                (string) ($tenant['app_name'] ?: 'Sistema de Prestação de Contas'),
                (string) $tenant['name'],
                (string) ($tenant['cnpj'] ?? ''),
                (string) ($tenant['primary_color'] ?: '#0f172a'),
                (string) ($tenant['accent_color'] ?: '#dd4814'),
                (int) $existing,
            ]);
        }

        if ($initialAdmin !== null && ! empty($initialAdmin['email']) && ! empty($initialAdmin['password'])) {
            $email = strtolower(trim((string) $initialAdmin['email']));
            $check = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
            $check->execute([$email]);
            if ($check->fetchColumn() === false) {
                $ins = $pdo->prepare('
                    INSERT INTO users (name, email, whatsapp, password_hashed, role, is_primary_admin, is_developer, notifications_enabled, created_at, updated_at)
                    VALUES (?, ?, ?, ?, \'admin\', TRUE, FALSE, TRUE, NOW(), NOW())
                ');
                $ins->execute([
                    trim((string) ($initialAdmin['name'] ?: 'Administrador ' . $tenant['name'])),
                    $email,
                    trim((string) ($initialAdmin['whatsapp'] ?? '')),
                    password_hash((string) $initialAdmin['password'], PASSWORD_BCRYPT),
                ]);
            }
        }
    }

    private static function connectTenant(string $dbName): PDO
    {
        return Database::connectTo(
            Config::get('DB_HOST', '127.0.0.1'),
            Config::get('DB_PORT', '5432'),
            self::validateDbName($dbName),
            Config::get('DB_USERNAME', 'postgres'),
            Config::get('DB_PASSWORD', 'postgres')
        );
    }

    private static function validateDbName(string $dbName): string
    {
        $clean = strtolower(trim($dbName));
        if (! preg_match('/^[a-z][a-z0-9_]{2,58}$/', $clean)) {
            throw new RuntimeException("Nome de banco inválido: {$dbName}");
        }
        return $clean;
    }
}
