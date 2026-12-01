<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Throwable;

class AccountabilityHistory extends Model
{
    use SoftDeletes;

    protected $table = 'public_accountability_history';

    protected $fillable = [
        'accountability_id',
        'user_id',
        'status',
    ];

    /** Prestação a que o registro pertence (inclui prestações excluídas, para preservar a trilha). */
    public function accountability(): BelongsTo
    {
        return $this->belongsTo(Accountability::class, 'accountability_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** user_id usado em ações automáticas (agendador/comandos), sem usuário logado. */
    public const SYSTEM_USER_ID = 0;

    /** Limite do texto da ação (coluna TEXT; o limite só protege contra textos absurdos). */
    public const MAX_ACTION_LENGTH = 2000;

    /**
     * Registra uma ação no histórico de auditoria. Nunca lança exceção (falha de log não bloqueia a ação),
     * mas a falha é enviada ao log da aplicação para não sumir silenciosamente.
     */
    public static function log(int $accountabilityId, int $userId, string $statusText): void
    {
        try {
            self::create([
                'accountability_id' => $accountabilityId,
                'user_id'           => $userId,
                'status'            => mb_substr($statusText, 0, self::MAX_ACTION_LENGTH),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
