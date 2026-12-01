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
                <p style="margin-bottom: 1rem;">
                    <a href="<?= esc(site_url('history')) ?>" class="back-link">← Voltar para todas as prestações</a>
                </p>

                <?php $total = count($trail->entries); ?>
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
                    <?php if (! $trail->deleted): ?>
                        <a href="<?= esc(site_url('accountability/' . $trail->accountabilityId)) ?>" class="btn-outline">Abrir prestação</a>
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
                                        Usuário <span class="sort-indicator">↕</span>
                                    </th>
                                    <th class="sortable" data-col="2" data-sort-type="text" title="Clique para ordenar de A-Z / Z-A">
                                        Ação Registrada <span class="sort-indicator">↕</span>
                                    </th>
                                    <th class="sortable" data-col="3" data-sort-type="date" title="Clique para ordenar por data/hora">
                                        Data / Hora <span class="sort-indicator">↕</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($total === 0): ?>
                                    <tr>
                                        <td colspan="4" class="empty-state">Nenhuma movimentação registrada para esta prestação.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($trail->entries as $entry): ?>
                                        <tr>
                                            <td><?= esc((string) $entry->id) ?></td>
                                            <td><strong><?= esc($entry->userName) ?></strong></td>
                                            <td><?= esc($entry->action) ?></td>
                                            <td data-sort-value="<?= $entry->createdAt ? $entry->createdAt->getTimestamp() : 0 ?>">
                                                <?= $entry->createdAt ? esc($entry->createdAt->format('d/m/Y H:i')) : '—' ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    @include('audit_history._table_script')
</body>
</html>
