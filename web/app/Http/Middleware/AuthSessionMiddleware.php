<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige sessão web ativa e (SEC-09) recarrega o perfil do usuário do banco a cada requisição:
 * rebaixar um administrador, mudar o perfil ou excluir a conta vale imediatamente, sem esperar
 * o usuário sair. Os middlewares seguintes ('admin', 'developer', 'readonly') e os controllers
 * continuam lendo a sessão, que fica sempre sincronizada aqui.
 */
class AuthSessionMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! session('isLoggedIn')) {
            return redirect('/login')->with('error', 'Por favor, faça login para acessar esta página.');
        }

        $user = User::find((int) session('user_id'));
        if ($user === null) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('error', 'Sua conta não está mais disponível. Faça login novamente.');
        }

        $role = Role::normalize($user->role ?? null);
        if (session('user_role') !== $role || (bool) session('is_developer') !== $user->isDeveloper()) {
            session([
                'user_role'    => $role,
                'role'         => $role,
                'is_developer' => $user->isDeveloper(),
            ]);
        }

        return $next($request);
    }
}
