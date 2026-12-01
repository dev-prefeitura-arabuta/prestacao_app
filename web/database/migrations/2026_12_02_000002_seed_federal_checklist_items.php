<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Checklist inicial das prestações Federais (transferências voluntárias da União:
 * convênios e contratos de repasse via Transferegov). Serve de ponto de partida:
 * o administrador pode renomear, remover ou acrescentar itens em "Itens do Checklist".
 *
 * Só insere se a esfera Federal ainda não tiver nenhum item, para não sobrescrever
 * o que já foi cadastrado manualmente.
 */
return new class extends Migration
{
    private const FEDERAL_ITEMS = [
        1  => ['Relatório de cumprimento do objeto;', 'Cumprimento'],
        2  => ['Relatório de execução físico-financeira;', 'Físico-financeiro'],
        3  => ['Demonstrativo da execução da receita e da despesa;', 'Receita/Despesa'],
        4  => ['Relação de pagamentos efetuados (OBTV) com os respectivos favorecidos;', 'Pagamentos'],
        5  => ['Notas fiscais e demais documentos de despesa registrados no Transferegov;', 'Notas'],
        6  => ['Processo licitatório, contrato e aditivos (Lei nº 14.133/2021);', 'Licitação'],
        7  => ['Boletins de medição atestados pela fiscalização;', 'Medição'],
        8  => ['Anotação/Registro de Responsabilidade Técnica (ART/RRT) de execução e fiscalização;', 'ART/RRT'],
        9  => ['Relatório fotográfico da execução do objeto;', 'Fotos'],
        10 => ['Placa de obra conforme o Manual de Uso da Marca do Governo Federal;', 'Placa'],
        11 => ['Relação de bens adquiridos, produzidos ou construídos;', 'Bens'],
        12 => ['Comprovante do aporte da contrapartida na conta específica;', 'Contrapartida'],
        13 => ['Extrato da conta bancária específica com movimentação completa;', 'Extrato'],
        14 => ['Extrato da aplicação financeira dos recursos;', 'Aplicação'],
        15 => ['Conciliação bancária (se houver);', 'Conciliação'],
        16 => ['Cadastro Nacional de Obras (CNO) e Certidão Negativa de Débitos (CND) da obra;', 'CNO/CND'],
        17 => ['Comprovante de recolhimento do saldo remanescente e dos rendimentos (GRU);', 'Devolução GRU'],
        18 => ['Termo de recebimento/aceitação definitiva do objeto.', 'Aceitação'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('accountability_checklist_items')) {
            return;
        }

        if (DB::table('accountability_checklist_items')->where('sphere', 'federal')->exists()) {
            return;
        }

        $now  = now();
        $rows = [];
        foreach (self::FEDERAL_ITEMS as $number => [$title, $short]) {
            $rows[] = [
                'sphere'      => 'federal',
                'item_number' => $number,
                'title'       => $title,
                'short_title' => $short,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }
        DB::table('accountability_checklist_items')->insert($rows);
    }

    public function down(): void
    {
        // Itens já usados por prestações federais não podem sumir (status/anexos apontam para o número).
        if (DB::table('public_accountability')->where('sphere', 'federal')->exists()) {
            return;
        }

        DB::table('accountability_checklist_items')
            ->where('sphere', 'federal')
            ->whereIn('item_number', array_keys(self::FEDERAL_ITEMS))
            ->delete();
    }
};
