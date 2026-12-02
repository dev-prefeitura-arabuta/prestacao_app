<?php

namespace App\Services;

use App\Models\MobileToken;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Tokens opacos da API mobile, gravados na tabela `mobile_tokens` (válidos por 7 dias).
 * Apenas o hash SHA-256 do token é armazenado. Por ficarem no banco, `cache:clear` não
 * desconecta ninguém e é possível revogar todos os tokens de um usuário.
 */
class MobileTokenService
{
    private const TTL_DAYS = 7;

    /** Intervalo mínimo entre gravações de last_used_at (evita um UPDATE por requisição). */
    private const TOUCH_INTERVAL_MINUTES = 5;

    public function issue(User $user): string
    {
        $token = bin2hex(random_bytes(32));

        // Limpeza barata dos vencidos (índice em expires_at)
        MobileToken::where('expires_at', '<', now())->delete();

        MobileToken::create([
            'user_id'    => (int) $user->id,
            'token_hash' => self::hash($token),
            'expires_at' => now()->addDays(self::TTL_DAYS),
        ]);

        return $token;
    }

    public function resolve(string $token): ?User
    {
        if ($token === '') {
            return null;
        }

        $row = MobileToken::where('token_hash', self::hash($token))
            ->where('expires_at', '>', now())
            ->first();
        if ($row === null) {
            return null;
        }

        $user = User::find((int) $row->user_id);
        if ($user === null) {
            $row->delete();

            return null;
        }

        if ($row->last_used_at === null || $row->last_used_at->lt(now()->subMinutes(self::TOUCH_INTERVAL_MINUTES))) {
            MobileToken::whereKey($row->id)->update(['last_used_at' => now()]);
        }

        return $user;
    }

    public function revoke(string $token): void
    {
        if ($token !== '') {
            MobileToken::where('token_hash', self::hash($token))->delete();
        }
    }

    /**
     * Revoga todos os tokens do usuário (troca/redefinição de senha, mudança de perfil, exclusão).
     * $exceptToken mantém a sessão do aparelho que fez a troca.
     *
     * @return int Quantidade de tokens revogados.
     */
    public function revokeAllFor(int $userId, ?string $exceptToken = null): int
    {
        $query = MobileToken::where('user_id', $userId);
        if ($exceptToken !== null && $exceptToken !== '') {
            $query->where('token_hash', '!=', self::hash($exceptToken));
        }

        return $query->delete();
    }

    /**
     * Lê o token do cabeçalho Authorization. O parâmetro ?token= só é aceito quando
     * $allowQuery = true (rotas de imagem carregadas diretamente pelo <Image> do app).
     */
    public static function extractToken(Request $request, bool $allowQuery = false): string
    {
        $bearer = (string) $request->bearerToken();
        if ($bearer !== '') {
            return trim($bearer);
        }

        return $allowQuery ? trim((string) $request->query('token', '')) : '';
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
