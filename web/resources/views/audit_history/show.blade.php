<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.pwa')
    <title>Histórico da Prestação - Sistema de Prestação</title>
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
                <p style="margin-bottom: 0.75rem;">
                    <a href="<?= esc(site_url('history')) ?>" class="back-link">← Voltar para todas as prestações</a>
                </p>

                <?php
                    $total = count($trail->entries);
                    $users = [];
                    $cats  = [];
                    foreach ($trail->entries as $e) {
                        $users[$e->userName] = true;
                        $cats[$e->category()] = true;
                    }
                    $users = array_keys($users);
                    sort($users, SORT_NATURAL | SORT_FLAG_CASE);
                ?>
                <div class="page-header">
                    <div>
                        <h1>
                            <?= esc($trail->title) ?>
                            <?php if ($trail->deleted): ?>
                                <span class="badge badge-deleted">Excluída</span>
                            <?php endif; ?>
                        </h1>
                        <p>
                            Prestação #<?= esc((string) $trail->accountabilityId) ?> ·
                            <?= $total ?> <?= $total === 1 ? 'registro' : 'registros' ?> de auditoria
                        </p>
                    </div>
                    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                        <a href="<?= esc(site_url('history/' . $trail->accountabilityId . '/print')) ?>" target="_blank" rel="noopener" class="btn-outline">🖨 Imprimir</a>
                        <?php if (! $trail->deleted): ?>
                            <a href="<?= esc(site_url('accountability/' . $trail->accountabilityId)) ?>" class="btn-outline">Abrir prestação</a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <?php if ($total > 0): ?>
                        <div class="filters">
                            <div class="field grow">
                                <label for="fSearch">Buscar</label>
                                <input type="search" id="fSearch" class="search-input" data-filter="text" placeholder="Ação, usuário, item...">
                            </div>
                            <div class="field">
                                <label for="fCat">Tipo de ação</label>
                                <select id="fCat" data-filter="attr" data-attr="cat">
                                    <option value="">Todos</option>
                                    <?php foreach (\App\DTOs\AuditHistory\AuditEntryDTO::CATEGORIES as $key => $label): ?>
                                        <?php if (isset($cats[$key])): ?>
                                            <option value="<?= esc($key) ?>"><?= esc($label) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="fUser">Usuário</label>
                                <select id="fUser" data-filter="attr" data-attr="user">
                                    <option value="">Todos</option>
                                    <?php foreach ($users as $name): ?>
                                        <option value="<?= esc($name) ?>"><?= esc($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="fFrom">De</label>
                                <input type="date" id="fFrom" data-filter="from">
                            </div>
                            <div class="field">
                                <label for="fTo">Até</label>
                                <input type="date" id="fTo" data-filter="to">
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
                                    <th class="sortable" data-col="1" data-sort-type="text" title="Ordenar">Ação Registrada <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="2" data-sort-type="text" title="Ordenar">Usuário <span class="sort-indicator">↕</span></th>
                                    <th class="sortable" data-col="3" data-sort-type="date" title="Ordenar">Data / Hora <span class="sort-indicator">↕</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($total === 0): ?>
                                    <tr>
                                        <td colspan="4" class="empty-state">Nenhuma movimentação registrada para esta prestação.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($trail->entries as $entry): ?>
                                        <?php $ts = $entry->createdAt ? $entry->createdAt->getTimestamp() : 0; ?>
                                        <tr class="row-toggle" data-row
                                            data-cat="<?= esc($entry->category()) ?>"
                                            data-user="<?= esc($entry->userName) ?>"
                                            data-ts="<?= $ts ?>">
                                            <td class="col-id"><?= esc((string) $entry->id) ?></td>
                                            <td class="cell-ellipsis" title="<?= esc($entry->action) ?>">
                                                <span class="tag tag-<?= esc($entry->category()) ?>"><?= esc($entry->categoryLabel()) ?></span><?= esc($entry->action) ?></td>
                                            <td class="nowrap"><?= esc($entry->userName) ?></td>
                                            <td class="nowrap" data-sort-value="<?= $ts ?>">
                                                <?= $entry->createdAt ? esc($entry->createdAt->format('d/m/Y H:i')) : '—' ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="noResults" style="display: none;">
                                        <td colspan="4" class="empty-state">Nenhum registro encontrado com os filtros aplicados.</td>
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
        // Ações longas aparecem em uma linha; clicar na linha mostra o texto completo.
        document.querySelectorAll('#auditTable tbody tr.row-toggle').forEach(function(row) {
            row.addEventListener('click', function() {
                if (window.getSelection && String(window.getSelection()) !== '') return;
                row.classList.toggle('expanded');
            });
        });
    </script>
</body>
</html>
