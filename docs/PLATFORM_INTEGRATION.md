# Integração entre Web, Backend e Mobile

> Visão do sistema como ecossistema. O backend Laravel é o único dono dos dados; o portal web e o app são dois clientes com canais de autenticação diferentes, que compartilham as regras por meio dos services.

## 1. Arquitetura de comunicação

```mermaid
flowchart LR
    subgraph Clientes
        WEB["Portal Web<br/>(navegador)<br/>Blade + JS inline"]
        APP["App React Native<br/>(Expo SDK 58)<br/>Android"]
    end

    subgraph Servidor["Servidor (Laravel 12 / PHP 8.2) — public_html/"]
        WR["routes/web.php<br/>sessão + CSRF"]
        AR["routes/api.php<br/>/api/mobile + token Bearer"]
        CT["Controllers<br/>11 web + MobileApiController"]
        SV["Services compartilhados<br/>Listing, Attachment, Submission,<br/>ItemReview, PendingByUser, Profile,<br/>PasswordReset, RejectionNotifier"]
        SCH["Agendador<br/>whatsapp:notify-overdue 08:00"]
        FS[("storage/app<br/>anexos, avatares, branding,<br/>ollama_config.json")]
    end

    DB[("MySQL<br/>14 tabelas de negócio<br/>+ sessions/cache/jobs<br/>(tokens do app no cache)")]

    subgraph Externos
        SMTP["Servidor SMTP"]
        OWA["OpenWA<br/>(gateway Node)"] --> WAW["WhatsApp Web"]
        AI["Groq / Gemini /<br/>OpenRouter"]
        OLL["Ollama local"]
        TES["Tesseract OCR"]
        CDN["CDNs<br/>FontAwesome, SweetAlert2,<br/>pdf-lib, JSZip"]
    end

    WEB -- "HTML / form POST / fetch" --> WR
    WEB -- "assets JS/CSS" --> CDN
    APP -- "JSON + multipart<br/>Authorization: Bearer" --> AR
    APP -. "wa.me / navegador" .-> WAW
    WEB -. "wa.me" .-> WAW
    WR --> CT
    AR --> CT
    CT --> SV
    SV --> DB
    SV --> FS
    SCH --> SV
    SV --> SMTP
    SV --> OWA
    CT --> AI
    CT --> OLL
    CT --> TES
```

## 2. Funcionalidades por plataforma

### 2.1 Compartilhadas (mesma regra no servidor)

| Funcionalidade | Service comum |
|---|---|
| Login, recuperação de senha por código | `PasswordResetService` (login: lógica duplicada em cada controller) |
| Lista de prestações em aberto com progresso | `AccountabilityListingService` |
| Anexar, visualizar e excluir anexos | `AttachmentService` |
| Enviar prestação para avaliação | `AccountabilitySubmissionService` (pré-condições diferentes; ver §3) |
| Confirmar/rejeitar item, confirmar enviados, fila "Para avaliar" | `ItemReviewService` + `RejectionNotifier` |
| Pendências por pessoa | `PendingByUserService` + `ReviewController::reminderText` |
| Histórico anual | `Accountability::isFinalized` + `AnnualHistoryController::resolveRecordYear` |
| Auditoria | `AccountabilityHistory` |
| Usuários: editar dados, perfil e itens permitidos | Lógica duplicada em `UsersController` e `MobileApiController` |
| Meu perfil e foto | `ProfileService` |
| Notificações do admin | `AdminNotification` (controllers duplicados) |
| Criar prestação | Lógica duplicada (validações diferentes) |

### 2.2 Exclusivas do web

Editar, pausar/reativar e excluir prestação; duplicar como cópia pausada; envio item a item; upload de vários arquivos por vez; download de anexo; relatório com extrações de IA; PDF consolidado com capa; envio da prestação por e-mail; assistente documental (OCR/IA); criar e excluir usuários; configurações gerais e de capa; configurações técnicas (SMTP, WhatsApp, IA) e logs (desenvolvedor); KPIs financeiros do histórico anual.

