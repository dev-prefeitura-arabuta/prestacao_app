# Mobile — Integração com o Backend

> Todas as chamadas partem de [`mobile/src/api.ts`](../mobile/src/api.ts) e chegam a [`MobileApiController`](../web/app/Http/Controllers/Api/MobileApiController.php) pelas rotas de [`web/routes/api.php`](../web/routes/api.php) (prefixo `/api/mobile`).

## 1. Convenções

| Aspecto | Padrão |
|---|---|
| Base URL | `getApiUrl()` (AsyncStorage `@prestacao_api_url` ou `DEFAULT_API_URL`) |
| Autenticação | `Authorization: Bearer <token>`; `?token=` aceito **somente** em `GET /attachments/{id}/preview` (rota nomeada `mobile.attachments.preview`) |
| Formato | JSON (`Accept: application/json`); uploads em `multipart/form-data` |
| Envelope de resposta | `{ "success": true, ... }` ou `{ "success": false, "error": "mensagem" }` |
| Códigos de erro do servidor | 401 não autenticado · 403 sem permissão / conta de desenvolvedor (`developer: true`) · 404 não encontrado · 413 arquivo grande · 422 validação · 429 limite de tentativas · 500 erro interno |
| Middlewares | `auth.mobile` (token), `auth.mobile:admin` (exige `role = admin`), `mobile.business` (bloqueia conta de desenvolvedor), `throttle:login`, `throttle:password-reset` |
| Erros no app | Dois estilos convivem: (a) `request()` + `readJson()` → `ApiError` com `status` e `network`, que permite distinguir "sem conexão"; (b) `fetch` + `res.json()` direto → `Error` genérico (resposta HTML de erro vira mensagem de parse) |

Limites de tentativas ([`AppServiceProvider`](../web/app/Providers/AppServiceProvider.php)): login 5/min por e-mail+IP e 20/min por IP; recuperação de senha 5/min por e-mail+IP e 30/h por IP.

## 2. Catálogo de integrações

### 2.1 Públicas (sem token)

| Função (api.ts) | Usada em | Método e rota | Envio | Resposta esperada | Erros tratados |
|---|---|---|---|---|---|
| `apiGetQuickLoginUsers` | LoginScreen | `GET /quick-users` | — | `data: [{id,name,email,role}]` | Qualquer erro → lista vazia. Servidor responde 404 se `QUICK_LOGIN=false` |
| `apiLogin` | LoginScreen | `POST /login` | `{email, password}` | `{token, user}` | `Error(data.error)`; 401 credenciais, 422 campos, 429 |
| `apiForgotPassword` | ForgotPassword (etapa 1) | `POST /forgot-password` | `{email}` | `message` genérica (não revela se o e-mail existe) | 422, 500 (SMTP falhou), 429 |
| `apiVerifyResetCode` | ForgotPassword (etapa 2) | `POST /reset-password/verify` | `{email, code}` | `message` | 422 código inválido/expirado/excesso de tentativas |
| `apiResetPassword` | ForgotPassword (etapa 3) | `POST /reset-password` | `{email, code, password, password_confirmation}` | `message` | 422 |
| (URL de imagem) | ProfileScreen | `GET /avatar/{id}` | — | Binário da foto | Imagem quebrada → ícone padrão. **Rota pública**: qualquer pessoa obtém a foto pelo id |

### 2.2 Autenticadas — qualquer perfil (inclui desenvolvedor)

| Função | Usada em | Método e rota | Envio | Resposta | Observações |
|---|---|---|---|---|---|
| `apiGetMe` | App (boot), ProfileScreen | `GET /me` | — | `user` | Atualiza `@prestacao_user` |
| `apiUpdateProfile` | ProfileScreen | `POST /profile` (multipart) | `name, email, whatsapp, [new_password, confirm_password], [avatar]` | `{message, user}` | Validado por `ProfileService` (e-mail único, telefone BR, senha ≥ 6, avatar JPG/PNG/WEBP ≤ 5 MB) |
| `apiRemoveAvatar` | ProfileScreen | `DELETE /profile/avatar` | — | `{message, user}` | |

### 2.3 Área de negócio — usuário e admin (`auth.mobile` + `mobile.business`)

