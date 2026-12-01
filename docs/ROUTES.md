# Rotas do Backend (Web e API)

> Fonte: [`web/routes/web.php`](../web/routes/web.php), [`web/routes/api.php`](../web/routes/api.php), [`web/routes/console.php`](../web/routes/console.php) e [`web/bootstrap/app.php`](../web/bootstrap/app.php). Rotas do app mobile em detalhe: [MOBILE_INTEGRATIONS.md](MOBILE_INTEGRATIONS.md).

**Totais**: 72 rotas web + 33 rotas de API + `/up` (health check do Laravel) = **106 rotas HTTP**, mais 1 tarefa agendada.

## 1. Middlewares (aliases)

| Alias | Classe | Efeito |
|---|---|---|
| `auth.session` | [`AuthSessionMiddleware`](../web/app/Http/Middleware/AuthSessionMiddleware.php) | Exige `session('isLoggedIn')`; senão redireciona a `/login` |
| `admin` | [`EnsureAdmin`](../web/app/Http/Middleware/EnsureAdmin.php) | Exige `session('user_role') === 'admin'` (403 JSON em AJAX; senão redireciona a `/accountability`) |
| `developer` | [`EnsureDeveloper`](../web/app/Http/Middleware/EnsureDeveloper.php) | Exige `session('is_developer')`; senão vai para `/settings?tab=general` |
| `business` | [`EnsureNotDeveloper`](../web/app/Http/Middleware/EnsureNotDeveloper.php) | Bloqueia a conta de desenvolvedor (redireciona a `/logs`) |
| `auth.mobile[:admin]` | [`MobileTokenAuth`](../web/app/Http/Middleware/MobileTokenAuth.php) | Token Bearer (ou `?token=` só no preview); `:admin` exige `role = admin` |
| `mobile.business` | [`MobileBusinessAccess`](../web/app/Http/Middleware/MobileBusinessAccess.php) | Bloqueia a conta de desenvolvedor na API (403 `developer: true`) |
| `throttle:login` / `throttle:password-reset` | [`AppServiceProvider`](../web/app/Providers/AppServiceProvider.php) | Limites de tentativa |

As rotas web estão no grupo `web` do Laravel (sessão + CSRF). Parâmetros numéricos usam `whereNumber`.

## 2. Rotas Web

Legenda de acesso: **P** público · **S** qualquer usuário logado · **B** logado e não desenvolvedor · **A** administrador · **AB** administrador não desenvolvedor · **D** desenvolvedor.

### 2.1 Públicas e autenticação

| Método | URI | Controller@método | Acesso | Descrição |
|---|---|---|---|---|
| GET | `/` | `HomeController@index` | P | Página inicial (logado → `/accountability`) |
| GET | `/app-logo` | `SettingsController@appLogo` | P | Logo configurado (ou padrão) |
| GET | `/download/android` | `HomeController@downloadAndroid` | P | Baixa o APK de `storage/app/downloads/prestacao-contas.apk` (404 se não existir) |
| GET | `/login` | `AuthController@login` | P | Formulário; lista "Login Rápido" se `QUICK_LOGIN=true` |
| POST | `/login` | `AuthController@attemptLogin` | P + throttle | Autentica e grava a sessão; dev → `/logs`, outros → `/accountability` |
| POST | `/logout` | `AuthController@logout` | P | Invalida a sessão |
| GET | `/forgot-password` | `AuthController@showForgotPassword` | P | Etapa 1 |
| POST | `/forgot-password` | `AuthController@sendResetCode` | P + throttle | Envia código de 6 dígitos |
| GET | `/reset-password` | `AuthController@showResetPassword` | P | Etapas 2/3 (contador de 90 s) |
| POST | `/reset-password/verify` | `AuthController@verifyResetCode` | P + throttle | Valida código e marca a sessão |
| POST | `/reset-password/resend` | `AuthController@resendResetCode` | P + throttle | Reenvia após expirar |
| POST | `/reset-password` | `AuthController@resetPassword` | P + throttle | Define nova senha |

### 2.2 Prestações de contas (`auth.session` + `business`)

