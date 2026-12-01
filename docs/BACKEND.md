# Backend (Laravel)

> Código em [`web/`](../web/). Serve tanto o portal web (views Blade, sessão) quanto a API REST do app (`/api/mobile`).

## 1. Stack

| Item | Valor |
|---|---|
| Linguagem | PHP ^8.2 |
| Framework | Laravel ^12.0 |
| Pacotes de produção | `laravel/tinker`, `smalot/pdfparser` (texto de PDF), `thiagoalessio/tesseract_ocr` (OCR local) |
| Dev | PHPUnit ^11.5, Mockery, Faker, Pint, Pail, Sail, Collision |
| Banco | MySQL em produção (README); SQLite no `.env.example` e nos testes |
| Sessão / cache / fila | `database` (tabelas `sessions`, `cache`, `jobs`) |
| Pasta pública | `public_html/` (`$app->usePublicPath(...)` em [`bootstrap/app.php`](../web/bootstrap/app.php)), pensada para hospedagem compartilhada |
| Front-end assets | Vite 7 + Tailwind 4 configurados, mas as views usam CSS inline e CDNs (ver [FRONTEND.md](FRONTEND.md)) |

## 2. Estrutura

```
web/app/
├── Console/Commands/       MakeDeveloperCommand, NotifyOverdueWhatsappCommand
├── Exceptions/             ActionException (erro de regra com status HTTP)
├── Http/
│   ├── Controllers/        11 controllers web + Api/MobileApiController
│   └── Middleware/         6 middlewares de acesso
├── Models/                 13 models Eloquent
├── Providers/              AppServiceProvider (rate limiting)
├── Rules/                  BrazilianPhone, Cnpj, CpfOrCnpj
├── Services/               17 services (regras e integrações)
└── Support/                Actor, BrazilianDocument, DateInput, Phone, UploadedFiles, helpers.php
```

`helpers.php` emula funções do CodeIgniter (`site_url`, `base_url`, `esc`, `uri_string`, `csrf_hash`) usadas pelas views: o projeto foi migrado de CodeIgniter para Laravel.

## 3. Padrão de camadas

```mermaid
flowchart LR
    R[Rotas] --> M[Middleware<br/>sessão / token / perfil]
    M --> C[Controllers<br/>web: redirect+flash<br/>API: JSON]
    C --> A[Actor<br/>quem age, perfil, itens permitidos]
    C --> S[Services<br/>regras compartilhadas]
    S --> X[ActionException<br/>mensagem + status]
    S --> MD[Models Eloquent]
    S --> EXT[SMTP / OpenWA / IA]
    MD --> DB[(Banco)]
```

- **Actor** ([`Support/Actor.php`](../web/app/Support/Actor.php)) abstrai o canal: `Actor::fromSession()` (web) ou `Actor::fromUser($user)` (API).
- **ActionException** carrega a mensagem para o usuário e o status (403, 404, 413, 422). Controllers web convertem em redirect com `flash`; a API converte em JSON `{success:false, error}`.
- Parte dos controllers (principalmente `AccountabilityController` e `MobileApiController`) ainda tem regra de negócio inline (show, criação, histórico anual, envio de e-mail).

## 4. Controllers

**12 controllers** (11 web + 1 API), sem contar a classe base `Controller`.

| Controller | Responsabilidade | Linhas aprox. |
|---|---|---|
| [`AccountabilityController`](../web/app/Http/Controllers/AccountabilityController.php) | CRUD de prestações, detalhe, upload, status, envio, e-mail, PDF, relatório, assistente, duplicar | 1160 |
| [`Api/MobileApiController`](../web/app/Http/Controllers/Api/MobileApiController.php) | Toda a API mobile (33 rotas) | 1110 |
| [`SettingsController`](../web/app/Http/Controllers/SettingsController.php) | Configurações gerais, capa PDF, SMTP, WhatsApp/OpenWA, IA, logo | 545 |
| [`AuthController`](../web/app/Http/Controllers/AuthController.php) | Login/logout por sessão e recuperação de senha em etapas | 275 |
| [`UsersController`](../web/app/Http/Controllers/UsersController.php) | CRUD de usuários e permissões por item | 270 |
| [`AnnualHistoryController`](../web/app/Http/Controllers/AnnualHistoryController.php) | Histórico anual (KPIs por ano) | 265 |
| [`ProfileController`](../web/app/Http/Controllers/ProfileController.php) | Meu perfil e avatar | 115 |
| [`NotificationController`](../web/app/Http/Controllers/NotificationController.php) | JSON do sininho | 105 |
| [`ReviewController`](../web/app/Http/Controllers/ReviewController.php) | Fila "Para avaliar" e pendências por pessoa | 65 |
| [`LogsController`](../web/app/Http/Controllers/LogsController.php) | Visualizador de logs | 50 |
| [`AuditHistoryController`](../web/app/Http/Controllers/AuditHistoryController.php) | Auditoria agrupada por prestação + trilha completa; delega a [`AuditHistoryService`](../web/app/Services/AuditHistoryService.php) | 50 |
| [`HomeController`](../web/app/Http/Controllers/HomeController.php) | Página inicial | 15 |

