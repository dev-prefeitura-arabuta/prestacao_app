<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prestações Estaduais e Federais:
 * - public_accountability.sphere: esfera da prestação (registros existentes = estadual);
 * - user_accountability_permissions.sphere: permissões por item passam a ser por esfera (existentes = estadual);
 * - accountability_checklist_items: catálogo de itens por esfera (antes fixo no código). O Estadual é
 *   carregado com os 24 itens que já existiam; o Federal começa vazio e é cadastrado pelo administrador.
 */
return new class extends Migration
{
    private const ESTADUAL_ITEMS = [
        1  => ['Balancete de prestação de contas - receita/despesa/saldos;', 'Balancete'],
        2  => ['Cópias das notas de empenho;', 'Empenho'],
        3  => ['Cópias de notas fiscais;', 'Notas'],
        4  => ['Comprovante de pagamento de encargos tributários incidentes sobre cada etapa executada;', 'Encargos'],
        5  => ['Ordem de serviço;', 'Ordem'],
        6  => ['Medição do período completo;', 'Medição'],
        7  => ['Laudo técnico de engenharia - relatório simplificado com descrição das etapas executadas;', 'Laudo'],
        8  => ['Acervo fotográfico atual do objeto;', 'Fotos'],
        9  => ['Relação de bens adquiridos/produzidos/construídos;', 'Bens'],
        10 => ['Anotação de Responsabilidade Técnica (ART) de execução e fiscalização;', 'ART'],
        11 => ['Aporte da contrapartida - comprovado no extrato bancário da conta específica;', 'Aporte'],
        12 => ['Execução da contrapartida - quando em bens e serviços;', 'Contrapartida'],
        13 => ['Extrato bancário com movimentação completa do período;', 'Extrato'],
        14 => ['Extrato bancário completo da aplicação financeira;', 'Aplicação'],
        15 => ['Conciliação bancária (se houver);', 'Conciliação'],
        16 => ['Identificação oficial da marca do Governo do Estado - placa de obras;', 'Placa'],
        17 => ['Cadastro Nacional de Obras (CNO) - até 30 (trinta) dias do início da obra;', 'CNO'],
        18 => ['Parecer do órgão de controle interno municipal;', 'Parecer'],
        19 => ['Certidão Negativa de Débitos (CND) da obra - final de obras;', 'CND'],
        20 => ['Comprovante de devolução de saldos;', 'Devolução'],
        21 => ['Comprovante de recolhimento de rendimento de recursos;', 'Rendimento'],
        22 => ['Relatório de execução físico-financeira;', 'Relatório'],
        23 => ['Termo de aceitação definitiva do objeto;', 'Aceitação'],
        24 => ['Termo de encerramento da execução do objeto - fim da execução dos recursos, para consolidação do Termo de Compromisso.', 'Encerramento'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('public_accountability') && ! Schema::hasColumn('public_accountability', 'sphere')) {
            Schema::table('public_accountability', function (Blueprint $table) {
                $table->string('sphere', 20)->default('estadual')->after('title');
                $table->index('sphere', 'public_accountability_sphere_index');
            });
        }

        if (Schema::hasTable('user_accountability_permissions') && ! Schema::hasColumn('user_accountability_permissions', 'sphere')) {
            Schema::table('user_accountability_permissions', function (Blueprint $table) {
                $table->string('sphere', 20)->default('estadual')->after('user_id');
                $table->index(['user_id', 'sphere'], 'user_permissions_user_sphere_index');
            });
        }

        if (! Schema::hasTable('accountability_checklist_items')) {
            Schema::create('accountability_checklist_items', function (Blueprint $table) {
                $table->increments('id');
                $table->string('sphere', 20);
                $table->unsignedInteger('item_number');
                $table->string('title', 500);
                $table->string('short_title', 40);
                $table->timestamps();
                $table->unique(['sphere', 'item_number'], 'checklist_items_sphere_number_unique');
            });

            $now  = now();
            $rows = [];
            foreach (self::ESTADUAL_ITEMS as $number => [$title, $short]) {
                $rows[] = [
                    'sphere'      => 'estadual',
                    'item_number' => $number,
                    'title'       => $title,
                    'short_title' => $short,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ];
            }
            DB::table('accountability_checklist_items')->insert($rows);
        }
    }

    public function down(): void
    {
        // Sem a coluna, prestações federais virariam estaduais silenciosamente (com itens errados).
        if (Schema::hasColumn('public_accountability', 'sphere')
            && DB::table('public_accountability')->where('sphere', 'federal')->exists()) {
            throw new RuntimeException('Existem prestações federais cadastradas; o rollback descaracterizaria esses registros.');
        }

        Schema::dropIfExists('accountability_checklist_items');

        if (Schema::hasColumn('user_accountability_permissions', 'sphere')) {
            // Permissões federais não existem antes desta migration.
            DB::table('user_accountability_permissions')->where('sphere', '!=', 'estadual')->delete();
            Schema::table('user_accountability_permissions', function (Blueprint $table) {
                $table->dropIndex('user_permissions_user_sphere_index');
                $table->dropColumn('sphere');
            });
        }

        if (Schema::hasColumn('public_accountability', 'sphere')) {
            Schema::table('public_accountability', function (Blueprint $table) {
                $table->dropIndex('public_accountability_sphere_index');
                $table->dropColumn('sphere');
            });
        }
    }
};
