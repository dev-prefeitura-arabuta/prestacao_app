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
                <?php
                    $lastUsers = [];
                    $lastCats  = [];
                    foreach ($summaries as $s) {
                        if ($s->lastEntry) {
                            $lastUsers[$s->lastEntry->userName] = true;
                            $lastCats[$s->lastEntry->category()] = true;
                        }
                    }
                    $lastUsers = array_keys($lastUsers);
                    sort($lastUsers, SORT_NATURAL | SORT_FLAG_CASE);
                ?>
                <div class="page-header">
                    <div>
                        <h1>Histórico de Auditoria</h1>
                        <p>Clique em uma prestação para ver todas as movimentações dela.</p>
                    </div>
                </div>

                <div class="card">
                    <?php if (! empty($summaries)): ?>
                        <div class="filters">
                            <div class="field grow">
                                <label for="fSearch">Buscar</label>
                                <input type="search" id="fSearch" class="search-input" data-filter="text" placeholder="Código, título, ação ou usuário...">
                            </div>
                            <div class="field">
                                <label for="fState">Situação</label>
                                <select id="fState" data-filter="attr" data-attr="state">
                                    <option value="">Todas</option>
                                    <option value="ativa">Ativas</option>
                                    <option value="excluida">Excluídas</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="fCat">Última ação</label>
                                <select id="fCat" data-filter="attr" data-attr="cat">
                                    <option value="">Todas</option>
                                    <?php foreach (\App\DTOs\AuditHistory\AuditEntryDTO::CATEGORIES as $key => $label): ?>
                                        <?php if (isset($lastCats[$key])): ?>
                                            <option value="<?= esc($key) ?>"><?= esc($label) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="fUser">Usuário</label>
                                <select id="fUser" data-filter="attr" data-attr="user">
                                    <option value="">Todos</option>
                                    <?php foreach ($lastUsers as $name): ?>
                                        <option value="<?= esc($name) ?>"><?= esc($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="fPeriod">Movimentação</label>
                                <select id="fPeriod" data-filter="days">
                                    <option value="">Qualquer data</option>
                                    <option value="0">Hoje</option>
                                    <option value="7">Últimos 7 dias</option>
                                    <option value="30">Últimos 30 dias</option>
                                    <option value="90">Últimos 90 dias</option>
                                </select>
                            </div>
                            <button type="button" id="clearFilters" class="btn-clear">Limpar</button>
                            <span id="resultCount" class="result-count"></span>
                        </div>
                    <?php endif; ?>
                    <div class="table-responsive">
                        <table id="auditTable">
                            <thead>
                                <tr>
                                    <th class="sortable" data-col="0" data-sort-type="number" title="Ordenar">Cód. <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="1" data-sort-type="text" title="Ordenar">Prestação de Contas <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="2" data-sort-type="number" title="Ordenar">Reg. <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="3" data-sort-type="text" title="Ordenar">Última Ação <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="4" data-sort-type="text" title="Ordenar">Usuário <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="5" data-sort-type="date" title="Ordenar">Data / Hora <span class="sort-indicator">↕</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($summaries)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-state">Nenhuma movimentação registrada até o momento.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($summaries as $summary): ?>
                                        <?php $detailUrl = site_url('history/' . $summary->accountabilityId); ?>
                                        <?php $last = $summary->lastEntry; ?>
                                        <?php $ts = $last?->createdAt ? $last->createdAt->getTimestamp() : 0; ?>
                                        <tr class="row-link" data-row
                                            data-href="<?= esc($detailUrl) ?>"
                                            data-state="<?= $summary->deleted ? 'excluida' : 'ativa' ?>"
                                            data-cat="<?= esc($last ? $last->category() : '') ?>"
                                            data-user="<?= esc($last ? $last->userName : '') ?>"
                                            data-ts="<?= $ts ?>">
                                            <td class="col-id"><?= esc((string) $summary->accountabilityId) ?></td>
                                            <td>
                                                <a href="<?= esc($detailUrl) ?>" class="acc-link"><?= esc($summary->title) ?></a>
                                                <?php if ($summary->deleted): ?>
                                                    <span class="badge badge-deleted">Excluída</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge"><?= esc((string) $summary->totalEntries) ?></span></td>
                                            <td class="cell-ellipsis" title="<?= esc($last ? $last->action : '') ?>">
                                                <?php if ($last): ?>
                                                    <span class="tag tag-<?= esc($last->category()) ?>"><?= esc($last->categoryLabel()) ?></span><?= esc($last->action) ?>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td class="nowrap"><?= esc($last ? $last->userName : '—') ?></td>
                                            <td class="nowrap" data-sort-value="<?= $ts ?>">
                                                <?= $last?->createdAt ? esc($last->createdAt->format('d/m/Y H:i')) : '—' ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="noResults" style="display: none;">
                                        <td colspan="6" class="empty-state">Nenhuma prestação encontrada com os filtros aplicados.</td>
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
    @include('audit_history._filter_script')
    <script>
        // Clique em qualquer parte da linha abre o histórico completo da prestação.
        document.querySelectorAll('#auditTable tbody tr.row-link').forEach(function(row) {
            row.addEventListener('click', function(ev) {
                if (ev.target.closest('a')) return;
                window.location.href = row.getAttribute('data-href');
            });
        });
    </script>
</body>
</html>
