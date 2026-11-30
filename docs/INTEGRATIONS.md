# Integrações Externas

> Integrações do backend. A integração do app com o backend está em [MOBILE_INTEGRATIONS.md](MOBILE_INTEGRATIONS.md). Não há credenciais nesta documentação.

## 1. Resumo

| Integração | Finalidade | Onde é configurada | Implementação | Situação |
|---|---|---|---|---|
| **SMTP** | Código de senha, aviso de rejeição, envio da prestação por e-mail | Configurações → SMTP (desenvolvedor) → tabela `config_smtp` | [`SmtpMailService`](../web/app/Services/SmtpMailService.php) (cliente SMTP próprio, sem o Mailer do Laravel) | Ativa quando `status = 1` |
| **OpenWA** (gateway WhatsApp) | Cobranças, alerta de atraso, aviso de rejeição, aviso aos admins, mensagem de teste | Configurações → WhatsApp (desenvolvedor) → `config_whatsapp` | [`OpenWaService`](../web/app/Services/OpenWaService.php) | Ativa quando `status = 1`; precisa de URL, API key e sessão pareada (QR) |
| **WhatsApp `wa.me`** | Link para o admin enviar pelo próprio WhatsApp | — | Montado em `ReviewController` e `MobileApiController` | Sempre disponível |
| **Groq** | Resumo de documentos no assistente; extração (sem uso) | `.env` (`AI_PROVIDER`, `GROQ_API_KEY`, `GROQ_MODEL`) ou `ollama_config.json` | [`GeminiSummaryService`](../web/app/Services/GeminiSummaryService.php), [`OllamaService`](../web/app/Services/OllamaService.php) | Opcional |
| **Google Gemini** (Generative Language / Vertex) | Idem | `.env` (`GEMINI_API_KEY`, `GEMINI_MODEL`) ou JSON | idem | Opcional |
| **OpenRouter** | Análise de anexo | `ollama_config.json` | `OllamaService` | Análise desativada (503) |
| **Ollama** (local) | Análise de anexo com modelo local | `ollama_config.json` (`base_url`, `model`) | `OllamaService` | Análise desativada (503); status exibido nas configurações |
| **Tesseract OCR** (binário local) | OCR de imagens, PDFs digitalizados e ZIPs no assistente | `TESSERACT_PATH` no `.env` ou caminhos padrão do Windows | [`ExtractiveAssistantService`](../web/app/Services/ExtractiveAssistantService.php) + `thiagoalessio/tesseract_ocr` | Opcional; sem ele, só texto nativo de PDF |
| **smalot/pdfparser** | Extrair texto de PDFs | — (biblioteca) | `ExtractiveAssistantService` | Ativa |
| **CDNs** (cdnjs, jsdelivr, unpkg, fonts.bunny.net) | Ícones, alertas, pdf-lib, JSZip no navegador | Views | — | Requer internet no navegador |

## 2. SMTP

- Uma configuração (`SmtpConfig::first()`): host, porta (1–65535), criptografia `STARTTLS|SSL|TLS|NONE`, usuário, senha, remetente, reply-to, autenticação, timeout (5–120 s), verificação de SSL.
- Senha armazenada em texto puro; ao salvar com o campo vazio, mantém a anterior.
- Se não houver configuração ou `status ≠ 1`, `send()` retorna `success=false` com mensagem — os fluxos tratam isso (recuperação de senha responde erro; rejeição segue sem aviso por e-mail).
- O `.env` (`MAIL_*`) **não** é usado pelo sistema.

## 3. OpenWA (WhatsApp)

| Operação | Endpoint OpenWA chamado |
|---|---|
| Saúde | `GET {api_url}/api/health` (ou `/health`) |
| Listar / criar sessão | `GET` e `POST {api_url}/api/sessions` (cabeçalho `X-API-Key`) |
| Iniciar sessão | `POST {api_url}/api/sessions/{id}/start` |
| Status e QR code | `GET {api_url}/api/sessions/{id}` e `GET {api_url}/api/sessions/{id}/qr` |
| Envio de texto | `POST {api_url}/api/sessions/{session_id}/messages/send-text` `{chatId: "55DDDNUMERO@c.us", text}` |

- Padrões: `api_url = http://localhost:2785`, sessão `prestacao-contas`, engine `whatsapp-web.js` (ou `baileys`), DDI `55`, timeout 15 s.
- `sendText` recusa se a integração estiver desativada ou se faltar URL, API key ou sessão.
- O gateway OpenWA é um serviço Node à parte (pasta `web/services/openwa/`, fora do git). Ele usa WhatsApp Web não oficial: a sessão pode cair e precisar de novo pareamento.
- Alertas de atraso guardam o envio diário em `whatsapp_overdue_notifications` para não repetir.

## 4. Inteligência artificial

Há duas configurações paralelas:

| Fonte | Lida por | Campos |
|---|---|---|
| `.env` via `env()` | `GeminiSummaryService` (resumo do assistente, `settings-summary`) | `AI_PROVIDER` (`groq`/`gemini`), `AI_SUMMARY_ENABLED`, `GROQ_*`, `GEMINI_*`, `AI_TIMEOUT` |
| `storage/app/ollama_config.json` (salvo pela aba IA) com `.env`/`getenv` como padrão | `OllamaService` (análise de anexos e status) | provedor, chaves Gemini/OpenRouter/Groq, modelos, `base_url` e modelo do Ollama, timeout, prompt de sistema |

Observações:

- A aba de IA não altera o que o `GeminiSummaryService` usa (ele só lê o `.env`).
- `env()` fora de arquivos de `config/` retorna `null` quando o Laravel roda com `php artisan config:cache`; nesse cenário a IA do assistente ficaria desligada.
- As chaves no JSON ficam em texto puro no storage.
- Análise de anexos e análise em lote estão **desativadas** no controller (`return` 503 antes do código de análise).
- `ExtractiveAssistantService` funciona sem IA externa (resumo extrativo em PHP); se a IA estiver habilitada, ele também pede um resumo à API.

## 5. Agendamento

`whatsapp:notify-overdue` todos os dias às 08:00 (`routes/console.php`). Depende do cron do servidor executar `php artisan schedule:run` a cada minuto. Também pode ser disparado manualmente em Configurações → WhatsApp (desenvolvedor) ou por linha de comando com `--dry-run`.

## 6. Dependências de rede

| De | Para | Protocolo |
|---|---|---|
| App mobile | Backend Laravel | HTTP(S) |
| Navegador | Backend Laravel + CDNs | HTTPS |
| Backend | SMTP | SMTP/TLS |
| Backend | OpenWA | HTTP (local por padrão) |
| OpenWA | WhatsApp Web | HTTPS/WebSocket |
| Backend | Groq / Gemini / OpenRouter | HTTPS |
| Backend | Ollama | HTTP local |
