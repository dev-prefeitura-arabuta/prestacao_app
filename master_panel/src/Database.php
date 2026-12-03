<?php

declare(strict_types=1);

namespace MasterPanel;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host = Config::get('DB_HOST', '127.0.0.1');
        $port = Config::get('DB_PORT', '5432');
        $db   = Config::get('DB_DATABASE', 'master_licenses');
        $user = Config::get('DB_USERNAME', 'postgres');
        $pass = Config::get('DB_PASSWORD', 'postgres');

        self::ensureDatabaseExists($host, $port, $db, $user, $pass);

        $pdo = self::connectTo($host, $port, $db, $user, $pass);
        self::ensureSchema($pdo);
        self::$pdo = $pdo;

        return self::$pdo;
    }

    public static function connectTo(string $host, string $port, string $db, string $user, string $pass): PDO
    {
        $dsn = "pgsql:host={$host};port={$port};dbname={$db}";
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    public static function serverPdo(): PDO
    {
        return self::connectTo(
            Config::get('DB_HOST', '127.0.0.1'),
            Config::get('DB_PORT', '5432'),
            'postgres',
            Config::get('DB_USERNAME', 'postgres'),
            Config::get('DB_PASSWORD', 'postgres')
        );
    }

    private static function ensureDatabaseExists(string $host, string $port, string $db, string $user, string $pass): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]{2,58}$/', $db)) {
            throw new RuntimeException("Nome de banco inválido: {$db}");
        }

        $adminPdo = self::connectTo($host, $port, 'postgres', $user, $pass);
        $stmt = $adminPdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $stmt->execute([$db]);
        if ($stmt->fetchColumn() === false) {
            $adminPdo->exec("CREATE DATABASE \"{$db}\" WITH ENCODING 'UTF8'");
        }
    }

    private static function ensureSchema(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS master_admins (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(150) NOT NULL UNIQUE,
                password_hashed VARCHAR(255) NOT NULL,
                is_active BOOLEAN NOT NULL DEFAULT TRUE,
                last_login_at TIMESTAMP NULL,
                created_at TIMESTAMP NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMP NOT NULL DEFAULT NOW()
            );

            CREATE TABLE IF NOT EXISTS municipality_tenants (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                slug VARCHAR(60) NOT NULL UNIQUE,
                cnpj VARCHAR(25) NULL,
                city VARCHAR(120) NULL,
                uf VARCHAR(2) NULL,
                contact_name VARCHAR(120) NULL,
                contact_email VARCHAR(150) NULL,
                contact_phone VARCHAR(40) NULL,

                hosting_mode VARCHAR(20) NOT NULL DEFAULT 'saas',
                domain_type VARCHAR(20) NOT NULL DEFAULT 'subdomain',
                subdomain VARCHAR(80) NULL UNIQUE,
                custom_domain VARCHAR(190) NULL UNIQUE,
                base_domain VARCHAR(190) NOT NULL DEFAULT 'localhost',

                db_name VARCHAR(80) NOT NULL UNIQUE,
                db_provisioned BOOLEAN NOT NULL DEFAULT FALSE,
                db_provisioned_at TIMESTAMP NULL,

                license_key VARCHAR(64) NOT NULL UNIQUE,
                plan VARCHAR(30) NOT NULL DEFAULT 'professional',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                starts_at DATE NULL,
                expires_at DATE NULL,
                max_users INTEGER NOT NULL DEFAULT 25,
                max_accountabilities INTEGER NULL,
                suspension_reason TEXT NULL,
                notes TEXT NULL,

                app_name VARCHAR(150) NOT NULL DEFAULT 'Sistema de Prestação de Contas',
                primary_color VARCHAR(20) NOT NULL DEFAULT '#0f172a',
                accent_color VARCHAR(20) NOT NULL DEFAULT '#dd4814',

                last_accessed_at TIMESTAMP NULL,
                created_at TIMESTAMP NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMP NOT NULL DEFAULT NOW()
            );

            CREATE TABLE IF NOT EXISTS license_audit_logs (
                id BIGSERIAL PRIMARY KEY,
                tenant_id BIGINT NULL REFERENCES municipality_tenants(id) ON DELETE SET NULL,
                master_admin_id BIGINT NULL,
                action VARCHAR(60) NOT NULL,
                description VARCHAR(255) NOT NULL,
                meta JSONB NULL,
                ip_address VARCHAR(45) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT NOW()
            );
        ");

        $count = (int) $pdo->query('SELECT COUNT(*) FROM master_admins')->fetchColumn();
        if ($count === 0) {
            $stmt = $pdo->prepare('INSERT INTO master_admins (name, email, password_hashed, is_active) VALUES (?, ?, ?, TRUE)');
            $stmt->execute([
                'Administrador Master',
                'master@sistema.local',
                password_hash('Master@2026', PASSWORD_BCRYPT),
            ]);
        }
    }

    public static function audit(
        string $action,
        string $description,
        ?int $tenantId = null,
        ?int $adminId = null,
        array $meta = [],
        ?string $ip = null
    ): void {
        $stmt = self::pdo()->prepare(
            'INSERT INTO license_audit_logs (tenant_id, master_admin_id, action, description, meta, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $tenantId,
            $adminId,
            $action,
            $description,
            json_encode($meta, JSON_UNESCAPED_UNICODE),
            $ip,
        ]);
    }
}
