<?php
/**
 * Versão para impressão da trilha de auditoria de uma prestação.
 *
 * @var \App\DTOs\AuditHistory\AccountabilityAuditTrailDTO $trail
 * @var string $sphereLabel
 * @var string $appName
 * @var string|null $appLogoUrl
 * @var string|null $printedBy
 * @var \DateTimeInterface $printedAt
 */
// Impressão em ordem cronológica: do registro mais antigo ao mais recente.
$entries = array_reverse($trail->entries);
$total   = count($entries);
$first   = $entries[0] ?? null;
$last    = $total > 0 ? $entries[$total - 1] : null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Auditoria - <?= esc($trail->title) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 15mm 12mm 18mm;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            font-size: 10.5pt;
            color: #111827;
            background: #e5e7eb;
        }

        .toolbar {
            position: sticky;
            top: 0;
            display: flex;
            justify-content: center;
            gap: 0.6rem;
            padding: 0.75rem;
            background: #0f172a;
            z-index: 10;
        }

        .toolbar button {
            padding: 0.5rem 1.1rem;
            border-radius: 6px;
            border: 1px solid #334155;
            background: #1e293b;
            color: #f1f5f9;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
        }

        .toolbar button.primary { background: #2563eb; border-color: #2563eb; }

        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 1.25rem auto;
            padding: 15mm 12mm;
            background: #fff;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.15);
        }

        /* Cabeçalho do documento */
        .doc-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 10px;
            border-bottom: 2px solid #111827;
        }

        .doc-header img { max-height: 48px; max-width: 120px; object-fit: contain; }

        .doc-header .org { flex: 1; }
        .doc-header .org strong { display: block; font-size: 13pt; }
        .doc-header .org span { font-size: 9pt; color: #4b5563; }

        .doc-header .stamp {
            text-align: right;
            font-size: 8.5pt;
            color: #4b5563;
            line-height: 1.4;
        }

        .doc-title {
            margin: 16px 0 4px;
            text-align: center;
            font-size: 14pt;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .doc-subtitle {
            text-align: center;
            font-size: 9.5pt;
            color: #4b5563;
            margin-bottom: 14px;
        }

        /* Quadro de identificação */
        .info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            font-size: 9.5pt;
        }

        .info th, .info td { border: 1px solid #9ca3af; padding: 5px 8px; text-align: left; vertical-align: top; }
        .info th { width: 22%; background: #f3f4f6; font-weight: 600; }

        .tag-deleted {
            display: inline-block;
            margin-left: 6px;
            padding: 0 6px;
            border: 1px solid #b91c1c;
            border-radius: 3px;
            color: #b91c1c;
            font-size: 8pt;
            font-weight: 700;
            text-transform: uppercase;
        }

        h2 {
            font-size: 11pt;
            margin: 6px 0 6px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        /* Tabela de registros */
        .entries {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }

        .entries thead { display: table-header-group; } /* repete o cabeçalho em cada página */
        .entries tr { page-break-inside: avoid; break-inside: avoid; }

        .entries th {
            background: #111827;
            color: #fff;
            padding: 6px 8px;
            text-align: left;
            font-weight: 600;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .entries td { padding: 5px 8px; border-bottom: 1px solid #d1d5db; vertical-align: top; }
        .entries tbody tr:nth-child(even) td {
            background: #f9fafb;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .col-seq  { width: 6%;  text-align: center; }
        .col-code { width: 9%;  }
        .col-date { width: 17%; white-space: nowrap; }
        .col-user { width: 22%; }

        .empty { text-align: center; padding: 18px; color: #6b7280; font-style: italic; }

        .doc-footer {
            margin-top: 28px;
            padding-top: 8px;
            border-top: 1px solid #9ca3af;
            font-size: 8.5pt;
            color: #4b5563;
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .signature {
            margin: 48px auto 0;
            width: 60%;
            text-align: center;
            font-size: 9pt;
        }

        .signature .line { border-top: 1px solid #111827; padding-top: 4px; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">🖨 Imprimir / Salvar PDF</button>
        <button type="button" onclick="window.close()">Fechar</button>
    </div>

    <div class="sheet">
        <header class="doc-header">
            <?php if ($appLogoUrl): ?>
                <img src="<?= esc($appLogoUrl) ?>" alt="Logo">
            <?php endif; ?>
            <div class="org">
                <strong><?= esc($appName) ?></strong>
                <span>Prestação de Contas · Esfera <?= esc($sphereLabel) ?></span>
            </div>
            <div class="stamp">
                Emitido em <?= esc($printedAt->format('d/m/Y') . ' às ' . $printedAt->format('H:i')) ?><br>
                <?php if ($printedBy): ?>por <?= esc((string) $printedBy) ?><?php endif; ?>
            </div>
        </header>

        <h1 class="doc-title">Relatório de Histórico de Auditoria</h1>
        <p class="doc-subtitle">Trilha completa das movimentações registradas para a prestação de contas</p>

        <table class="info">
            <tr>
                <th>Prestação</th>
                <td>
                    <?= esc($trail->title) ?>
                    <?php if ($trail->deleted): ?><span class="tag-deleted">Excluída</span><?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>Esfera</th>
                <td><?= esc($sphereLabel) ?></td>
            </tr>
            <tr>
                <th>Período</th>
                <td>
                    <?php if ($first?->createdAt && $last?->createdAt): ?>
                        <?= esc($first->createdAt->format('d/m/Y H:i')) ?> a <?= esc($last->createdAt->format('d/m/Y H:i')) ?>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>Total de registros</th>
                <td><?= $total ?></td>
            </tr>
        </table>

        <h2>Movimentações</h2>
        <table class="entries">
            <thead>
                <tr>
                    <th class="col-seq">Nº</th>
                    <th class="col-code">Código</th>
                    <th class="col-date">Data / Hora</th>
                    <th class="col-user">Usuário</th>
                    <th>Ação Registrada</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($total === 0): ?>
                    <tr><td colspan="5" class="empty">Nenhuma movimentação registrada para esta prestação.</td></tr>
                <?php else: ?>
                    <?php foreach ($entries as $i => $entry): ?>
                        <tr>
                            <td class="col-seq"><?= $i + 1 ?></td>
                            <td class="col-code"><?= esc((string) $entry->id) ?></td>
                            <td class="col-date"><?= $entry->createdAt ? esc($entry->createdAt->format('d/m/Y H:i')) : '—' ?></td>
                            <td class="col-user"><?= esc($entry->userName) ?></td>
                            <td><?= esc($entry->action) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="signature">
            <div class="line">Responsável pela conferência</div>
        </div>

        <footer class="doc-footer">
            <span><?= esc($appName) ?> · Histórico de auditoria da prestação #<?= esc((string) $trail->accountabilityId) ?></span>
            <span>Documento gerado automaticamente pelo sistema</span>
        </footer>
    </div>
</body>
</html>
