<?php

namespace App\Http\Middleware;

use App\Support\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe rotas Web (sessão) a administradores. Usar depois de 'auth.session', que recarrega
 * o perfil do banco a cada requisição (SEC-09): o papel lido aqui nunca está desatualizado.
 *
 * 'admin:viewer' também libera o Visualizador (telas de consulta das prestações).
 * As gravações dele continuam barradas pelo middleware 'readonly'.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next, ?string $allow = null): Response
    {
        $role    = Role::fromSession();
        $allowed = $role === Role::ADMIN || ($allow === Role::VIEWER && $role === Role::VIEWER);

        if (! $allowed) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'error' => 'Acesso restrito a administradores.'], 403);
            }

            return redirect('/accountability')->with('error', 'Acesso restrito a administradores.');
        }

        return $next($request);
    }
}
