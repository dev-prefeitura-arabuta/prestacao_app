<?php
use MasterPanel\Helpers;
$pageTitle = $tenant['name'] . ' — Master Panel';
$csrf = Helpers::csrfToken();
$badge = Helpers::isSuspended($tenant) ? 'badge-suspended' : (Helpers::isExpired($tenant) ? 'badge-expired' : ($tenant['status'] === 'trial' ? 'badge-trial' : 'badge-active'));
$isOnPrem = ($tenant['hosting_mode'] ?? 'saas') === 'on_premise';
?>
<div style="display:flex; justify-content:space-between; align-items:flex-start; gap:14px; flex-wrap:wrap; margin-bottom:20px;">
    <div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <h1 style="font-size:24px; font-weight:800;"><?= Helpers::e($tenant['name']) ?></h1>
            <span class="badge <?= $badge ?>"><?= Helpers::e(Helpers::statusLabel($tenant)) ?></span>
            <span class="badge badge-mode"><?= $isOnPrem ? 'On-Premise' : 'SaaS' ?></span>
        </div>
        <p style="color:var(--muted); font-size:13px; margin-top:4px;">
            Licença <code class="key"><?= Helpers::e($tenant['license_key']) ?></code>
            <?php if (! $isOnPrem): ?> · Banco: <code class="key"><?= Helpers::e($tenant['db_name']) ?></code><?php endif; ?>
        </p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php if (! $isOnPrem): ?>
            <a href="<?= Helpers::e(Helpers::localPreviewUrl($tenant)) ?>" target="_blank" class="btn btn-primary">Abrir Portal Local ↗</a>
            <form method="POST" action="/tenants/<?= (int) $tenant['id'] ?>/migrate" style="display:inline;">
                <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
                <button type="submit" class="btn btn-secondary">Rodar Migrations</button>
            </form>
        <?php endif; ?>
        <form method="POST" action="/tenants/<?= (int) $tenant['id'] ?>/renew" style="display:inline;">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
            <input type="hidden" name="months" value="12">
            <button type="submit" class="btn btn-success">Renovar +12 Meses</button>
        </form>
        <form method="POST" action="/tenants/<?= (int) $tenant['id'] ?>/toggle-suspend" style="display:inline;">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
            <button type="submit" class="btn <?= Helpers::isSuspended($tenant) ? 'btn-success' : 'btn-warning' ?>">
                <?= Helpers::isSuspended($tenant) ? 'Reativar Licença' : 'Suspender Licença' ?>
            </button>
        </form>
        <a href="/" class="btn btn-secondary">← Voltar</a>
    </div>
</div>

<?php if (! $isOnPrem): ?>
<div class="grid-4">
    <div class="kpi"><div class="kpi-label">Usuários no Portal</div><div class="kpi-value"><?= (int) $stats['users'] ?> / <?= (int) $tenant['max_users'] ?></div></div>
    <div class="kpi"><div class="kpi-label">Prestações</div><div class="kpi-value"><?= (int) $stats['accountabilities'] ?></div></div>
    <div class="kpi"><div class="kpi-label">Vetores RAG</div><div class="kpi-value"><?= (int) $stats['rag_chunks'] ?></div></div>
    <div class="kpi"><div class="kpi-label">Banco Dedicado</div><div class="kpi-value" style="font-size:18px; color:<?= $stats['online'] ? '#34d399' : '#f87171' ?>;"><?= $stats['online'] ? 'ONLINE' : 'OFFLINE' ?></div></div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-title">Integração Remota (.env para servidor do município / On-Premise)</div>
    <p style="color:var(--muted); font-size:12px; margin-bottom:10px;">
        Qualquer instância do portal configurada com estas variáveis validará a licença remotamente nesta Central:
    </p>
    <pre class="code-box"><?= Helpers::e($onPremiseEnv) ?></pre>
</div>

