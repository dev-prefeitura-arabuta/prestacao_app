<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MigrateMysqlToPostgresCommand extends Command
{
    protected $signature = 'db:migrate-to-postgres {--truncate : Limpa tabelas no PostgreSQL antes de copiar}';

    protected $description = 'Copia todos os dados do banco MySQL atual para o banco PostgreSQL (preservando IDs e sequences)';

    public function handle(): int
    {
        $tables = [
            'users',
            'password_reset_tokens',
            'general_settings',
            'config_smtp',
            'config_whatsapp',
            'public_accountability',
            'public_accountability_attachments',
            'public_accountability_history',
            'public_accountability_item_statuses',
            'user_accountability_permissions',
            'accountability_attachment_ai_extractions',
            'accountability_spreadsheet_entries',
            'whatsapp_overdue_notifications',
            'admin_notifications',
        ];

        try {
            DB::connection('mysql')->getPdo();
            $this->info('Conexão MySQL (origem): OK');
        } catch (Throwable $e) {
            $this->error('Falha ao conectar no MySQL: ' . $e->getMessage());
            return self::FAILURE;
        }

        try {
            DB::connection('pgsql')->getPdo();
            $this->info('Conexão PostgreSQL (destino): OK');
        } catch (Throwable $e) {
            $this->error('Falha ao conectar no PostgreSQL: ' . $e->getMessage());
            return self::FAILURE;
        }

        foreach ($tables as $table) {
            if (! Schema::connection('mysql')->hasTable($table)) {
                $this->line("  - [ignorado] {$table} não existe no MySQL");
                continue;
            }
            if (! Schema::connection('pgsql')->hasTable($table)) {
                $this->warn("  - [aviso] {$table} não existe no PostgreSQL (rode php artisan migrate primeiro)");
                continue;
            }

            if ($this->option('truncate')) {
                DB::connection('pgsql')->table($table)->truncate();
            }

            $rows = DB::connection('mysql')->table($table)->get();
            $pgCols = Schema::connection('pgsql')->getColumnListing($table);
            $pgColSet = array_flip($pgCols);
            $copied = 0;

            foreach ($rows as $row) {
                $arr = [];
                foreach ((array) $row as $col => $val) {
                    if (isset($pgColSet[$col])) {
                        $arr[$col] = $val;
                    }
                }
                if (empty($arr)) {
                    continue;
                }

                try {
                    DB::connection('pgsql')->table($table)->insertOrIgnore($arr);
                    $copied++;
                } catch (Throwable $e) {
                    $this->warn("    Erro ao inserir em {$table}: " . $e->getMessage());
                }
            }

            // Ajusta a sequence do PostgreSQL para o maior ID copiado
            if (isset($pgColSet['id'])) {
                try {
                    DB::connection('pgsql')->statement(
                        "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1), true)"
                    );
                } catch (Throwable) {
                }
            }

            $this->info("  ✓ {$table}: {$copied} registro(s) migrado(s)");
        }

        $this->info('Migração MySQL → PostgreSQL finalizada! Agora rode: php artisan rag:index');
        return self::SUCCESS;
    }
}
