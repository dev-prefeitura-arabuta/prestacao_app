<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O histórico de auditoria passou a ser consultado/agrupado por prestação (/history e /history/{id}).
 */
return new class extends Migration
{
    private const INDEX = 'accountability_history_accountability_id_index';

    public function up(): void
    {
        if (Schema::hasTable('public_accountability_history')
            && ! Schema::hasIndex('public_accountability_history', self::INDEX)) {
            Schema::table('public_accountability_history', function (Blueprint $table) {
                $table->index('accountability_id', self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('public_accountability_history')
            && Schema::hasIndex('public_accountability_history', self::INDEX)) {
            Schema::table('public_accountability_history', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }
};
