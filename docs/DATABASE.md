# Banco de Dados

> Fonte: [`web/database/migrations/`](../web/database/migrations/) (14 migrações) e [`web/app/Models/`](../web/app/Models/) (13 models). O banco de produção é MySQL (README); o `.env.example` e os testes usam SQLite.

## 1. Visão geral

**20 tabelas**: 14 da aplicação + 6 de infraestrutura do Laravel.

Características gerais:

- **Sem chaves estrangeiras** declaradas: os relacionamentos existem só por convenção de colunas (`*_id`) e são resolvidos em PHP. Os models não definem relações Eloquent (`hasMany`, `belongsTo`).
- Várias migrações são **idempotentes** (`Schema::hasTable` / `hasColumn`), porque as tabelas principais vieram de um sistema anterior (prefixo `public_accountability*`, padrão CodeIgniter).
- Timestamps são gravados manualmente em várias tabelas (`$timestamps = false` + `created_at` preenchido no código).
- Os 24 itens do checklist **não estão no banco**: são uma lista fixa em `Accountability::getItems()`.

## 2. Diagrama entidade-relacionamento

```mermaid
erDiagram
    users ||--o{ user_accountability_permissions : "itens permitidos"
    users ||--o{ public_accountability_attachments : "envia"
    users ||--o{ public_accountability_history : "executa"
    users ||--o{ admin_notifications : "recebe"
    users ||--o{ password_reset_tokens : "solicita"
    users ||--o{ whatsapp_overdue_notifications : "é avisado"
    public_accountability ||--o{ public_accountability_attachments : "possui"
    public_accountability ||--o{ public_accountability_item_statuses : "status por item"
    public_accountability ||--o{ public_accountability_history : "auditoria"
    public_accountability ||--o{ accountability_spreadsheet_entries : "lançamentos"
    public_accountability ||--o{ accountability_attachment_ai_extractions : "extrações"
    public_accountability ||--o{ admin_notifications : "referência"
    public_accountability ||--o{ whatsapp_overdue_notifications : "atraso"
    public_accountability_attachments ||--o| accountability_attachment_ai_extractions : "análise IA"
    public_accountability_attachments ||--o{ accountability_spreadsheet_entries : "origem"

    users {
        int id PK
        string name
        string email UK
        string whatsapp
        string password_hashed
        enum role "admin|user"
        bool is_developer
        bool is_primary_admin
        string avatar
        bool notifications_enabled
    }
    public_accountability {
        int id PK
        string title
        text description
        string status
        bool is_paused
        date deadline
        text enabled_items "JSON [1..24]"
        datetime deleted_at "soft delete"
    }
    public_accountability_attachments {
        int id PK
        int accountability_id
        int item_number
        int user_id
        string client_upload_id UK
        string original_name
        string file_path
        string file_ext
        int file_size
    }
    public_accountability_item_statuses {
        int id PK
        int accountability_id
        int item_number
        string status
        text rejection_reason
        int updated_by
    }
    user_accountability_permissions {
        int id PK
        int user_id
        int item_number
    }
```

## 3. Tabelas da aplicação

### 3.1 `users` — model [`User`](../web/app/Models/User.php)

| Coluna | Tipo | Regras |
|---|---|---|
| `id` | increments | |
| `name` | string(100) | |
| `email` | string(100) **único** | Gravado em minúsculas |
| `whatsapp` | string(30) null | Formato `(49) 99999-9999` (`Phone::format`) |
| `password_hashed` | string(255) | `password_hash()` (bcrypt padrão do PHP) |
| `role` | enum `admin`/`user` | default `user` |
| `is_developer` | bool | Fora do `$fillable`: só o comando `app:developer` altera |
| `is_primary_admin` | bool | Fora do `$fillable`: definido pela migração ou por `User::primaryAdminId()` |
| `avatar` | string(255) null | Caminho relativo a `storage/app` |
| `notifications_enabled` | bool default true | Sininho do admin |
| `created_at`, `updated_at` | datetime | |

Escopos: `businessAdmins()` (admin e não desenvolvedor), `visibleTo($viewerIsDeveloper)` (oculta desenvolvedores).

### 3.2 `public_accountability` — model [`Accountability`](../web/app/Models/Accountability.php) (SoftDeletes)

| Coluna | Tipo | Regras |
|---|---|---|
| `title` | string(100) | 3–100 caracteres |
| `description` | text null | ≤ 5000 |
| `status` | string default `aberta` | `aberta`, `em_analise`, `concluida`. `completed/finalizado(a)/concluido(a)` marcam como finalizada |
| `is_paused` | bool | Pausada = invisível para usuários comuns |
| `deadline` | date null | 2000–2100 |
| `enabled_items` | text (JSON) | Itens habilitados; vazio/inválido = todos os 24 |
| `deleted_at` | datetime | Exclusão lógica |

### 3.3 `public_accountability_attachments` — [`AccountabilityAttachment`](../web/app/Models/AccountabilityAttachment.php)

`accountability_id`, `item_number`, `user_id` (quem enviou), `client_upload_id` (string 64, **único**, só mobile), `original_name`, `file_name` (gerado: `time()_hex.ext`), `file_path` (`uploads/accountability/{id}/item_{n}/...`), `file_ext`, `file_size`, `created_at`. Índice `(accountability_id, item_number)`.

### 3.4 `public_accountability_item_statuses` — [`AccountabilityItemStatus`](../web/app/Models/AccountabilityItemStatus.php)