| Função | Usada em | Método e rota | Envio | Resposta | Regras do servidor |
|---|---|---|---|---|---|
| `apiGetAccountabilities` | AccountabilitiesScreen (via `loadWithCache`) | `GET /accountabilities` | — | `data: [{id,title,description,deadline(dd/mm/aaaa),is_paused,attachments_count,filled_items,total_items,progress}]` | `AccountabilityListingService::activeFor` |
| `apiGetAccountabilityDetail` | App `openDetail` (via cache) | `GET /accountabilities/{id}` | — | `{id,title,description,deadline,all_items_filled,can_submit,admin_contacts,rejection_presets,items:[{item_number,title,status,rejection_reason,attachments[],assigned_users[]}]}` | Usuário: 403 se pausada, sem itens, finalizada ou já enviada. Status ausente vira `prazo_vencido` quando o prazo passou |
| `apiUploadAttachment` | AccountabilityItemScreen, fila offline | `POST /accountabilities/{id}/upload/{itemNumber}` (multipart) | `file`, `client_upload_id?` | `{duplicate, attachment{id,original_name,file_ext,file_size}}` | `AttachmentService`: PDF/JPG/JPEG/PNG/WEBP/ZIP, ≤ 15 MB; usuário só em itens permitidos e não confirmados. Mesmo `client_upload_id` → devolve o anexo existente |
| `apiDeleteAttachment` | AccountabilityItemScreen | `DELETE /attachments/{attachmentId}` | — | `message` | Usuário só apaga anexos próprios em item não confirmado. Sem anexos no item → status volta a `pendente` |
| (URL) | AccountabilityItemScreen | `GET /attachments/{id}/preview?token=` | — | Arquivo inline | Verifica apenas a permissão do item, não a prestação |
| `apiSubmitAccountability` | AccountabilityDetailScreen | `POST /accountabilities/{id}/submit` | `{notify_admin}` | `{message, notified_via_api, admin_wa_links[], all_accountability_filled}` | Só não-admin. Exige anexo em **todos** os itens permitidos. Itens `pendente/rejeitado/prazo_vencido` → `enviado`; cria notificação interna e, se `notify_admin` e OpenWA ativo, manda WhatsApp aos admins |

### 2.4 Somente administrador (`auth.mobile:admin` + `mobile.business`)

| Função | Usada em | Método e rota | Envio | Resposta | Observações |
|---|---|---|---|---|---|
| `apiCreateAccountability` | NewAccountabilityModal (Novo e Duplicar) | `POST /accountabilities` | `{title, description?, deadline? (DD/MM/AAAA ou AAAA-MM-DD), enabled_items?[]}` | 201 `{message, data{id,title}}` | Título 3–100; descrição ≤ 5000; data válida 2000–2100; itens 1–24 (vazio = todos). Cria **ativa** (não pausada) |
| `apiTrySendWaReminder` / `apiRemindWhatsapp` | WhatsappReminderModal / PendingByUserScreen, fila WA | `POST /accountabilities/{id}/remind-whatsapp` | `{user_id, item_number?, custom_message?}` | `{sent_via_api, message, wa_url, text}` | 422 se o usuário não tem WhatsApp. **409 `{success:false, code:"whatsapp_disabled", error, wa_url, text}`** quando o OpenWA está desativado no servidor (não repetir; usar `wa_url`). OpenWA ativo mas falhou: 200 com `sent_via_api:false` e mensagem genérica. Só registra auditoria quando `sent_via_api:true` |
| `apiSetItemStatus` | ReviewActions | `POST /accountabilities/{id}/items/{n}/status` | `{status: confirmado\|rejeitado, rejection_reason}` | `{message, status, label, rejection_reason, notified}` | `ItemReviewService`: exige anexos; rejeição exige motivo, apaga lançamentos da planilha do item e avisa quem enviou (e-mail + WhatsApp) |
| `apiConfirmAllSent` | AccountabilityDetailScreen | `POST /accountabilities/{id}/confirm-sent` | `{}` | `{confirmed, message}` | Confirma todos os itens `enviado` com anexo |
| `apiGetReviewQueue` | ReviewQueueScreen | `GET /review-queue` | — | `data: [{accountability_id, accountability_title, is_paused, deadline, item_number, item_title, attachments_count, uploaders[], sent_at}]` | Mais antigos primeiro |
| `apiGetPendingByUser` | PendingByUserScreen | `GET /pending-by-user` | — | `data: [{user{id,name,whatsapp,has_whatsapp}, overdue_count, items[], reminder_text}]` | Só prestações não pausadas e não finalizadas |
| `apiGetAnnualHistory` | MenuScreen, AnnualHistoryScreen | `GET /annual-history` | — | `years: {"2026": [{id,year,title,deadline}]}` | Só finalizadas; ano = `created_at` |
| `apiGetAuditHistory` | AuditScreen | `GET /audit-history` | — | `data: [{id, accountability_id, user_name, action, created_at}]` | Últimos 40 registros |
| `apiGetUsers` | UsersScreen, WhatsappReminderModal | `GET /users` | — | `data: [{id,is_primary_admin,name,email,whatsapp,role}]` | Contas de desenvolvedor ocultas para não-desenvolvedores |
| `apiGetUserDetail` | UsersScreen | `GET /users/{id}` | — | `{..., is_primary_admin, allowed_items[], all_items[]}` | |
| `apiUpdateUser` | UserEditScreen | `POST /users/{id}` | `{name, email, whatsapp, role, password?, allowed_items[]}` | `message` | 422 se tentar rebaixar o admin principal; desenvolvedor sempre fica `admin` |
| `apiGetNotifications` | useAdminNotifications | `GET /notifications` | — | `{enabled, unread_count, items[]}` | Em erro HTTP o app devolve "ativo, 0 itens" (esconde 401) |
| `apiToggleNotifications` | useAdminNotifications | `POST /notifications/toggle` | `{enabled}` | `{enabled, message}` | |
| `apiMarkNotificationRead` | useAdminNotifications | `POST /notifications/{id}/read` | — | `{success}` | Erros ignorados |
| `apiMarkAllNotificationsRead` | useAdminNotifications | `POST /notifications/read-all` | — | `{success}` | Erros ignorados |

