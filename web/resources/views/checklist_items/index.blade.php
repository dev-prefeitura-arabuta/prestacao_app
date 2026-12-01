<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.pwa')
    <title>Itens do Checklist - Sistema de Prestação</title>
    @include('audit_history._styles')
    <style>
        .sphere-tabs { display: flex; gap: 0.5rem; margin-bottom: 1.25rem; }
        .sphere-tab {
            padding: 0.55rem 1.1rem; border-radius: 8px; border: 1px solid #cbd5e1;
            color: #475569; font-weight: 700; font-size: 0.88rem; text-decoration: none; background: #fff;
        }
        .sphere-tab.active { background: #dd4814; border-color: #dd4814; color: #fff; }
        .form-card { padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; }
        .form-card h2 { font-size: 1rem; color: #0f172a; margin-bottom: 0.9rem; }
        .form-row { display: grid; grid-template-columns: 1fr 220px auto; gap: 0.75rem; align-items: end; }
        .form-row label { display: block; font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 0.3rem; }
        .form-row input[type=text] {
            width: 100%; padding: 0.6rem 0.8rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.9rem;
        }
        .form-row input[type=text]:focus { outline: none; border-color: #dd4814; }
        .btn-primary {
            padding: 0.62rem 1.1rem; border: none; border-radius: 8px; background: #dd4814; color: #fff;
            font-weight: 700; font-size: 0.88rem; cursor: pointer; white-space: nowrap;
        }
        .btn-small {
            padding: 0.35rem 0.7rem; border-radius: 6px; font-size: 0.78rem; font-weight: 700; cursor: pointer;
            border: 1px solid #cbd5e1; background: #fff; color: #475569;
        }
        .btn-small.danger { border-color: #fecaca; color: #b91c1c; }
        .btn-small[disabled] { opacity: 0.45; cursor: not-allowed; }
        .errors { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 8px; padding: 0.75rem 1rem; margin-bottom: 1rem; font-size: 0.88rem; }
        .edit-row td { background: #f8fafc; }
        .edit-row .form-row { grid-template-columns: 1fr 200px auto auto; }
        .actions { display: flex; gap: 0.4rem; justify-content: flex-end; }
        .num { font-weight: 800; color: #0f172a; white-space: nowrap; }
        @media (max-width: 768px) {
            .form-row, .edit-row .form-row { grid-template-columns: 1fr; }
        }
    </style>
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
                'pageTitle' => 'Itens do Checklist',
                'userName'  => $userName ?? null,
                'userEmail' => $userEmail ?? null,
                'userRole'  => $userRole ?? null,
            ]) ?>

            <main class="container">
                <div class="page-header">
                    <div>
                        <h1>Itens do Checklist</h1>
                        <p>Documentos exigidos em cada prestação. Cada esfera tem sua própria lista e suas próprias permissões de usuário.</p>
                    </div>
                </div>

                <nav class="sphere-tabs" aria-label="Esfera">
                    <?php foreach (\App\Enums\Sphere::cases() as $tab): ?>
                        <a href="<?= esc(site_url('checklist-items?sphere=' . $tab->value)) ?>" class="sphere-tab <?= $tab === $sphere ? 'active' : '' ?>">
                            <?= esc($tab->label()) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php if ($errors->any()): ?>
                    <div class="errors">
                        <?php foreach ($errors->all() as $msg): ?>
                            <div><?= esc($msg) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="card form-card">
                    <h2>Adicionar item ao checklist <?= esc($sphere->label()) ?></h2>
                    <form method="post" action="<?= esc(site_url('checklist-items')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="sphere" value="<?= esc($sphere->value) ?>">
                        <div class="form-row">
                            <div>
                                <label for="newTitle">Nome completo (aparece no checklist e no PDF)</label>
                                <input type="text" id="newTitle" name="title" maxlength="500" required value="<?= esc(old('title')) ?>">
                            </div>
                            <div>
                                <label for="newShort">Nome curto (tabelas e app)</label>
                                <input type="text" id="newShort" name="short_title" maxlength="40" required value="<?= esc(old('short_title')) ?>">
                            </div>
                            <button type="submit" class="btn-primary">Adicionar</button>
                        </div>
                    </form>
                </div>

                <div class="card">
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Nome completo</th>
                                    <th>Nome curto</th>
                                    <th style="text-align:right;">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($items)): ?>
                                    <tr>
                                        <td colspan="4" class="empty-state">
                                            Nenhum item cadastrado no checklist <?= esc($sphere->label()) ?>. Adicione os documentos exigidos acima.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                <?php foreach ($items as $row): ?>
                                    <?php $item = $row['model']; ?>
                                    <tr>
                                        <td class="num">Item <?= esc(str_pad((string) $item->item_number, 2, '0', STR_PAD_LEFT)) ?></td>
                                        <td><?= esc($item->title) ?></td>
                                        <td><span class="badge"><?= esc($item->short_title) ?></span></td>
                                        <td>
                                            <div class="actions">
                                                <button type="button" class="btn-small" data-edit-toggle="<?= (int) $item->id ?>">Editar</button>
                                                <form method="post" action="<?= esc(site_url('checklist-items/' . $item->id . '/delete')) ?>"
                                                      onsubmit="return confirm('Remover o Item <?= (int) $item->item_number ?> do checklist <?= esc($sphere->label()) ?>?');">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn-small danger" <?= $row['in_use'] ? 'disabled title="Já usado em prestações: pode ser renomeado, mas não removido."' : '' ?>>Remover</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="edit-row" id="edit-<?= (int) $item->id ?>" hidden>
                                        <td colspan="4">
                                            <form method="post" action="<?= esc(site_url('checklist-items/' . $item->id . '/update')) ?>">
                                                <?= csrf_field() ?>
                                                <div class="form-row">
                                                    <div>
                                                        <label>Nome completo</label>
                                                        <input type="text" name="title" maxlength="500" required value="<?= esc($item->title) ?>">
                                                    </div>
                                                    <div>
                                                        <label>Nome curto</label>
                                                        <input type="text" name="short_title" maxlength="40" required value="<?= esc($item->short_title) ?>">
                                                    </div>
                                                    <button type="submit" class="btn-primary">Salvar</button>
                                                    <button type="button" class="btn-small" data-edit-toggle="<?= (int) $item->id ?>">Cancelar</button>
                                                </div>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        document.querySelectorAll('[data-edit-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const row = document.getElementById('edit-' + btn.getAttribute('data-edit-toggle'));
                if (row) row.hidden = !row.hidden;
            });
        });
    </script>
</body>
</html>
