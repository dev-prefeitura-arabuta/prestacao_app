<?php
use MasterPanel\Helpers;
$pageTitle = 'Novo Portal Municipal — Master Panel';
$csrf = Helpers::csrfToken();
?>
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
    <div>
        <h1 style="font-size:22px; font-weight:800;">Criar Portal Municipal &amp; Emitir Licença</h1>
        <p style="color:var(--muted); font-size:13px;">Escolha entre <strong>SaaS</strong> (provisiona banco PostgreSQL + pgvector automaticamente) ou <strong>On-Premise</strong> (gera licença remota para o servidor do município).</p>
    </div>
    <a href="/" class="btn btn-secondary">← Voltar</a>
</div>

<form method="POST" action="/tenants">
    <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">

    <div class="card">
        <div class="card-title">1. Dados do Município &amp; Modo de Hospedagem</div>
        <div class="grid-3">
            <div class="field">
                <label>Nome do Município *</label>
                <input type="text" name="name" id="nameInput" placeholder="Ex: Município de Concórdia" required>
            </div>
            <div class="field">
                <label>Slug / Identificador *</label>
                <input type="text" name="slug" id="slugInput" placeholder="Ex: concordia">
            </div>
            <div class="field">
                <label>Modo de Hospedagem *</label>
                <select name="hosting_mode" id="hostingMode">
                    <option value="saas">SaaS (Nosso servidor — cria banco PostgreSQL automático)</option>
                    <option value="on_premise">On-Premise (Servidor do cliente — validação via API)</option>
                </select>
            </div>
        </div>
        <div class="grid-3">
            <div class="field"><label>CNPJ</label><input type="text" name="cnpj" placeholder="00.000.000/0001-00"></div>
            <div class="field"><label>Cidade</label><input type="text" name="city" placeholder="Ex: Concórdia"></div>
            <div class="field"><label>UF</label><input type="text" name="uf" value="SC" maxlength="2"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-title">2. Domínio Próprio ou Subdomínio</div>
        <div class="grid-2">
            <div class="field">
                <label>Tipo de Endereço *</label>
                <select name="domain_type">
                    <option value="subdomain">Subdomínio (ex: municipio.sistema.com.br)</option>
                    <option value="custom_domain">Domínio Próprio (ex: prestacao.municipio.sc.gov.br)</option>
                    <option value="both">Ambos (Subdomínio + Domínio Próprio)</option>
                </select>
            </div>
            <div class="field">
                <label>Domínio Base (para subdomínios)</label>
                <input type="text" name="base_domain" value="<?= Helpers::e($defaultBaseDomain) ?>">
            </div>
        </div>
        <div class="grid-2">
            <div class="field"><label>Subdomínio</label><input type="text" name="subdomain" id="subdomainInput" placeholder="Ex: concordia"></div>
            <div class="field"><label>Domínio Próprio</label><input type="text" name="custom_domain" placeholder="Ex: prestacao.concordia.sc.gov.br"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-title">3. Licença &amp; Limites</div>
        <div class="grid-3">
            <div class="field"><label>Chave de Licença</label><input type="text" name="license_key" value="<?= Helpers::e($suggestedKey) ?>" required></div>
            <div class="field">
                <label>Plano</label>
                <select name="plan">
                    <option value="trial">Trial</option>
                    <option value="basic">Básico</option>
                    <option value="professional" selected>Profissional</option>
                    <option value="enterprise">Enterprise</option>
                </select>
            </div>
            <div class="field">
                <label>Status</label>
                <select name="status">
                    <option value="active" selected>Ativa</option>
                    <option value="trial">Trial</option>
                    <option value="suspended">Suspensa</option>
                </select>
            </div>
        </div>
        <div class="grid-3">
            <div class="field"><label>Validade *</label><input type="date" name="expires_at" value="<?= Helpers::e($defaultExpiresAt) ?>" required></div>
            <div class="field"><label>Limite de Usuários *</label><input type="number" name="max_users" value="25" min="1" required></div>
            <div class="field"><label>Título do Portal</label><input type="text" name="app_name" placeholder="Prestação de Contas — Município"></div>
        </div>
    </div>

    <div class="card" id="saasAdminBox">
        <div class="card-title">4. 1º Administrador do Portal (Provisionamento SaaS)</div>
        <div class="grid-2">
            <div class="field"><label>Nome do Administrador *</label><input type="text" name="admin_name" placeholder="Ex: Secretário de Finanças"></div>
            <div class="field"><label>E-mail do Administrador *</label><input type="email" name="admin_email" placeholder="admin@municipio.sc.gov.br"></div>
        </div>
        <div class="grid-2">
            <div class="field"><label>WhatsApp</label><input type="text" name="admin_whatsapp" placeholder="(49) 99999-9999"></div>
            <div class="field"><label>Senha Inicial *</label><input type="password" name="admin_password" placeholder="Mínimo 6 caracteres"></div>
        </div>
    </div>

    <div style="display:flex; justify-content:flex-end; gap:12px;">
        <a href="/" class="btn btn-secondary">Cancelar</a>
        <button type="submit" class="btn btn-primary" style="padding:12px 22px;">Emitir Licença &amp; Provisionar</button>
    </div>
</form>

<script>
    const nameInput = document.getElementById('nameInput');
    const slugInput = document.getElementById('slugInput');
    const subInput = document.getElementById('subdomainInput');
    const modeSelect = document.getElementById('hostingMode');
    const saasBox = document.getElementById('saasAdminBox');
    let slugEdited = false;
    slugInput.addEventListener('input', () => { slugEdited = true; });
    nameInput.addEventListener('input', () => {
        if (slugEdited) return;
        const s = nameInput.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
            .replace(/^municipio\s+de\s+/i, '').replace(/^prefeitura\s+(municipal\s+)?de\s+/i, '')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
        slugInput.value = s;
        if (!subInput.value || subInput.dataset.auto === '1') { subInput.value = s; subInput.dataset.auto = '1'; }
    });
    subInput.addEventListener('input', () => { subInput.dataset.auto = '0'; });
    modeSelect.addEventListener('change', () => { saasBox.style.display = modeSelect.value === 'saas' ? 'block' : 'none'; });
</script>
