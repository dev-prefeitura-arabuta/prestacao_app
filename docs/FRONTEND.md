# Frontend Web

> Views em [`web/resources/views/`](../web/resources/views/). Renderização no servidor (Blade/PHP), sem SPA.

## 1. Tecnologia

| Item | Uso real |
|---|---|
| Templates | Arquivos `.blade.php`, mas escritos majoritariamente em **PHP puro** (`<?= site_url(...) ?>`, `<?= esc(...) ?>`) herdado do CodeIgniter |
| CSS | Inline em cada view (`<style>`); o Tailwind/Vite configurado ([`vite.config.js`](../web/vite.config.js), `resources/css/app.css`) não é usado pelas telas do sistema |
| JavaScript | Inline, sem framework; `fetch` para ações AJAX |
| Bibliotecas por CDN | Font Awesome 6.5.2 (cdnjs), SweetAlert2 11 (jsdelivr), pdf-lib 1.17.1 (unpkg), JSZip 3.10.1 (cdnjs) |
| Layout | Parciais `navbar` (topo + sininho), `sidebar_admin` (menu lateral), `sweetalert` (mensagens flash), `phone_mask` (máscara de telefone) |

## 2. Telas

**18 telas** (+ página 404 e o e-mail do código de senha). `welcome.blade.php` é o padrão do Laravel, não é usada e aponta para `/dashboard`, rota inexistente.

| Tela | View | Rota(s) | Perfil | Principais ações |
|---|---|---|---|---|
| Início pública | `home/index` | `/` | Público | Entrar |
| Login | `auth/login` | `/login` | Público | Login; lista de "Login Rápido" se `QUICK_LOGIN=true` |
| Esqueci minha senha | `auth/forgot_password` | `/forgot-password` | Público | Pedir código |
| Redefinir senha | `auth/reset_password` | `/reset-password` | Público | Validar código (contador 90 s), reenviar, nova senha |
| Prestações | `accountability/index` | `/accountability` | Usuário/Admin | Lista com progresso; admin: nova, editar, pausar, excluir |
| Criar/editar prestação | `accountability/create` | `/accountability/create`, `/{id}/edit` | Admin | Título, descrição, prazo, status, itens |
| Detalhe da prestação | `accountability/show` (≈2800 linhas) | `/accountability/{id}` | Usuário/Admin | Modais por item: anexar (múltiplos), visualizar, baixar, excluir, enviar item; admin: status por item (AJAX), confirmar enviados, duplicar, enviar por e-mail; assistente documental; enviar prestação |
| Relatório | `accountability/report` | `/accountability/{id}/report` | Usuário/Admin | Extrações de IA por documento, totais; botões de análise (respondem 503) |
| PDF consolidado | `accountability/print_pdf` | `/accountability/{id}/print-pdf` | Usuário/Admin | Monta no navegador (pdf-lib + JSZip) um PDF com capa, índice e anexos |
| Para avaliar | `review/queue` | `/review` | Admin | Abrir item para avaliar |
| Pendências por pessoa | `review/pending_by_user` | `/pendencias` | Admin | Link "Cobrar tudo no WhatsApp" (`wa.me`) |
| Histórico anual | `history/annual` | `/historico-anual`, `/historico-anual/{ano}` | Admin | Cards por ano, KPIs, lista; abrir/PDF |
| Auditoria | `audit_history/index` | `/history` | Admin | Últimos 100 registros |
| Usuários | `users/index` | `/users` | Admin | Lista com itens permitidos; editar/excluir |
| Criar/editar usuário | `users/form` | `/users/create`, `/users/{id}/edit` | Admin | Dados, perfil, itens permitidos |
| Configurações | `settings/index` | `/settings?tab=` | Admin / Dev | Abas: geral, capa do PDF; (dev) SMTP, WhatsApp (QR, teste, alerta de atraso), IA |
| Meu perfil | `profile/index` | `/profile` | Todos | Dados, foto, senha; lista de itens permitidos |
| Logs | `logs/index` | `/logs` | Dev | Filtro por arquivo, nível e texto; download |

## 3. Navegação

```mermaid
flowchart TD
    Home["/"] --> Login["/login"]
    Login --> Forgot["/forgot-password"] --> Reset["/reset-password"] --> Login
    Login -->|usuário/admin| Acc["/accountability"]
    Login -->|desenvolvedor| Logs["/logs"]

    subgraph Sidebar["Menu lateral (sidebar_admin)"]
        Acc --> Show["/accountability/{id}"]
        Show --> Report["/report"]
        Show --> Pdf["/print-pdf"]
        Review["/review"] --> Show
        Pend["/pendencias"] --> Show
        Annual["/historico-anual[/{ano}]"] --> Show
        Hist["/history"]
        Users["/users"] --> UForm["/users/create | /{id}/edit"]
        Profile["/profile"]
        Settings["/settings"]
    end
    Logs --- Settings
```

O menu lateral muda por perfil: desenvolvedor vê Logs, Perfil e Configurações; usuário vê Prestações e Perfil; admin vê tudo (o submenu do Histórico Anual lista os anos com prestações finalizadas).

## 4. Chamadas AJAX

| Origem | Endpoint | Uso |
|---|---|---|
| `partials/navbar` | `GET /notifications`, `POST /notifications/toggle`, `/read-all`, `/{id}/read` | Sininho do admin |
| `accountability/show` | `POST /accountability/{id}/item/{n}/status` | Troca de status sem recarregar |
| `accountability/show` | `POST /accountability/attachment/{id}/analyze` | Análise por IA (desativada → 503) |
| `accountability/show` | `POST /accountability/{id}/assistant` | Assistente documental |
| `accountability/report` | `POST /analyze-all`, `/attachment/{id}/analyze` | Desativados |
| `accountability/print_pdf` | `GET` de anexos, logo e arte da capa | Montar o PDF |
| `settings/index` | `POST /settings/whatsapp/session/start`, `GET /settings/whatsapp/session/qr` | Pareamento do WhatsApp |

## 5. Observações

- Formulários usam POST com `_token` (CSRF do Laravel); exclusões são POST (`/delete`), não DELETE.
- Mensagens de sucesso/erro vêm por *flash* da sessão e são exibidas com SweetAlert2.
- As telas dependem de CDNs externos: sem internet no navegador, ícones, alertas e a geração do PDF param de funcionar.
- As views são grandes e mistura de HTML/CSS/JS/PHP (`show.blade.php` ≈ 2800 linhas; `settings/index` ≈ 1500).
