<?php
use MasterPanel\Helpers;
$pageTitle = 'Auditoria Global — Master Panel';
?>
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
    <div>
        <h1 style="font-size:22px; font-weight:800;">Auditoria Global de Licenças</h1>
        <p style="color:var(--muted); font-size:13px;">Histórico de provisionamentos, renovações, suspensões e acessos.</p>
    </div>
    <a href="/" class="btn btn-secondary">← Voltar</a>
</div>
<div class="card">
    <table>
        <thead><tr><th>Data / Hora</th><th>Município</th><th>Ação</th><th>Descrição</th><th>IP</th></tr></thead>
        <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td style="white-space:nowrap; color:var(--muted);"><?= Helpers::e(Helpers::formatDateTimeBr($log['created_at'])) ?></td>
                    <td>
                        <?php if (! empty($log['tenant_id'])): ?>
                            <a href="/tenants/<?= (int) $log['tenant_id'] ?>"><?= Helpers::e($log['tenant_name'] ?: ('#' . $log['tenant_id'])) ?></a>
                        <?php else: ?>
                            <span style="color:var(--muted);">Sistema</span>
                        <?php endif; ?>
                    </td>
                    <td><code class="key"><?= Helpers::e($log['action']) ?></code></td>
                    <td><?= Helpers::e($log['description']) ?></td>
                    <td style="color:var(--muted); font-size:12px;"><?= Helpers::e($log['ip_address'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