<div class="card">
    <div class="card-title">Editar Licença &amp; Domínio</div>
    <form method="POST" action="/tenants/<?= (int) $tenant['id'] ?>/update">
        <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
        <div class="grid-3">
            <div class="field"><label>Nome</label><input type="text" name="name" value="<?= Helpers::e($tenant['name']) ?>" required></div>
            <div class="field"><label>CNPJ</label><input type="text" name="cnpj" value="<?= Helpers::e($tenant['cnpj']) ?>"></div>
            <div class="field">
                <label>Modo de Hospedagem</label>
                <select name="hosting_mode">
                    <option value="saas" <?= ! $isOnPrem ? 'selected' : '' ?>>SaaS</option>
                    <option value="on_premise" <?= $isOnPrem ? 'selected' : '' ?>>On-Premise</option>
                </select>
            </div>
        </div>
        <div class="grid-3">
            <div class="field">
                <label>Tipo de Domínio</label>
                <select name="domain_type">
                    <option value="subdomain" <?= $tenant['domain_type'] === 'subdomain' ? 'selected' : '' ?>>Subdomínio</option>
                    <option value="custom_domain" <?= $tenant['domain_type'] === 'custom_domain' ? 'selected' : '' ?>>Domínio Próprio</option>
                    <option value="both" <?= $tenant['domain_type'] === 'both' ? 'selected' : '' ?>>Ambos</option>
                </select>
            </div>
            <div class="field"><label>Subdomínio</label><input type="text" name="subdomain" value="<?= Helpers::e($tenant['subdomain']) ?>"></div>
            <div class="field"><label>Domínio Próprio</label><input type="text" name="custom_domain" value="<?= Helpers::e($tenant['custom_domain']) ?>"></div>
        </div>
        <div class="grid-4" style="margin-bottom:0;">
            <div class="field"><label>Domínio Base</label><input type="text" name="base_domain" value="<?= Helpers::e($tenant['base_domain']) ?>"></div>
            <div class="field">
                <label>Status</label>
                <select name="status">
                    <option value="active" <?= $tenant['status'] === 'active' ? 'selected' : '' ?>>Ativa</option>
                    <option value="trial" <?= $tenant['status'] === 'trial' ? 'selected' : '' ?>>Trial</option>
                    <option value="suspended" <?= $tenant['status'] === 'suspended' ? 'selected' : '' ?>>Suspensa</option>
                    <option value="expired" <?= $tenant['status'] === 'expired' ? 'selected' : '' ?>>Expirada</option>
                </select>
            </div>
            <div class="field"><label>Validade</label><input type="date" name="expires_at" value="<?= Helpers::e($tenant['expires_at']) ?>" required></div>
            <div class="field"><label>Limite de Usuários</label><input type="number" name="max_users" value="<?= (int) $tenant['max_users'] ?>" min="1" required></div>
        </div>
        <div class="grid-2">
            <div class="field"><label>Motivo da Suspensão</label><input type="text" name="suspension_reason" value="<?= Helpers::e($tenant['suspension_reason']) ?>"></div>
            <div class="field"><label>Observações</label><input type="text" name="notes" value="<?= Helpers::e($tenant['notes']) ?>"></div>
        </div>
        <div style="display:flex; justify-content:flex-end;"><button type="submit" class="btn btn-primary">Salvar Alterações</button></div>
    </form>
</div>

<div class="card">
    <div class="card-title">Configuração Nginx para Produção</div>
    <pre class="code-box"><?= Helpers::e($nginxConfig) ?></pre>
</div>

<div class="card">
    <div class="card-title">Auditoria da Licença</div>
    <table>
        <thead><tr><th>Data</th><th>Ação</th><th>Descrição</th></tr></thead>
        <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td style="white-space:nowrap; color:var(--muted);"><?= Helpers::e(Helpers::formatDateTimeBr($log['created_at'])) ?></td>
                    <td><code class="key"><?= Helpers::e($log['action']) ?></code></td>
                    <td><?= Helpers::e($log['description']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="border-color:rgba(239,68,68,.35);">
    <div class="card-title" style="color:#f87171;">Zona de Perigo</div>
    <form method="POST" action="/tenants/<?= (int) $tenant['id'] ?>/delete" onsubmit="return confirm('Confirma excluir este portal?');">
        <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
        <?php if (! $isOnPrem): ?>
            <label style="display:flex; align-items:center; gap:8px; color:#fca5a5; margin-bottom:12px;">
                <input type="checkbox" name="drop_database" value="1" style="width:auto;">
                Também excluir permanentemente o banco PostgreSQL <code><?= Helpers::e($tenant['db_name']) ?></code>
            </label>
        <?php endif; ?>
        <button type="submit" class="btn btn-danger">Remover Portal</button>
    </form>
</div>