| Método | URI | Controller@método | Acesso | Descrição |
|---|---|---|---|---|
| GET | `/accountability` | `AccountabilityController@index` | B | Lista de prestações ativas |
| GET | `/accountability/create` | `@create` | B (checa admin no método) | Formulário de criação |
| POST | `/accountability` | `@store` | B (admin) | Cria prestação |
| GET | `/accountability/{id}/edit` | `@edit` | B (admin) | Edição (mesma view do create) |
| POST | `/accountability/{id}/update` | `@update` | B (admin) | Salva edição |
| POST | `/accountability/{id}/toggle-pause` | `@togglePause` | B (admin) | Pausa/reativa |
| GET | `/accountability/{id}` | `@show` | B | Detalhe com checklist e modais por item |
| GET | `/accountability/{id}/print-pdf` | `@printPdf` | B | Montagem do PDF consolidado no navegador |
| GET | `/accountability/{id}/report` | `@report` | B | Relatório com extrações de IA |
| POST | `/accountability/{id}/assistant` | `@localAssistant` | B | Assistente documental local (JSON) |
| POST | `/accountability/{id}/analyze-all` | `@analyzeAll` | B | **Desativado**: responde 503 |
| POST | `/accountability/{id}/submit` | `@submitAccountability` | B (não admin) | Envia itens com anexos para análise |
| POST | `/accountability/{id}/send-email` | `@sendEmail` | B (admin) | Envia a prestação por e-mail com anexos (≤ 20 MB) |
| POST | `/accountability/{id}/delete` | `@delete` | B (admin) | Exclusão lógica (soft delete) |
| POST | `/accountability/{id}/upload/{itemNumber}` | `@upload` | B | Upload múltiplo (`attachments[]`) |
| POST | `/accountability/{id}/item/{itemNumber}/submit` | `@submitItem` | B | Envia um item |
| POST | `/accountability/{id}/item/{itemNumber}/status` | `@updateItemStatus` | B (admin via service) | Altera status (form ou AJAX) |
| GET | `/accountability/attachment/{attachmentId}/preview` | `@previewAttachment` | B | Exibe inline |
| GET | `/accountability/attachment/{attachmentId}/download` | `@downloadAttachment` | B | Download |
| POST | `/accountability/attachment/{attachmentId}/delete` | `@deleteAttachment` | B | Exclui anexo |
| POST | `/accountability/attachment/{attachmentId}/analyze` | `@analyzeAttachment` | B | **Desativado**: responde 503 |

### 2.3 Notificações (`auth.session` + `business`)

| Método | URI | Controller@método | Acesso | Descrição |
|---|---|---|---|---|
| GET | `/notifications` | `NotificationController@index` | B (admin no método) | JSON do sininho |
| POST | `/notifications/toggle` | `@toggle` | B (admin no método) | Liga/pausa |
| POST | `/notifications/read-all` | `@markAllRead` | B | Marca todas como lidas |
| POST | `/notifications/{id}/read` | `@markRead` | B | Marca uma |

### 2.4 Apoio ao administrador (`auth.session` + `business` + `admin`)

| Método | URI | Controller@método | Acesso | Descrição |
|---|---|---|---|---|
| GET | `/historico-anual` | `AnnualHistoryController@index` | AB | Cards por ano (`?year=` redireciona) |
| GET | `/historico-anual/{year}` | `@showYear` | AB | Prestações finalizadas de um ano |
| GET | `/history` | `AuditHistoryController@index` | AB | Uma linha por prestação (total de registros e última ação) |
| GET | `/history/{id}` | `AuditHistoryController@show` | AB | Trilha completa de auditoria da prestação (inclui excluídas) |
| GET | `/review` | `ReviewController@queue` | AB | Fila "Para avaliar" |
| GET | `/pendencias` | `ReviewController@pendingByUser` | AB | Pendências por pessoa com link `wa.me` |
| POST | `/accountability/{id}/confirm-sent` | `AccountabilityController@confirmAllSent` | AB | Confirma todos os enviados |
| POST | `/accountability/{id}/duplicate` | `AccountabilityController@duplicate` | AB | Cria cópia pausada |

### 2.5 Demais rotas autenticadas

| Método | URI | Controller@método | Acesso | Descrição |
|---|---|---|---|---|
| GET | `/settings/pdf-cover/art` | `SettingsController@pdfCoverArt` | S | Arte da capa do PDF |
| GET | `/users` | `UsersController@index` | A | Lista de usuários |
| GET | `/users/create` | `@create` | A | Formulário |
| POST | `/users` | `@store` | A | Cria usuário + permissões |
| GET | `/users/{id}/edit` | `@edit` | A | Edição |
| POST | `/users/{id}/update` | `@update` | A | Salva edição |
| POST | `/users/{id}/delete` | `@delete` | A | Exclui (não a própria conta nem o admin principal) |
| POST | `/users/{id}/role` | `@updateRole` | A | Troca de perfil — **sem uso nas views** |
| GET | `/settings` | `SettingsController@index` | A | Abas (geral, capa PDF; técnicas só para dev) |
| POST | `/settings/general` | `@saveGeneral` | A | Nome, órgão, CNPJ, logo |
| POST | `/settings/general/remove-logo` | `@removeLogo` | A | |
| POST | `/settings/pdf-cover` | `@savePdfCover` | A | Capa do PDF |
| POST | `/settings/pdf-cover/remove-art` | `@removePdfCoverArt` | A | |
| POST | `/settings/smtp` | `@saveSmtp` | D | Configuração SMTP |
| POST | `/settings/smtp/toggle` | `@toggleSmtpStatus` | D | |
| POST | `/settings/whatsapp` | `@saveWhatsapp` | D | Configuração OpenWA |
| POST | `/settings/whatsapp/toggle` | `@toggleWhatsappStatus` | D | |
| POST | `/settings/whatsapp/session/start` | `@startWhatsappSession` | D | Cria/inicia sessão no OpenWA (JSON) |
| GET | `/settings/whatsapp/session/qr` | `@whatsappQr` | D | QR code de pareamento (JSON) |
| POST | `/settings/whatsapp/test` | `@testWhatsapp` | D | Mensagem de teste |
| POST | `/settings/whatsapp/notify-overdue` | `@notifyOverdueWhatsapp` | D | Dispara alertas de atraso manualmente |
| POST | `/settings/ollama` | `@saveOllama` | D | Provedor e chaves de IA (salvo em JSON no storage) |
| GET | `/logs` | `LogsController@index` | D | Visualizador de logs (filtro por nível e busca) |
| GET | `/logs/download/{file}` | `@download` | D | Download do arquivo de log |
| GET | `/profile` | `ProfileController@index` | S | Meu perfil |
| POST | `/profile/update` | `@update` | S | Salva perfil |
| POST | `/profile/avatar/remove` | `@removeAvatar` | S | |
| GET | `/profile/avatar/{id}` | `@avatar` | S | Foto de qualquer usuário por id |

