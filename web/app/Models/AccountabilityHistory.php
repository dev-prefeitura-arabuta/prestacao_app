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

    /**
     * Registra uma ação no histórico de auditoria. Nunca lança exceção (falha de log não bloqueia a ação).
     */
    public static function log(int $accountabilityId, int $userId, string $statusText): void
    {
        try {
            self::create([
                'accountability_id' => $accountabilityId,
                'user_id'           => $userId,
                'status'            => mb_substr($statusText, 0, 250),
            ]);
        } catch (Throwable) {
            // Ignora falha de log
        }
    }
}
