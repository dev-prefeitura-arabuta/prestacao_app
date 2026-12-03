<?php
use MasterPanel\Helpers;
$pageTitle = 'Portais & Licenças — Master Panel';
$csrf = Helpers::csrfToken();
?>
<div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:20px;">
    <div>
        <h1 style="font-size:24px; font-weight:800;">Portais Municipais &amp; Licenças</h1>
        <p style="color:var(--muted); font-size:13px;">Servidor independente de licenças com suporte a <strong>SaaS Multi-tenant</strong> e <strong>On-Premise (servidor próprio do município)</strong>.</p>
    </div>
    <a href="/tenants/create" class="btn btn-primary">+ Novo Portal / Licença</a>
</div>

<div class="grid-4">
    <div class="kpi"><div class="kpi-label">Total de Portais</div><div class="kpi-value"><?= (int) $kpis['total'] ?></div></div>
    <div class="kpi"><div class="kpi-label">Licenças Ativas</div><div class="kpi-value" style="color:#34d399;"><?= (int) $kpis['active'] ?></div></div>
    <div class="kpi"><div class="kpi-label">Vencendo em 30 dias</div><div class="kpi-value" style="color:#fbbf24;"><?= (int) $kpis['expiring_30'] ?></div></div>
    <div class="kpi"><div class="kpi-label">Suspensas / Expiradas</div><div class="kpi-value" style="color:#f87171;"><?= (int) $kpis['blocked'] ?></div></div>
</div>

<div class="card">
    <form method="GET" action="/" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px;">
        <input type="text" name="q" value="<?= Helpers::e($search) ?>" placeholder="Buscar município, domínio, subdomínio ou licença..." style="flex:1; min-width:240px;">
        <select name="status" style="width:180px;">
            <option value="">Todos os status</option>
            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Ativa</option>
            <option value="trial" <?= $statusFilter === 'trial' ? 'selected' : '' ?>>Trial</option>
            <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspensa</option>
            <option value="expired" <?= $statusFilter === 'expired' ? 'selected' : '' ?>>Expirada</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filtrar</button>
    </form>

    <?php if (empty($tenants)): ?>
        <div style="text-align:center; padding:40px 16px; color:var(--muted);">
            <p style="margin-bottom:12px;">Nenhum portal municipal registrado ainda.</p>
            <a href="/tenants/create" class="btn btn-primary">Criar Primeiro Portal Municipal</a>
        </div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Município</th>
                        <th>Domínio / Subdomínio</th>
                        <th>Licença &amp; Hospedagem</th>
                        <th>Status &amp; Validade</th>
                        <th>Banco / Métricas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tenants as $t):
                        $st = $statsByTenant[(int) $t['id']] ?? ['users' => 0, 'accountabilities' => 0, 'rag_chunks' => 0, 'online' => false];
                        $badge = Helpers::isSuspended($t) ? 'badge-suspended' : (Helpers::isExpired($t) ? 'badge-expired' : ($t['status'] === 'trial' ? 'badge-trial' : 'badge-active'));
                        $days = Helpers::daysRemaining($t);
                        $isOnPrem = ($t['hosting_mode'] ?? 'saas') === 'on_premise';
                    ?>
                        <tr>
                            <td>
                                <div style="font-weight:700; color:#fff;"><?= Helpers::e($t['name']) ?></div>
                                <div style="font-size:12px; color:var(--muted);"><?= Helpers::e(($t['city'] ?: $t['slug']) . ($t['uf'] ? '/' . $t['uf'] : '')) ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#93c5fd;"><?= Helpers::e(Helpers::primaryHost($t)) ?></div>
                                <?php if (! $isOnPrem): ?>
                                    <div style="margin-top:4px;"><a href="<?= Helpers::e(Helpers::localPreviewUrl($t)) ?>" target="_blank" style="font-size:11px;">Abrir local (<?= Helpers::e(($t['subdomain'] ?: $t['slug']) . '.localhost:8000') ?>) ↗</a></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><code class="key"><?= Helpers::e($t['license_key']) ?></code></div>
                                <div style="font-size:12px; color:var(--muted); margin-top:4px;">
                                    <?= Helpers::e(Helpers::planLabel($t)) ?>
                                    <span class="badge badge-mode"><?= $isOnPrem ? 'On-Premise' : 'SaaS' ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $badge ?>"><?= Helpers::e(Helpers::statusLabel($t)) ?></span>
                                <div style="font-size:12px; color:var(--muted); margin-top:4px;">
                                    Até <?= Helpers::e(Helpers::formatDateBr($t['expires_at'])) ?>
                                    <?= $days !== null ? ' (' . ($days >= 0 ? "{$days}d" : abs($days) . 'd vencida') . ')' : '' ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($isOnPrem): ?>
                                    <div style="font-size:12px; color:#cbd5e1;">Servidor do cliente</div>
                                    <div style="font-size:11px; color:var(--muted);">Validação remota via API</div>
                                <?php else: ?>
                                    <div style="font-family:monospace; font-size:12px;"><?= Helpers::e($t['db_name']) ?></div>
                                    <div style="font-size:11px; color:<?= $st['online'] ? '#34d399' : '#f87171' ?>;">
                                        <?= $st['online'] ? "Online · {$st['users']}/{$t['max_users']} usr · {$st['rag_chunks']} RAG" : 'Pendente' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <a href="/tenants/<?= (int) $t['id'] ?>" class="btn btn-secondary btn-sm">Gerenciar</a>
                                    <form method="POST" action="/tenants/<?= (int) $t['id'] ?>/renew" style="display:inline;">
                                        <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
                                        <input type="hidden" name="months" value="12">
                                        <button type="submit" class="btn btn-success btn-sm">+1 Ano</button>
                                    </form>
                                    <form method="POST" action="/tenants/<?= (int) $t['id'] ?>/toggle-suspend" style="display:inline;">
                                        <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
                                        <button type="submit" class="btn <?= Helpers::isSuspended($t) ? 'btn-success' : 'btn-warning' ?> btn-sm">
                                            <?= Helpers::isSuspended($t) ? 'Reativar' : 'Suspender' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
