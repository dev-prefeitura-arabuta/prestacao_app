<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.pwa')
    <title>Pendências por Pessoa - Sistema de Prestação</title>
    <?= view('review._styles')->render() ?>
    <style>
        .page-header { margin-bottom: 1rem; }

        /* Barra de filtros */
        .filters {
            display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: flex-end;
            padding: 0.75rem 0.9rem; border-bottom: 1px solid #e2e8f0;
        }
        .filters .field { display: flex; flex-direction: column; gap: 0.2rem; }
        .filters .grow { flex: 1 1 240px; }
        .filters label {
            font-size: 0.7rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;
        }
        .filters input, .filters select {
            height: 34px; padding: 0.42rem 0.6rem; border: 1px solid #cbd5e1; border-radius: 7px;
            font-size: 0.84rem; background: #fff; color: #1e293b; width: 100%;
        }
        .filters input:focus, .filters select:focus { outline: none; border-color: #dd4814; }
        .btn-light {
            height: 34px; padding: 0 0.8rem; border: 1px solid #cbd5e1; background: #f8fafc; border-radius: 7px;
            font-size: 0.82rem; font-weight: 600; color: #475569; cursor: pointer; white-space: nowrap;
        }
        .btn-light:hover { border-color: #dd4814; color: #dd4814; }
        .result-count { margin-left: auto; font-size: 0.8rem; color: #64748b; align-self: center; white-space: nowrap; }

        /* Tabela compacta */
        #ppTable thead th { padding: 0.6rem 0.9rem; white-space: nowrap; user-select: none; }
        #ppTable thead th.sortable { cursor: pointer; }
        #ppTable thead th.sortable:hover { background: #f1f5f9; color: #0f172a; }
        #ppTable .sort-indicator { margin-left: 0.3rem; font-size: 0.72rem; color: #94a3b8; }
        #ppTable th.sort-asc .sort-indicator, #ppTable th.sort-desc .sort-indicator { color: #dd4814; font-weight: 800; }
        #ppTable tbody td { padding: 0.5rem 0.9rem; font-size: 0.86rem; vertical-align: middle; }
        #ppTable .num { text-align: center; width: 1%; white-space: nowrap; }
        tr.pp-row { cursor: pointer; }
        tr.pp-row.is-overdue td:first-child { box-shadow: inset 3px 0 0 #f59e0b; }
        .pp-caret { display: inline-block; width: 1rem; color: #94a3b8; transition: transform 0.15s ease; }
        tr.pp-row.open .pp-caret { transform: rotate(90deg); color: #dd4814; }
        .pp-name { font-weight: 700; color: #0f172a; }
        .count { display: inline-block; min-width: 1.7rem; padding: 0.1rem 0.45rem; border-radius: 999px; font-size: 0.76rem; font-weight: 700; background: #f1f5f9; color: #475569; }
        .count.warn { background: #ffedd5; color: #c2410c; }
        .count.danger { background: #fee2e2; color: #b91c1c; }
        .count.info { background: #eff6ff; color: #1d4ed8; }
        .count.zero { background: transparent; color: #cbd5e1; }
        .btn-sm { padding: 0.3rem 0.65rem; font-size: 0.76rem; }
        .wa-icon { width: 14px; height: 14px; flex-shrink: 0; }

        /* Detalhe expandido */
        tr.pp-detail > td { padding: 0 !important; background: #f8fafc; }
        tr.pp-detail:hover { background: transparent; }
        .pp-sub { width: 100%; }
        .pp-sub th {
            background: #f8fafc !important; font-size: 0.68rem !important; padding: 0.45rem 0.9rem 0.45rem 2.6rem !important;
            border-bottom: 1px solid #e2e8f0;
        }
        .pp-sub th + th { padding-left: 0.9rem !important; }
        .pp-sub td { background: #fbfdff; padding: 0.4rem 0.9rem !important; font-size: 0.82rem !important; border-bottom: 1px solid #eef2f7; }
        .pp-sub td:first-child { padding-left: 2.6rem !important; }
        .pp-sub tr:last-child td { border-bottom: 2px solid #e2e8f0; }
        .pp-acc { color: #dd4814; font-weight: 600; text-decoration: none; }
        .pp-acc:hover { text-decoration: underline; }
        .pp-itemnum { font-weight: 800; color: #0f172a; white-space: nowrap; }
        .pp-hint { display: block; font-size: 0.72rem; color: #2563eb; }
        .deadline-overdue { color: #c2410c; font-weight: 700; }

        @media (max-width: 768px) {
            .container { padding: 1.25rem 1rem; }
            .filters .field, .filters .grow { flex: 1 1 100%; }
            .result-count { margin-left: 0; }
            .hide-sm { display: none; }
        }
    </style>
</head>
<body>
    <?php
    $statusLabels = ['pendente' => 'Pendente', 'rejeitado' => 'Rejeitado', 'prazo_vencido' => 'Prazo vencido'];
    $readOnly     = \App\Support\Role::sessionIsReadOnly(); // Visualizador não faz cobranças
    $colspan      = $readOnly ? 7 : 8;

    // Prestações presentes nas pendências, para o filtro.
    $accOptions = [];
    foreach ($rows as $row) {
        foreach ($row['items'] as $it) {
            $accOptions[(int) $it['accountability_id']] = (string) $it['accountability_title'];
        }
    }
    asort($accOptions, SORT_NATURAL | SORT_FLAG_CASE);
    ?>
    <div class="app-layout">
        <?= view('partials.sidebar_admin', [
            'userName'  => $userName ?? null,
            'userEmail' => $userEmail ?? null,
            'userRole'  => $userRole ?? null,
        ]) ?>

        <div class="main-wrapper">
            <?= view('partials.navbar', [
                'pageTitle' => 'Pendências por Pessoa',
                'userName'  => $userName ?? null,
                'userEmail' => $userEmail ?? null,
                'userRole'  => $userRole ?? null,
            ]) ?>

            <main class="container">
                <div class="page-header">
                    <h1>Pendências por Pessoa (<?= count($rows) ?>)</h1>
                    <p>Clique em uma pessoa para ver os itens que ela ainda precisa enviar. Quem tem itens com prazo vencido aparece primeiro.</p>
                </div>

                <div class="card">
                    <?php if (empty($rows)): ?>
                        <div class="empty-state">Ninguém com pendências nas prestações em andamento.</div>
                    <?php else: ?>
                        <div class="filters">
                            <div class="field grow">
                                <label for="fSearch">Buscar</label>
                                <input type="search" id="fSearch" placeholder="Pessoa, prestação ou item...">
                            </div>
                            <div class="field">
                                <label for="fSituation">Situação</label>
                                <select id="fSituation">
                                    <option value="">Todas</option>
                                    <option value="overdue">Com itens atrasados</option>
                                    <option value="rejected">Com itens rejeitados</option>
                                    <option value="tosend">Anexou e falta enviar</option>
                                    <?php if (! $readOnly): ?>
                                        <option value="nowa">Sem WhatsApp</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="fAcc">Prestação</label>
                                <select id="fAcc">
                                    <option value="">Todas</option>
                                    <?php foreach ($accOptions as $accId => $accTitle): ?>
                                        <option value="<?= $accId ?>"><?= esc($accTitle) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="button" id="clearFilters" class="btn-light">Limpar</button>
                            <span id="resultCount" class="result-count"></span>
                        </div>

                        <div class="table-responsive">
                            <table id="ppTable">
                                <thead>
                                    <tr>
                                        <th class="sortable" data-sort="name" data-type="text">Pessoa <span class="sort-indicator">↕</span></th>
                                        <th class="sortable num" data-sort="total" data-type="number">Pendências <span class="sort-indicator">↕</span></th>
                                        <th class="sortable num hide-sm" data-sort="accs" data-type="number">Prestações <span class="sort-indicator">↕</span></th>
                                        <th class="sortable num" data-sort="overdue" data-type="number">Atrasadas <span class="sort-indicator">↕</span></th>
                                        <th class="sortable num hide-sm" data-sort="rejected" data-type="number">Rejeitadas <span class="sort-indicator">↕</span></th>
                                        <th class="sortable num hide-sm" data-sort="tosend" data-type="number">Falta enviar <span class="sort-indicator">↕</span></th>
                                        <th class="hide-sm">Prazo mais próximo</th>
                                        <?php if (! $readOnly): ?>
                                            <th>Cobrança</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <?php foreach ($rows as $i => $row): ?>
                                    <?php
                                    // Agrupa as pendências da pessoa por prestação (mantendo a ordem)
                                    $groups = [];
                                    foreach ($row['items'] as $it) {
                                        $gid = (int) $it['accountability_id'];
                                        $groups[$gid] ??= [
                                            'title'    => $it['accountability_title'],
                                            'deadline' => $it['deadline'],
                                            'overdue'  => $it['overdue'],
                                            'items'    => [],
                                        ];
                                        $groups[$gid]['items'][] = $it;
                                    }
                                    $total    = count($row['items']);
                                    $overdue  = (int) $row['overdue_count'];
                                    $rejected = count(array_filter($row['items'], fn ($it) => $it['status'] === 'rejeitado'));
                                    $toSend   = count(array_filter($row['items'], fn ($it) => $it['has_files']));

                                    // Prazo mais próximo entre as prestações da pessoa (prazo vem como d/m/Y).
                                    $nearest = null;
                                    $nearestOverdue = false;
                                    foreach ($groups as $g) {
                                        $d = $g['deadline'] ? \DateTime::createFromFormat('d/m/Y', (string) $g['deadline']) : false;
                                        if ($d && ($nearest === null || $d < $nearest)) {
                                            $nearest        = $d;
                                            $nearestOverdue = (bool) $g['overdue'];
                                        }
                                    }
                                    $countClass = static fn (int $n, string $cls) => $n > 0 ? $cls : 'zero';
                                    ?>
                                    <tbody class="pp-group"
                                        data-name="<?= esc($row['user']['name']) ?>"
                                        data-total="<?= $total ?>"
                                        data-accs="<?= count($groups) ?>"
                                        data-overdue="<?= $overdue ?>"
                                        data-rejected="<?= $rejected ?>"
                                        data-tosend="<?= $toSend ?>"
                                        data-wa="<?= empty($row['wa_url']) ? '0' : '1' ?>"
                                        data-acc-ids="|<?= implode('|', array_keys($groups)) ?>|">
                                        <tr class="pp-row <?= $overdue > 0 ? 'is-overdue' : '' ?> <?= count($rows) === 1 ? 'open' : '' ?>">
                                            <td><span class="pp-caret" aria-hidden="true">▸</span><span class="pp-name"><?= esc($row['user']['name']) ?></span></td>
                                            <td class="num"><span class="count"><?= $total ?></span></td>
                                            <td class="num hide-sm"><span class="count"><?= count($groups) ?></span></td>
                                            <td class="num"><span class="count <?= $countClass($overdue, 'warn') ?>"><?= $overdue ?></span></td>
                                            <td class="num hide-sm"><span class="count <?= $countClass($rejected, 'danger') ?>"><?= $rejected ?></span></td>
                                            <td class="num hide-sm"><span class="count <?= $countClass($toSend, 'info') ?>"><?= $toSend ?></span></td>
                                            <td class="hide-sm <?= $nearestOverdue ? 'deadline-overdue' : '' ?>" style="white-space:nowrap;">
                                                <?= $nearest ? esc($nearest->format('d/m/Y')) . ($nearestOverdue ? ' (vencido)' : '') : '—' ?>
                                            </td>
                                            <?php if (! $readOnly): ?>
                                                <td>
                                                    <?php if (! empty($row['wa_url'])): ?>
                                                        <a class="btn btn-wa btn-sm" href="<?= esc($row['wa_url']) ?>" target="_blank" rel="noopener" title="Cobrar no WhatsApp" data-notify-url="<?= esc(site_url('pendencias/' . (int) $row['user']['id'] . '/cobrar')) ?>"><svg class="wa-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>Cobrar</a>
                                                    <?php else: ?>
                                                        <span class="btn btn-disabled btn-sm" title="Cadastre o WhatsApp do usuário em Usuários e Permissões">Sem WhatsApp</span>
                                                    <?php endif; ?>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                        <tr class="pp-detail" <?= count($rows) === 1 ? '' : 'hidden' ?>>
                                            <td colspan="<?= $colspan ?>">
                                                <table class="pp-sub">
                                                    <thead>
                                                        <tr>
                                                            <th>Prestação</th>
                                                            <th>Item</th>
                                                            <th>Descrição</th>
                                                            <th>Situação</th>
                                                            <th>Prazo</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($groups as $gid => $g): ?>
                                                            <?php foreach ($g['items'] as $it): ?>
                                                                <tr data-acc-id="<?= $gid ?>">
                                                                    <td><a class="pp-acc" href="<?= site_url('accountability/' . $gid) ?>"><?= esc($g['title']) ?></a></td>
                                                                    <td class="pp-itemnum">Item <?= esc(str_pad((string) $it['item_number'], 2, '0', STR_PAD_LEFT)) ?></td>
                                                                    <td>
                                                                        <?= esc($it['item_title']) ?>
                                                                        <?php if ($it['has_files']): ?>
                                                                            <span class="pp-hint">Já anexou, falta clicar em Enviar</span>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                    <td><span class="pill pill-<?= esc($it['status']) ?>"><?= esc($statusLabels[$it['status']] ?? $it['status']) ?></span></td>
                                                                    <td class="<?= $g['overdue'] ? 'deadline-overdue' : '' ?>" style="white-space:nowrap;">
                                                                        <?= esc((string) ($g['deadline'] ?? 'não definido')) ?><?= $g['overdue'] ? ' (vencido)' : '' ?>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </td>
                                        </tr>
                                    </tbody>
                                <?php endforeach; ?>
                                <tbody id="noResults" hidden>
                                    <tr><td colspan="<?= $colspan ?>" class="empty-state">Nenhuma pessoa encontrada com os filtros aplicados.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const table = document.getElementById('ppTable');
            if (!table) return;
            const groups = Array.from(table.querySelectorAll('tbody.pp-group'));
            const noResults = document.getElementById('noResults');
            const search = document.getElementById('fSearch');
            const situation = document.getElementById('fSituation');
            const acc = document.getElementById('fAcc');
            const counter = document.getElementById('resultCount');
            const clearBtn = document.getElementById('clearFilters');

            const norm = s => (s || '').toLocaleLowerCase('pt-BR').normalize('NFD').replace(/[̀-ͯ]/g, '');
            groups.forEach(g => { g._search = norm(g.textContent); });

            function setOpen(g, open) {
                g.querySelector('tr.pp-row').classList.toggle('open', open);
                g.querySelector('tr.pp-detail').hidden = !open;
            }

            // "Cobrar": além de abrir o WhatsApp, avisa a pessoa no sininho do sistema.
            document.querySelectorAll('a[data-notify-url]').forEach(a => {
                a.addEventListener('click', () => {
                    fetch(a.dataset.notifyUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '<?= csrf_token() ?>', 'Accept': 'application/json' },
                        keepalive: true
                    }).catch(() => {});
                });
            });

            // Clique na linha da pessoa abre/fecha o detalhe (exceto no botão do WhatsApp).
            groups.forEach(g => {
                g.querySelector('tr.pp-row').addEventListener('click', ev => {
                    if (ev.target.closest('a')) return;
                    setOpen(g, g.querySelector('tr.pp-detail').hidden);
                });
            });
            document.querySelectorAll('[data-pp-toggle]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const open = btn.getAttribute('data-pp-toggle') === 'open';
                    groups.forEach(g => { if (!g.hidden) setOpen(g, open); });
                });
            });

            function apply() {
                const term = norm(search.value.trim());
                const sit = situation.value;
                const accId = acc.value;
                let visible = 0;
                groups.forEach(g => {
                    const d = g.dataset;
                    let show = term === '' || g._search.includes(term);
                    if (show && sit === 'overdue') show = Number(d.overdue) > 0;
                    if (show && sit === 'rejected') show = Number(d.rejected) > 0;
                    if (show && sit === 'tosend') show = Number(d.tosend) > 0;
                    if (show && sit === 'nowa') show = d.wa === '0';
                    if (show && accId !== '') show = d.accIds.includes('|' + accId + '|');
                    g.hidden = !show;
                    // Com filtro de prestação, o detalhe mostra só os itens dela.
                    g.querySelectorAll('tr[data-acc-id]').forEach(tr => {
                        tr.hidden = accId !== '' && tr.dataset.accId !== accId;
                    });
                    if (show) visible++;
                });
                noResults.hidden = visible !== 0;
                counter.textContent = visible === groups.length
                    ? groups.length + (groups.length === 1 ? ' pessoa' : ' pessoas')
                    : visible + ' de ' + groups.length + ' pessoas';
                clearBtn.style.visibility = (search.value || sit || accId) ? 'visible' : 'hidden';
            }

            search.addEventListener('input', apply);
            situation.addEventListener('change', apply);
            acc.addEventListener('change', apply);
            clearBtn.addEventListener('click', () => {
                search.value = ''; situation.value = ''; acc.value = '';
                apply();
            });

            // Ordenação: move o bloco inteiro da pessoa (linha + detalhe).
            const headers = Array.from(table.querySelectorAll('thead th.sortable'));
            let sortKey = null, sortDir = 'asc';
            headers.forEach(th => {
                th.addEventListener('click', () => {
                    const key = th.dataset.sort;
                    const numeric = th.dataset.type === 'number';
                    sortDir = (sortKey === key && sortDir === 'asc') ? 'desc' : (sortKey === key ? 'asc' : (numeric ? 'desc' : 'asc'));
                    sortKey = key;
                    headers.forEach(h => {
                        h.classList.remove('sort-asc', 'sort-desc');
                        h.querySelector('.sort-indicator').textContent = '↕';
                    });
                    th.classList.add('sort-' + sortDir);
                    th.querySelector('.sort-indicator').textContent = sortDir === 'asc' ? '↑' : '↓';

                    groups.sort((a, b) => {
                        const va = a.dataset[key], vb = b.dataset[key];
                        const cmp = numeric ? Number(va) - Number(vb) : va.localeCompare(vb, 'pt-BR', { sensitivity: 'base' });
                        return sortDir === 'asc' ? cmp : -cmp;
                    });
                    groups.forEach(g => table.insertBefore(g, noResults));
                });
            });

            apply();
        })();
    </script>
</body>
</html>
