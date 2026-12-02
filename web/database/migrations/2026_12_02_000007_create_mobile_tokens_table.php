<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WEB-01 / SEC-05: tokens do app mobile saem do cache e passam a ficar no banco.
 * - `php artisan cache:clear` deixa de desconectar todos os usuários do app;
 * - é possível revogar todos os tokens de um usuário (troca/redefinição de senha).
 *
 * Só o hash SHA-256 do token é gravado (o token em claro fica apenas no aparelho).
 * Sem chave estrangeira para users: users.id é INT UNSIGNED legado (tipo diferente) e a tabela
 * não tem FKs em lugar nenhum; a limpeza ao excluir usuário fica a cargo do código.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobile_tokens')) {
            return;
        }

        Schema::create('mobile_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->char('token_hash', 64)->unique();
            // DEFAULT explícito: em MySQL com explicit_defaults_for_timestamp=OFF (padrão do 5.7) a primeira
            // coluna TIMESTAMP NOT NULL sem default ganharia "ON UPDATE CURRENT_TIMESTAMP" e o vencimento
            // seria reescrito a cada UPDATE (ex.: ao gravar last_used_at). O código sempre informa o valor.
            $table->timestamp('expires_at')->useCurrent()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_tokens');
    }
};