## 3. Mapa de cobertura

### 3.1 Endpoints mobile x uso no app

| Situação | Endpoints |
|---|---|
| Usados pelo app | 30 dos 33 |
| Existem no backend e **não são usados** pelo app | `GET /ping`, `POST /logout` (o logout do app não revoga o token), `GET /settings-summary` (função `apiGetSettingsSummary` existe e nenhuma tela a chama) |
| Chamados pelo app e **inexistentes** no backend | `GET /api/mobile/spreadsheet` (`apiGetSpreadsheetSummary`, também não chamada por nenhuma tela). O método `MobileApiController::spreadsheetSummary` existe, mas não tem rota |

### 3.2 Compartilhados com o web x exclusivos

O web não consome `/api/mobile/*`; usa rotas de sessão. O que é **compartilhado é a regra de negócio**, por meio dos services:

| Service / classe | Web | Mobile |
|---|---|---|
| `AccountabilityListingService` | `/accountability` | `GET /accountabilities` |
| `AttachmentService` | upload, preview, download, delete | upload (com `client_upload_id`), preview, delete |
| `AccountabilitySubmissionService` | `POST /accountability/{id}/submit` | `POST /accountabilities/{id}/submit` |
| `ItemReviewService` | status de item, confirmar enviados, fila "Para avaliar" | idem |
| `PendingByUserService` + `ReviewController::reminderText` | `/pendencias` (link `wa.me`) | `/pending-by-user` (+ envio via API) |
| `ProfileService` | `/profile/update` | `/profile` |
| `PasswordResetService` | fluxo em etapas com sessão | fluxo sem sessão (código é revalidado na etapa 3) |
| `AdminNotification` | `/notifications*` | `/notifications*` |

Funcionalidade **exclusiva do mobile no backend**: cobrança por WhatsApp via servidor (`remind-whatsapp`), idempotência de upload (`client_upload_id`), WhatsApp aos admins na confirmação de envio, `settings-summary`, `quick-users` em JSON.

### 3.3 Divergências e falhas potenciais encontradas

| # | Ponto | Detalhe | Onde |
|---|---|---|---|
| 1 | Validação de criação de prestação | Web exige `status` e itens ≥ 1 (erro se vazio); mobile aceita `status` opcional e trata lista vazia como **todos** os itens | `AccountabilityController::store` x `MobileApiController::createAccountability` |
| 2 | Duplicar | Web cria cópia **pausada** e sem prazo, abrindo a edição; app usa a criação comum → cópia **ativa** e visível na hora | `duplicate` x `NewAccountabilityModal` |
| 3 | Envio da prestação | Web envia só os itens com anexo; app exige anexo em todos os itens do usuário | `submitAccountability` (web/mobile) |
| 4 | Notificação de envio | Web: só notificação interna. App: notificação interna + WhatsApp aos admins (opcional) | idem |
| 5 | Cobrança WhatsApp | Com OpenWA desativado o servidor responde **200** com `sent_via_api=false`. `WhatsappReminderModal` trata como falha e enfileira; a fila tenta de novo a cada 45 s sem limite, e **cada tentativa grava um registro de auditoria** "Enviou cobrança…" | `remindWhatsapp` + `useWaRetryQueue` |
| 6 | Sessão expirada | Token vale 7 dias (ou some com `php artisan cache:clear`, pois fica no cache); o app não volta ao login em 401 | `MobileTokenService`, `useScreenData` |
| 7 | Logout | Token não é revogado no servidor | `App.tsx` |
| 8 | Troca de senha | Não revoga tokens do app já emitidos | `ProfileService`, `PasswordResetService` |
| 9 | Upload em prestação pausada/finalizada | `assertCanUpload` não verifica pausa nem finalização; a fila offline pode entregar anexos depois que o admin pausou a prestação | `AttachmentService` |
| 10 | Pré-visualização | Valida o item, não a prestação (anexo de prestação pausada continua acessível por id) | `AttachmentService::findViewable` |
| 11 | Lista dos 24 itens | Duplicada no app; o texto do servidor termina com ";" (o app remove) — mudanças no backend não chegam ao modal de criação | `constants/checklist.ts` |
| 12 | Motivos de rejeição | Servidor envia 6; reserva local tem 4 | `ReviewActions` |
| 13 | Auditoria | Mobile: 40 registros sem título da prestação; web: 100 com título | `auditHistory` x `AuditHistoryController` |
| 14 | Campos ignorados pelo app | `admin_contacts`, `admin_wa_links`, `all_accountability_filled`, `text` (cobrança), `attachment` (upload) | vários |
| 15 | Mensagens internas | Alguns 500 devolvem `$e->getMessage()` (ex.: criação, envio, edição de usuário) | `MobileApiController` |
| 16 | Avatar | `avatar_url` recebe `?v=time()` a cada resposta (sem cache de imagem) e a rota é pública | `formatUser` |