## 3. Rotas da API mobile (prefixo `/api/mobile`)

| Método | URI | Controller@método | Middleware |
|---|---|---|---|
| GET | `/ping` | `MobileApiController@ping` | — |
| GET | `/quick-users` | `@quickLoginUsers` | — (404 se `QUICK_LOGIN=false`) |
| POST | `/login` | `@login` | throttle:login |
| POST | `/forgot-password` | `@forgotPassword` | throttle:password-reset |
| POST | `/reset-password/verify` | `@verifyResetCode` | throttle:password-reset |
| POST | `/reset-password` | `@resetPassword` | throttle:password-reset |
| POST | `/logout` | `@logout` | — |
| GET | `/avatar/{id}` | `@avatar` | — |
| GET | `/me` | `@me` | auth.mobile |
| POST | `/profile` | `@updateProfile` | auth.mobile |
| DELETE | `/profile/avatar` | `@removeAvatar` | auth.mobile |
| GET | `/accountabilities` | `@accountabilities` | auth.mobile, mobile.business |
| GET | `/accountabilities/{id}` | `@showAccountability` | auth.mobile, mobile.business |
| POST | `/accountabilities/{id}/upload/{itemNumber}` | `@uploadAttachment` | auth.mobile, mobile.business |
| POST | `/accountabilities/{id}/submit` | `@submitAccountability` | auth.mobile, mobile.business |
| GET | `/attachments/{attachmentId}/preview` | `@previewAttachment` (nome `mobile.attachments.preview`) | auth.mobile, mobile.business |
| DELETE | `/attachments/{attachmentId}` | `@deleteAttachment` | auth.mobile, mobile.business |
| POST | `/accountabilities` | `@createAccountability` | auth.mobile:admin, mobile.business |
| POST | `/accountabilities/{id}/remind-whatsapp` | `@remindWhatsapp` | auth.mobile:admin, mobile.business |
| POST | `/accountabilities/{id}/items/{itemNumber}/status` | `@updateItemStatus` | auth.mobile:admin, mobile.business |
| POST | `/accountabilities/{id}/confirm-sent` | `@confirmAllSent` | auth.mobile:admin, mobile.business |
| GET | `/review-queue` | `@reviewQueue` | auth.mobile:admin, mobile.business |
| GET | `/pending-by-user` | `@pendingByUser` | auth.mobile:admin, mobile.business |
| GET | `/annual-history` | `@annualHistory` | auth.mobile:admin, mobile.business |
| GET | `/audit-history` | `@auditHistory` | auth.mobile:admin, mobile.business |
| GET | `/users` | `@usersList` | auth.mobile:admin, mobile.business |
| GET | `/users/{id}` | `@showUser` | auth.mobile:admin, mobile.business |
| POST | `/users/{id}` | `@updateUser` | auth.mobile:admin, mobile.business |
| GET | `/settings-summary` | `@settingsSummary` | auth.mobile:admin, mobile.business |
| GET | `/notifications` | `@notifications` | auth.mobile:admin, mobile.business |
| POST | `/notifications/toggle` | `@toggleNotifications` | auth.mobile:admin, mobile.business |
| POST | `/notifications/read-all` | `@markAllNotificationsRead` | auth.mobile:admin, mobile.business |
| POST | `/notifications/{id}/read` | `@markNotificationRead` | auth.mobile:admin, mobile.business |

Método do controller **sem rota**: `MobileApiController@spreadsheetSummary` (o app chama `/api/mobile/spreadsheet`, que dá 404).

## 4. Tarefas agendadas e comandos

| Tipo | Definição | Descrição |
|---|---|---|
| Agendamento | `Schedule::command('whatsapp:notify-overdue')->dailyAt('08:00')` | Alerta diário de itens atrasados via WhatsApp. **Requer** o cron `php artisan schedule:run` a cada minuto no servidor |
| Comando | `php artisan whatsapp:notify-overdue [--dry-run] [--force]` | [`NotifyOverdueWhatsappCommand`](../web/app/Console/Commands/NotifyOverdueWhatsappCommand.php) |
| Comando | `php artisan app:developer {email} [--remove]` | [`MakeDeveloperCommand`](../web/app/Console/Commands/MakeDeveloperCommand.php): marca/desmarca conta de desenvolvedor (não aceita o admin principal) |
