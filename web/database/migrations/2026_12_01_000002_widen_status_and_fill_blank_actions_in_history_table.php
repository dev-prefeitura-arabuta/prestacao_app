<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico de auditoria:
 * 1) "status" (texto da ação) passa de VARCHAR(255) para TEXT — ações longas (destinatários de e-mail,
 *    motivo de rejeição) eram cortadas em 250 caracteres.
 * 2) Registros gravados sem ação pelo app mobile antigo (enviava a chave "action", descartada pelo
 *    $fillable; corrigido no commit 6e4f5a0) recebem um texto genérico em vez de ficarem em branco.
 *    O texto original não existe em lugar nenhum, então não há como recuperá-lo.
 */
return new class extends Migration
{
    private const TABLE = 'public_accountability_history';

    private const LEGACY_BLANK_ACTION = 'Ação não registrada (versão antiga do app mobile)';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->text('status')->nullable()->change();
        });

        DB::table(self::TABLE)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', ''))
            ->update(['status' => self::LEGACY_BLANK_ACTION]);
    }

    /**
     * Volta a coluna para VARCHAR(255). Textos maiores são cortados antes, para a alteração não falhar.
     * O preenchimento dos registros em branco não é desfeito (o texto genérico continua sendo verdadeiro).
     */
    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)
            ->whereRaw('LENGTH(status) > 255')
            ->update(['status' => DB::raw('SUBSTR(status, 1, 255)')]);

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('status', 255)->nullable()->change();
        });
    }
};
