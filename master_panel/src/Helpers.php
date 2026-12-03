<?php

declare(strict_types=1);

namespace MasterPanel;

final class Helpers
{
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(24));
        }
        return (string) $_SESSION['_csrf'];
    }

    public static function verifyCsrf(): void
    {
        $sent = (string) ($_POST['_csrf'] ?? '');
        $real = (string) ($_SESSION['_csrf'] ?? '');
        if ($real === '' || ! hash_equals($real, $sent)) {
            http_response_code(419);
            echo 'Sessão expirada (CSRF inválido). Volte e tente novamente.';
            exit;
        }
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    public static function pullFlash(string $key): mixed
    {
        $val = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return $val;
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . $path);
        exit;
    }

    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function generateLicenseKey(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $parts = [];
        for ($i = 0; $i < 4; $i++) {
            $chunk = '';
            for ($j = 0; $j < 4; $j++) {
                $chunk .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $parts[] = $chunk;
        }
        return 'LIC-' . implode('-', $parts);
    }

    public static function sanitizeSlug(string $value): string
    {
        $str = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        $str = strtolower(trim($str));
        $str = preg_replace('/[^a-z0-9]+/', '-', $str) ?? '';
        return trim(substr($str, 0, 48), '-');
    }

    public static function buildDbName(string $slug): string
    {
        $clean = preg_replace('/[^a-z0-9]+/', '_', strtolower($slug)) ?? '';
        $clean = trim($clean, '_');
        if ($clean === '') {
            $clean = 'mun_' . bin2hex(random_bytes(3));
        }
        return 'tenant_' . substr($clean, 0, 45);
    }

    public static function isExpired(array $tenant): bool
    {
        if (($tenant['status'] ?? '') === 'expired') {
            return true;
        }
        $exp = $tenant['expires_at'] ?? null;
        if (empty($exp)) {
            return false;
        }
        return strtotime((string) $exp . ' 23:59:59') < time();
    }

    public static function isSuspended(array $tenant): bool
    {
        return ($tenant['status'] ?? '') === 'suspended';
    }

    public static function isLicenseValid(array $tenant): bool
    {
        return ! self::isSuspended($tenant)
            && ! self::isExpired($tenant)
            && in_array((string) ($tenant['status'] ?? ''), ['active', 'trial'], true);
    }

    public static function daysRemaining(array $tenant): ?int
    {
        $exp = $tenant['expires_at'] ?? null;
        if (empty($exp)) {
            return null;
        }
        $today = strtotime(date('Y-m-d'));
        $target = strtotime((string) $exp);
        return (int) floor(($target - $today) / 86400);
    }

    public static function primaryHost(array $tenant): string
    {
        if (in_array($tenant['domain_type'] ?? '', ['custom_domain', 'both'], true) && ! empty($tenant['custom_domain'])) {
            return strtolower(trim((string) $tenant['custom_domain']));
        }
        $base = trim((string) ($tenant['base_domain'] ?: Config::get('TENANT_BASE_DOMAIN', 'localhost')));
        return strtolower(trim((string) ($tenant['subdomain'] ?? $tenant['slug'] ?? '')) . '.' . $base);
    }

    public static function localPreviewUrl(array $tenant, int $port = 8000): string
    {
        $sub = (string) ($tenant['subdomain'] ?: $tenant['slug']);
        return "http://{$sub}.localhost:{$port}";
    }

    public static function statusLabel(array $tenant): string
    {
        if (self::isSuspended($tenant)) {
            return 'Suspensa';
        }
        if (self::isExpired($tenant)) {
            return 'Expirada';
        }
        return match ($tenant['status'] ?? '') {
            'trial'  => 'Avaliação (Trial)',
            'active' => 'Ativa',
            default  => ucfirst((string) ($tenant['status'] ?? '')),
        };
    }

    public static function planLabel(array $tenant): string
    {
        return match ($tenant['plan'] ?? '') {
            'trial'        => 'Trial',
            'basic'        => 'Básico',
            'professional' => 'Profissional',
            'enterprise'   => 'Enterprise',
            default        => ucfirst((string) ($tenant['plan'] ?? '')),
        };
    }

    public static function formatDateBr(?string $date): string
    {
        if (empty($date)) {
            return '—';
        }
        $ts = strtotime($date);
        return $ts ? date('d/m/Y', $ts) : $date;
    }

    public static function formatDateTimeBr(?string $dt): string
    {
        if (empty($dt)) {
            return '—';
        }
        $ts = strtotime($dt);
        return $ts ? date('d/m/Y H:i', $ts) : $dt;
    }
}
