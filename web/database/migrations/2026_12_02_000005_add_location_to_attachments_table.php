<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fotos geolocalizadas: o app grava a posição GPS do aparelho no momento em que a foto
 * é tirada pela câmera. Anexos enviados pela web ou da galeria ficam sem localização.
 */
return new class extends Migration
{
    private const TABLE = 'public_accountability_attachments';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, 'latitude')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->decimal('latitude', 10, 7)->nullable()->after('file_size');
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                // Precisão informada pelo GPS, em metros
                $table->unsignedInteger('location_accuracy')->nullable()->after('longitude');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'latitude')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn(['latitude', 'longitude', 'location_accuracy']);
            });
        }
    }
};