Uma linha por (prestação, item), criada sob demanda com `updateOrCreate`. `status` ∈ `pendente`, `enviado`, `confirmado`, `rejeitado`, `prazo_vencido`. `rejection_reason` só é mantido quando `rejeitado`. `updated_by`, `updated_at`. Sem índice único (a unicidade depende do `updateOrCreate`).

### 3.5 `user_accountability_permissions` — [`UserAccountabilityPermission`](../web/app/Models/UserAccountabilityPermission.php)

`user_id`, `item_number` (1–24), `created_at`. Permissão é **por item do checklist, global** (vale para todas as prestações). `syncUserPermissions` apaga e recria.

### 3.6 `public_accountability_history` — [`AccountabilityHistory`](../web/app/Models/AccountabilityHistory.php) (SoftDeletes)

Trilha de auditoria: `accountability_id` (indexado), `user_id` (`0` = ação automática do sistema, exibida como "Sistema (automático)"), `status` (TEXT, texto livre da ação, até 2000 caracteres), timestamps. `log()` nunca lança exceção, mas reporta a falha no log da aplicação. Registros antigos sem ação (bug do app mobile antigo, corrigido em `6e4f5a0`) foram preenchidos com "Ação não registrada (versão antiga do app mobile)". A cobrança de atraso por WhatsApp (agendada ou manual) também registra aqui, inclusive falhas de envio.

### 3.7 `admin_notifications` — [`AdminNotification`](../web/app/Models/AdminNotification.php)

`user_id` (admin destinatário), `accountability_id`, `actor_name`, `title`, `message`, `is_read`, `created_at`. `notifyAdmins()` cria uma linha por admin de negócio com notificações ativas.

### 3.8 `password_reset_tokens` — [`PasswordResetToken`](../web/app/Models/PasswordResetToken.php)

Estrutura própria (não é a do Laravel): `user_id`, `email`, `token_hash` (SHA-256 do código, único), `expires_at` (+90 s), `used_at`, `created_at`.

### 3.9 Configurações

| Tabela | Model | Conteúdo | Observação |
|---|---|---|---|
| `config_smtp` | [`SmtpConfig`](../web/app/Models/SmtpConfig.php) | Host, porta, criptografia, usuário, **senha em texto puro**, remetente, reply-to, auth, timeout, verificar SSL, `status` | 1 linha (`first()`) |
| `config_whatsapp` | [`WhatsappConfig`](../web/app/Models/WhatsappConfig.php) | URL do OpenWA, **api_key em texto puro**, sessão, engine, DDI, timeout, webhook, `status` | 1 linha |
| `general_settings` | [`GeneralSettings`](../web/app/Models/GeneralSettings.php) | Nome do app, órgão, CNPJ, logo, opções da capa do PDF (cores, textos, arte) | 1 linha; cache estático por requisição |

A configuração de IA **não está no banco**: fica em `storage/app/ollama_config.json` (inclui chaves de API) ou no `.env`.

### 3.10 IA, planilha e WhatsApp

| Tabela | Model | Uso atual |
|---|---|---|
| `accountability_attachment_ai_extractions` | [`AccountabilityAttachmentAi`](../web/app/Models/AccountabilityAttachmentAi.php) | Dados extraídos por IA por anexo (tipo, número, emitente, CNPJ/CPF, valor…). Lida no relatório; **gravação desativada** (endpoints de análise retornam 503) |
| `accountability_spreadsheet_entries` | [`AccountabilitySpreadsheetEntry`](../web/app/Models/AccountabilitySpreadsheetEntry.php) | Lançamentos receita/aporte/despesa. Lidos no histórico anual; apagados na rejeição/exclusão de anexo. **Nenhum fluxo da aplicação cria lançamentos** (só o seeder de exemplo; `SpreadsheetAiExtractorService` não é chamado; existe `ClearSpreadsheetsSeeder`) |
| `whatsapp_overdue_notifications` | — (query builder no service) | Registro de alertas de atraso enviados por dia, para não repetir. Índice `idx_wa_overdue_dedup` |

## 4. Tabelas de infraestrutura

| Tabela | Uso |
|---|---|
| `sessions` | Sessões web (`SESSION_DRIVER=database`, 120 min) |
| `cache`, `cache_locks` | Cache (`CACHE_STORE=database`). **Guarda os tokens do app mobile** (`mobile_token_<sha256>`) e contadores de tentativa |
| `jobs`, `job_batches`, `failed_jobs` | Fila (`QUEUE_CONNECTION=database`). Nenhum Job é definido no código |

## 5. Armazenamento de arquivos (fora do banco)

| Caminho (em `web/storage/app/`) | Conteúdo |
|---|---|
| `uploads/accountability/{id}/item_{n}/` | Anexos das prestações |
| `uploads/avatars/` | Fotos de perfil |
| `uploads/branding/` | Logo e arte da capa do PDF |
| `ollama_config.json` | Configuração e chaves de IA |
| `ocr_cache/`, `ai_cache/`, `tessdata/` | Cache do OCR/IA e dados do Tesseract (ignorados no git) |

A exclusão de prestação é lógica: os arquivos permanecem no disco.

## 6. Seeders

| Seeder | Função |
|---|---|
| [`DatabaseSeeder`](../web/database/seeders/DatabaseSeeder.php) | Ponto de entrada |
| [`AccountabilitySeeder`](../web/database/seeders/AccountabilitySeeder.php) | Cria 1 admin e 4 usuários de exemplo com permissões por item (todos com a mesma **senha padrão fraca**), as configurações gerais, prestações de exemplo com histórico e lançamentos de planilha |
| [`ClearSpreadsheetsSeeder`](../web/database/seeders/ClearSpreadsheetsSeeder.php) | Limpa lançamentos da planilha |