## 5. Services

| Service | Função | Usado por |
|---|---|---|
| [`AccountabilityListingService`](../web/app/Services/AccountabilityListingService.php) | Prestações ativas por usuário com progresso | Web, API |
| [`AttachmentService`](../web/app/Services/AttachmentService.php) | Validar, gravar, localizar, excluir anexos; idempotência | Web, API |
| [`AccountabilitySubmissionService`](../web/app/Services/AccountabilitySubmissionService.php) | Envio para análise + notificação interna | Web, API |
| [`ItemReviewService`](../web/app/Services/ItemReviewService.php) | Confirmar/rejeitar, lote, fila de avaliação, motivos prontos | Web, API |
| [`RejectionNotifier`](../web/app/Services/RejectionNotifier.php) | Avisa rejeição por e-mail e WhatsApp | `ItemReviewService` |
| [`PendingByUserService`](../web/app/Services/PendingByUserService.php) | Pendências agrupadas por pessoa | Web, API |
| [`ProfileService`](../web/app/Services/ProfileService.php) | Perfil e avatar | Web, API |
| [`PasswordResetService`](../web/app/Services/PasswordResetService.php) | Códigos de recuperação | Web, API |
| [`MobileTokenService`](../web/app/Services/MobileTokenService.php) | Emite/resolve/revoga tokens do app (cache, 7 dias) | API |
| [`SmtpMailService`](../web/app/Services/SmtpMailService.php) | Cliente SMTP próprio usando `config_smtp` | Senha, rejeição, envio por e-mail |
| [`OpenWaService`](../web/app/Services/OpenWaService.php) | Gateway WhatsApp OpenWA (status, sessão, QR, envio) | Vários |
| [`OverdueWhatsappNotifierService`](../web/app/Services/OverdueWhatsappNotifierService.php) | Alertas diários de atraso com texto adaptado | Comando agendado, Configurações |
| [`LogViewerService`](../web/app/Services/LogViewerService.php) | Lê `storage/logs` (até 3 MB do fim) com filtros | `LogsController` |
| [`ExtractiveAssistantService`](../web/app/Services/ExtractiveAssistantService.php) | Assistente/resumo local: texto de PDF, OCR Tesseract, ZIP; opcionalmente resume com IA | `localAssistant` |
| [`GeminiSummaryService`](../web/app/Services/GeminiSummaryService.php) | Resumo via Groq ou Gemini (cache 24 h) | Assistente, `settings-summary` |
| [`OllamaService`](../web/app/Services/OllamaService.php) | Config. de IA (JSON no storage) e análise de anexo (Gemini, Groq, OpenRouter, Ollama) | Configurações, relatório; análise desativada |
| [`SpreadsheetAiExtractorService`](../web/app/Services/SpreadsheetAiExtractorService.php) | Gera lançamentos de planilha a partir dos anexos | **Nenhum** (código sem uso) |

## 6. Autenticação

| Canal | Mecanismo |
|---|---|
| Web | Sessão própria (não usa o guard `Auth` do Laravel): `AuthController@attemptLogin` verifica `password_verify` em `users.password_hashed`, regenera a sessão e grava `user_id`, `user_role`, `is_developer`, `isLoggedIn`. CSRF ativo. Sessão de 120 min em banco |
| API | Token opaco de 32 bytes (hex), hash SHA-256 salvo no cache por 7 dias, via `MobileTokenService`. Sem refresh token. Logout revoga só se o app chamar `/logout` |
| Ambos | Rate limiting em login e recuperação; logs `Login (web/app)` e `Falha de login` com e-mail e IP |

## 7. Tratamento de erros e logs

- `bootstrap/app.php` não personaliza exceções. Muitos `try/catch (Throwable)` silenciosos (configs, histórico, notificações) e alguns que devolvem `$e->getMessage()` ao usuário.
- Logs diários (`LOG_STACK=daily`, 14 dias) visíveis em `/logs` para o desenvolvedor.

## 8. Testes

[`web/tests/`](../web/tests/): **cerca de 214 métodos de teste** (8 arquivos Feature, 18 Unit), em SQLite em memória (`phpunit.xml`). Cobrem fluxo de login, API mobile, revisão pelo admin, acesso do desenvolvedor, usuários, perfil/configurações e os services/support principais.

```powershell
cd web
composer test        # config:clear + php artisan test
```

## 9. Execução local

```powershell
cd web
composer install
copy .env.example .env      # ajustar DB_*, APP_URL, AI_*; QUICK_LOGIN só para demonstração
php artisan key:generate
php artisan migrate
php artisan db:seed         # opcional: dados de exemplo
php artisan serve --host=0.0.0.0 --port=8000
```

Para produção também é preciso: cron do `schedule:run` (alerta diário), extensão/binário do Tesseract (OCR do assistente), gateway OpenWA acessível (pasta `web/services/openwa/`, ignorada no git) e SMTP configurado pela conta de desenvolvedor.
