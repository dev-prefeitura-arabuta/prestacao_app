<?php

namespace App\Http\Middleware;

use App\Models\GeneralSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ResolveTenantMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up')) {
            return $next($request);
        }

        $licenseServer = rtrim((string) env('LICENSE_SERVER_URL', ''), '/');
        if ($licenseServer === '') {
            return $next($request);
        }

        $secret = (string) env('LICENSE_API_SECRET', '');
        $fixedLicenseKey = trim((string) env('TENANT_LICENSE_KEY', ''));

        // MODO 1: On-Premise (servidor próprio do município com TENANT_LICENSE_KEY fixa no .env)
        if ($fixedLicenseKey !== '') {
            $eval = $this->validateOnPremiseLicense($licenseServer, $secret, $fixedLicenseKey);
            if ($eval === null) {
                // Fail-open gracioso se a central estiver temporariamente inacessível
                return $next($request);
            }

            if (empty($eval['allowed'])) {
                return $this->blockedResponse(
                    $request,
                    (array) ($eval['tenant'] ?? ['name' => 'Portal Municipal', 'license_key' => $fixedLicenseKey]),
                    (string) ($eval['title'] ?? 'Licença Bloqueada'),
                    (string) ($eval['message'] ?? 'A licença deste servidor não está ativa.')
                );
            }

            if (! empty($eval['tenant'])) {
                $tenantObj = (object) $eval['tenant'];
                app()->instance('current_tenant', $tenantObj);
                View::share('currentTenant', $tenantObj);
            }

            return $next($request);
        }

        // MODO 2: SaaS Multi-Tenant (resolução automática por domínio próprio ou subdomínio)
        $host = $this->normalizeHost($request->getHost());
        if ($host === '' || $host === '127.0.0.1' || $host === 'localhost') {
            return $next($request);
        }

        $eval = $this->resolveSaasTenant($licenseServer, $secret, $host);
        if ($eval === null || empty($eval['matched'])) {
            return $next($request);
        }

        $tenantArr = (array) ($eval['tenant'] ?? []);
        if (empty($eval['allowed'])) {
            return $this->blockedResponse(
                $request,
                $tenantArr,
                (string) ($eval['title'] ?? 'Licença Bloqueada'),
                (string) ($eval['message'] ?? 'O acesso a este portal está bloqueado.')
            );
        }

        // Alterna a conexão padrão 'pgsql' para o banco PostgreSQL isolado do município
        if (! empty($tenantArr['db_name'])) {
            config(['database.connections.pgsql.database' => (string) $tenantArr['db_name']]);
            DB::purge('pgsql');
            DB::reconnect('pgsql');
            GeneralSettings::clearCache();
        }

        $tenantObj = (object) $tenantArr;
        app()->instance('current_tenant', $tenantObj);
        View::share('currentTenant', $tenantObj);

        return $next($request);
    }

    private function resolveSaasTenant(string $serverUrl, string $secret, string $host): ?array
    {
        $cacheKey = 'license_resolve_' . md5($host);
        $ttl = max(0, (int) env('LICENSE_CACHE_SECONDS', 10));

        $fetcher = function () use ($serverUrl, $secret, $host): ?array {
            try {
                $resp = Http::timeout(4)
                    ->withHeaders(['X-License-Secret' => $secret])
                    ->get("{$serverUrl}/api/tenants/resolve", ['host' => $host]);

                if ($resp->ok() || $resp->status() === 403) {
                    $json = $resp->json();
                    return is_array($json) ? $json : null;
                }
            } catch (Throwable) {
            }
            return null;
        };

        return $ttl > 0 ? Cache::remember($cacheKey, $ttl, $fetcher) : $fetcher();
    }

    private function validateOnPremiseLicense(string $serverUrl, string $secret, string $licenseKey): ?array
    {
        $cacheKey = 'license_onprem_' . md5($licenseKey);
        $ttl = max(0, (int) env('LICENSE_CACHE_SECONDS', 10));

        $fetcher = function () use ($serverUrl, $secret, $licenseKey): ?array {
            try {
                $resp = Http::timeout(4)
                    ->withHeaders(['X-License-Secret' => $secret])
                    ->post("{$serverUrl}/api/licenses/validate", ['license_key' => $licenseKey]);

                if ($resp->ok() || $resp->status() === 403) {
                    $json = $resp->json();
                    return is_array($json) ? $json : null;
                }
            } catch (Throwable) {
            }
            return null;
        };

        return $ttl > 0 ? Cache::remember($cacheKey, $ttl, $fetcher) : $fetcher();
    }

    private function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        return $host;
    }

    private function blockedResponse(Request $request, array $tenant, string $title, string $message): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'ok'           => false,
                'error'        => $title,
                'message'      => $message,
                'municipality' => $tenant['name'] ?? null,
                'license_key'  => $tenant['license_key'] ?? null,
                'status'       => $tenant['status'] ?? null,
            ], 403);
        }

        return response()->view('errors.license-blocked', [
            'tenant'  => (object) $tenant,
            'title'   => $title,
            'message' => $message,
        ], 403);
    }
}
