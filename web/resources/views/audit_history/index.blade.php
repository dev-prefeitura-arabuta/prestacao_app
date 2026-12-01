<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.pwa')
    <title>Histórico de Auditoria - Sistema de Prestação</title>
    @include('audit_history._styles')
</head>
<body>
    <div class="app-layout">
        <?= view('partials.sidebar_admin', [
            'userName'  => $userName ?? null,
            'userEmail' => $userEmail ?? null,
            'userRole'  => $userRole ?? null,
        ]) ?>

        <div class="main-wrapper">
            <?= view('partials.navbar', [
                'pageTitle' => 'Histórico de Auditoria',
                'userName'  => $userName ?? null,
                'userEmail' => $userEmail ?? null,
                'userRole'  => $userRole ?? null,
            ]) ?>

            <main class="container">
                <div class="page-header">
                    <div>
                        <h1>Histórico de Auditoria</h1>
                        <p>Selecione uma prestação de contas para ver todo o histórico de movimentações dela.</p>
                    </div>
                    <?php if (! empty($summaries)): ?>
                        <div class="toolbar">
                            <input type="search" id="auditSearch" class="search-input" placeholder="Buscar prestação..." aria-label="Buscar prestação">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <div class="table-responsive">
                        <table id="auditTable">
                            <thead>
                                <tr>
                                    <th class="sortable" data-col="0" data-sort-type="number" title="Clique para ordenar crescente/decrescente">
                                        Código <span class="sort-indicator">↕</span>
                                    </th>
                                    <th class="sortable" data-col="1" data-sort-type="text" title="Clique para ordenar de A-Z / Z-A">
                                        Prestação de Contas <span class="sort-indicator">↕</span>
                                    </th>
                                    <th class="sortable" data-col="2" data-sort-type="number" title="Clique para ordenar crescente/decrescente">
                                        Registros <span class="sort-indicator">↕</span>
                                    </th>
                                    <th class="sortable" data-col="3" data-sort-type="text" title="Clique para ordenar de A-Z / Z-A">
                                        Última Ação <span class="sort-indicator">↕</span>
                                    </th>
                                    <th class="sortable" data-col="4" data-sort-type="date" title="Clique para ordenar por data/hora">
                                        Última Movimentação <span class="sort-indicator">↕</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($summaries)): ?>
                                    <tr>
                                        <td colspan="5" class="empty-state">Nenhuma movimentação registrada até o momento.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($summaries as $summary): ?>
                                        <?php $detailUrl = site_url('history/' . $summary->accountabilityId); ?>
                                        <?php $last = $summary->lastEntry; ?>
                                        <tr class="row-link" data-href="<?= esc($detailUrl) ?>">
                                            <td><?= esc((string) $summary->accountabilityId) ?></td>
                                            <td>
                                                <a href="<?= esc($detailUrl) ?>" class="acc-link"><?= esc($summary->title) ?></a>
                                                <?php if ($summary->deleted): ?>
                                                    <span class="badge badge-deleted">Excluída</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge"><?= esc((string) $summary->totalEntries) ?></span></td>
                                            <td>
                                                <?php if ($last): ?>
                                                    <?= esc($last->action) ?>
                                                    <div class="muted">por <?= esc($last->userName) ?></div>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td data-sort-value="<?= $last?->createdAt ? $last->createdAt->getTimestamp() : 0 ?>">
                                                <?= $last?->createdAt ? esc($last->createdAt->format('d/m/Y H:i')) : '—' ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="noResults" style="display: none;">
                                        <td colspan="5" class="empty-state">Nenhuma prestação encontrada para a busca.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    @include('audit_history._table_script')
    <script>
        (function() {
            const rows = Array.from(document.querySelectorAll('#auditTable tbody tr.row-link'));
            const noResults = document.getElementById('noResults');
            const search = document.getElementById('auditSearch');

            // Clique em qualquer parte da linha abre o histórico completo da prestação.
            rows.forEach(function(row) {
                row.addEventListener('click', function(ev) {
                    if (ev.target.closest('a')) return;
                    window.location.href = row.getAttribute('data-href');
                });
            });

            if (search) {
                search.addEventListener('input', function() {
                    const term = this.value.trim().toLocaleLowerCase('pt-BR');
                    let visible = 0;
                    rows.forEach(function(row) {
                        const show = term === '' || row.textContent.toLocaleLowerCase('pt-BR').includes(term);
                        row.style.display = show ? '' : 'none';
                        if (show) visible++;
                    });
                    if (noResults) noResults.style.display = visible === 0 ? '' : 'none';
                });
            }
        })();
    </script>
</body>
</html>
