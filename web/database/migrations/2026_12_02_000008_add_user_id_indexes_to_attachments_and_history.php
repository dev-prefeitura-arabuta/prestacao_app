<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BUS-10 (parcial): índices nas colunas de junção com users que ainda não tinham índice.
 * Servem às consultas por usuário (quem enviou o anexo, ações de um usuário no histórico),
 * à checagem de órfãos e, se um dia forem criadas chaves estrangeiras, o MySQL já terá o índice exigido.
 *
 * Nenhuma FK é criada: as tabelas vieram do sistema legado e podem ter registros órfãos
 * (a criação falharia em produção), e users.id é INT enquanto colunas novas usam BIGINT.
 * Idempotente: pula se já existir índice com o mesmo nome ou nas mesmas colunas.
 */
return new class extends Migration
{
    /** @var array<string, string> tabela => nome do índice em user_id */
    private const INDEXES = [
        'public_accountability_attachments' => 'attachments_user_id_index',
        'public_accountability_history'     => 'accountability_history_user_id_index',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $tableName => $index) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'user_id')) {
                continue;
            }
            if (Schema::hasIndex($tableName, $index) || Schema::hasIndex($tableName, ['user_id'])) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($index) {
                $table->index('user_id', $index);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $tableName => $index) {
            if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, $index)) {
                Schema::table($tableName, function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }
    }
};
