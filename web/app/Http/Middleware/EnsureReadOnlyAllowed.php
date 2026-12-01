<?php

namespace App\Http\Middleware;

use App\Support\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Barra qualquer gravação (POST/PUT/PATCH/DELETE) do usuário Visualizador, na web e na API mobile.
 * Leituras (GET/HEAD) passam normalmente. Usar depois de 'auth.session' ou 'auth.mobile'.
 *
 * Exceções: ações que não alteram prestações (trocar a esfera exibida, marcar notificações
 * como lidas, perguntas ao assistente documental).
 */
class EnsureReadOnlyAllowed
{
    public const MESSAGE = 'Seu acesso é somente para visualização.';

    /** Caminhos (sem a barra inicial) liberados para gravação do visualizador. */
    private const ALLOWED = [
        'sphere',
        'notifications/*',
        'accountability/*/assistant',
        'api/mobile/notifications/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || ! Role::isReadOnly($this->role($request)) || $request->is(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'error' => self::MESSAGE, 'read_only' => true], 403);
        }

        return back()->with('error', self::MESSAGE);
    }

    private function role(Request $request): string
    {
        // API mobile: usuário resolvido pelo token; web: sessão
        $user = $request->is('api/*') ? $request->user() : null;

        return $user !== null ? Role::normalize($user->role ?? null) : Role::fromSession();
    }
}