### 2.3 Exclusivas do mobile

Captura pela câmera; modo offline (cache de lista/detalhe e fila de anexos com idempotência via `client_upload_id`); cobrança por WhatsApp enviada pelo servidor (OpenWA) com fila de reenvio; aviso aos admins por WhatsApp ao confirmar envio; abertura direta de um item a partir da fila/pendências/notificação.

## 3. Divergências entre plataformas

| Tema | Web | Mobile | Impacto |
|---|---|---|---|
| Enviar prestação | Basta 1 item com anexo; envia os que têm anexo | Exige anexo em todos os itens do usuário | Mesmo usuário tem regras diferentes conforme o canal |
| Enviar item isolado | Existe (sem validações completas — BUS-01) | Não existe | |
| Detalhe de prestação já enviada (usuário) | Abre, com itens enviados ocultos | 403 | |
| Duplicar | Cópia pausada, sem prazo | Cópia ativa, com prazo escolhido | Usuários veem a cópia no app antes do ajuste |
| Criar prestação sem itens | Erro | Cria com os 24 itens | |
| Status ao criar | Obrigatório | Opcional (`aberta`) | |
| Cobrança | Link `wa.me`, sem auditoria | OpenWA + auditoria; fallback `wa.me` | Histórico só mostra as cobranças do app |
| Notificar admins no envio | Só sininho | Sininho + WhatsApp (opcional) | |
| Auditoria | 100 registros com título | 40 sem título | |
| Histórico anual | KPIs, receitas/despesas, progresso | Título e prazo | |
| Mudança de perfil | Vale no próximo login | Vale na próxima requisição | |
| Sessão | 120 min de inatividade | Token de 7 dias, sem renovação | Ao expirar, app não volta ao login sozinho |
| Logout | Invalida sessão | Não revoga token | |
| Recuperação de senha | Código validado uma vez; 10 min para nova senha | Código revalidado no fim (precisa estar nos 90 s) | |
| Foto de perfil de terceiros | Exige login | Pública | |
| Motivos de rejeição | 6 do servidor | 6 do servidor (4 de reserva local) | |
| Checklist de 24 itens | Do servidor | Cópia local na criação | Risco de divergir |
| Conta de desenvolvedor | Logs e configurações técnicas | Só perfil + link para o web | |

## 4. Fluxos que envolvem as duas plataformas

1. **Admin cria no web, usuário anexa no app**: a lista do app reflete a prestação na próxima atualização (sem push).
2. **Usuário envia no app, admin avalia no web**: o sininho do web mostra a notificação; a fila `/review` lista o item.
3. **Admin rejeita no app, usuário corrige no web**: aviso por e-mail/WhatsApp; a prestação volta a aparecer para o usuário.
4. **Admin pausa no web enquanto o usuário está offline no app**: o detalhe em cache continua aberto no aparelho e os anexos da fila são **aceitos** ao reconectar (BUS-02).
5. **Admin troca a senha de um usuário no web**: o app do usuário continua autenticado até o token expirar (SEC-05).
6. **Desenvolvedor configura SMTP/OpenWA no web**: habilita recuperação de senha e avisos para os dois clientes.

## 5. Dependências compartilhadas

| Dependência | Web | Mobile |
|---|---|---|
| Banco MySQL e `storage/app` | Direto | Via API |
| SMTP (senha, rejeição) | ✓ | ✓ |
| OpenWA (rejeição, atraso, cobranças) | ✓ | ✓ (cobrança e aviso a admins só pelo app) |
| IA / OCR | ✓ | — |
| Tabela `cache` (tokens) | — | ✓ |
| CDNs | ✓ | — |

## 6. Recomendações de alinhamento

1. Levar as regras de criação, duplicação, envio e cobrança para services únicos e chamá-los dos dois controllers.
2. Expor na API: `duplicate`, revogação de token no logout e (se desejado) cobrança via `wa.me` com auditoria também no web.
3. Fazer o app tratar 401 de forma global e obter a lista de itens do servidor.
4. Documentar ao admin quais ações só existem no web.
