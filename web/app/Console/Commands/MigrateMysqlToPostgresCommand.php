<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MigrateMysqlToPostgresCommand extends Command
{
    protected $signature = 'db:migrate-to-postgres
        {--truncate : Limpa tabelas no PostgreSQL antes de copiar}
        {--mysql-host=127.0.0.1 : Host do MySQL de origem}
        {--mysql-port=3306 : Porta do MySQL de origem}
        {--mysql-db=sistema_prestacoes : Nome do banco MySQL de origem}
        {--mysql-user=root : Usuário do MySQL de origem}
        {--mysql-pass= : Senha do MySQL de origem}';

    protected $description = 'Copia todos os dados do banco MySQL atual para o banco PostgreSQL (preservando IDs e sequences)';

    public function handle(): int
    {
        config([
            'database.connections.mysql_source' => array_merge(
                config('database.connections.mysql', []),
                [
                    'driver' => 'mysql',
                    'host' => (string) $this->option('mysql-host'),
                    'port' => (string) $this->option('mysql-port'),
                    'database' => (string) $this->option('mysql-db'),
                    'username' => (string) $this->option('mysql-user'),
                    'password' => (string) ($this->option('mysql-pass') ?? ''),
                ]
            ),
        ]);
        DB::purge('mysql_source');

        $tables = [
            'users',
            'password_reset_tokens',
            'general_settings',
            'config_smtp',
            'config_whatsapp',
            'checklist_items',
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
            DB::connection('mysql_source')->getPdo();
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

        if ($this->option('truncate')) {
            foreach (array_reverse($tables) as $table) {
                if (Schema::connection('pgsql')->hasTable($table)) {
                    DB::connection('pgsql')->statement("TRUNCATE TABLE \"{$table}\" RESTART IDENTITY CASCADE");
                }
            }
        }

        foreach ($tables as $table) {
            if (! Schema::connection('mysql_source')->hasTable($table)) {
                $this->line("  - [ignorado] {$table} não existe no MySQL");
                continue;
            }
            if (! Schema::connection('pgsql')->hasTable($table)) {
                $this->warn("  - [aviso] {$table} não existe no PostgreSQL (rode php artisan migrate primeiro)");
                continue;
            }

            $rows = DB::connection('mysql_source')->table($table)->get();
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
