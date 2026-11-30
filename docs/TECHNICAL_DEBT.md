# Dívida Técnica, Problemas e Melhorias

> Itens encontrados na análise de 30/11/2026. Nenhum foi corrigido. Prioridade pensada para o contexto do projeto (manutenção, ~30 usuários, hospedagem simples): **Alta** = segurança ou perda/corrupção de dados; **Média** = comportamento incorreto ou divergente; **Baixa** = limpeza e manutenção.

## 1. Segurança

| ID | Prioridade | Problema | Onde | Sugestão |
|---|---|---|---|---|
| SEC-01 | Alta | Tela de login do app tem seletor "Login Rápido (Dev)", **pré-preenche a senha padrão de desenvolvimento** e mostra essa senha como dica, também em release. O seeder usa a mesma senha fraca para todas as contas de exemplo | [`LoginScreen.tsx`](../mobile/src/screens/auth/LoginScreen.tsx), [`AccountabilitySeeder`](../web/database/seeders/AccountabilitySeeder.php) | Remover seletor e senha padrão do build; garantir que contas de produção não usem a senha do seeder |
| SEC-02 | Alta | APK release assinado com `debug.keystore` | `mobile/android/app/build.gradle` | Chave de release própria (fora do git) |
| SEC-03 | Alta | App usa HTTP por padrão (IP local) com `usesCleartextTraffic=true`; token e documentos trafegam sem criptografia se usado fora da rede local | [`api.ts`](../mobile/src/api.ts), AndroidManifest | HTTPS em produção; desligar cleartext |
| SEC-04 | Média | Logout do app não revoga o token (`/api/mobile/logout` não é chamado) | [`App.tsx`](../mobile/App.tsx) | Chamar `/logout` antes de limpar a sessão |
| SEC-05 | Média | Troca e redefinição de senha não revogam tokens do app já emitidos (válidos por 7 dias) | `ProfileService`, `PasswordResetService`, `MobileTokenService` | Guardar tokens por usuário para revogar todos |
| SEC-06 | Média | Token na query string (`?token=`) do preview; PDF/ZIP abertos no navegador externo levam o token na URL (histórico, logs de acesso) | `AccountabilityItemScreen.tsx`, `MobileTokenAuth` | Baixar com cabeçalho e abrir o arquivo local, ou URL assinada de curta duração |
| SEC-07 | Média | Token em AsyncStorage (sem criptografia) e `allowBackup=true` | `api.ts`, AndroidManifest | `expo-secure-store`; desabilitar backup |
| SEC-08 | Média | Senha SMTP, API key do OpenWA e chaves de IA em texto puro (banco e `storage/app/ollama_config.json`) | `config_smtp`, `config_whatsapp`, `OllamaService` | Criptografar com `Crypt`/casts `encrypted` |
| SEC-09 | Média | Web: perfil fica na sessão; rebaixar um admin não tira o acesso dele até sair | `EnsureAdmin`, `AuthController` | Recarregar o usuário por requisição ou invalidar sessões ao mudar perfil |
| SEC-10 | Baixa | `/api/mobile/avatar/{id}` é público (enumeração de fotos por id) | `api.php` | Exigir token ou URL assinada |
| SEC-11 | Baixa | Respostas 500 com `$e->getMessage()` (detalhes internos ao usuário) | `MobileApiController`, `AccountabilityController`, `UsersController` | Mensagem genérica + `report($e)` |
| SEC-12 | Baixa | Permissões Android não usadas (`RECORD_AUDIO`, `SYSTEM_ALERT_WINDOW`) | AndroidManifest | `android.blockedPermissions` no `app.json` |
| SEC-13 | Baixa | Fila de cobranças WhatsApp no AsyncStorage não é por usuário nem limpa no logout | `api.ts` (`@prestacao_wa_retry_queue`) | Chave por usuário; limpar no logout |

## 2. Regras de negócio e integridade

| ID | Prioridade | Problema | Onde | Sugestão |
|---|---|---|---|---|
| BUS-01 | Alta | `submitItem` (web) não valida prestação existente, pausa, finalização, item habilitado nem status `confirmado` → pode reverter item confirmado para `enviado` | [`AccountabilityController::submitItem`](../web/app/Http/Controllers/AccountabilityController.php) | Reaproveitar `AccountabilitySubmissionService` / checagens de `AttachmentService` |
| BUS-02 | Média | Upload aceito em prestação pausada ou finalizada (web e API); a fila offline pode entregar depois da pausa | `AttachmentService::assertCanUpload` | Checar `is_paused`/`isFinalized` para não-admin |
| BUS-03 | Média | Cobrança WhatsApp com OpenWA desativado: servidor responde 200 sem enviar; app enfileira e reenvia a cada 45 s **sem limite**, e cada tentativa grava um registro de auditoria | `remindWhatsapp`, `useWaRetryQueue` | Responder código distinto quando inativo; limitar tentativas; não registrar auditoria quando não enviado |
| BUS-04 | Média | Status `concluida` no formulário finaliza a prestação mesmo com itens pendentes (vai para o histórico) | `Accountability::isFinalized`, `create.blade.php` | Decidir a semântica e documentar ao admin |
| BUS-05 | Média | Envio de prestação tem pré-condições diferentes no web (parcial) e no app (todos os itens) | `submitAccountability` (web/API) | Unificar no service |
| BUS-06 | Média | Duplicar: web cria pausada e sem prazo; app cria ativa | `duplicate` x `NewAccountabilityModal` | Expor `duplicate` na API |
| BUS-07 | Média | Exclusão de prestação é lógica e mantém arquivos; não há rotina de limpeza | `AccountabilityController::delete` | Política de retenção |
| BUS-08 | Baixa | Pré-visualização/download de anexo verifica só o item, não a prestação | `AttachmentService::findViewable` | Verificar pausa/visibilidade |
| BUS-09 | Baixa | Sem índice único em `(accountability_id, item_number)` de status e permissões | migrações | Índice único |
| BUS-10 | Baixa | Sem chaves estrangeiras; exclusão de usuário deixa anexos/históricos órfãos | migrações | FKs ou checagens |

## 3. Mobile

| ID | Prioridade | Problema | Onde |
|---|---|---|---|
| MOB-01 | Alta | URL da API fixa em código; `getApiUrl()` troca a URL salva (inclusive a HTTPS de produção) pelo IP local; não há tela para configurar — README diz o contrário | `api.ts`, [`README.md`](../README.md) |
| MOB-02 | Média | Sem tratamento global de 401: sessão expirada mostra só alertas de erro | `useScreenData.ts` |
| MOB-03 | Média | Botão voltar do Android fecha o app (sem `BackHandler`) | `App.tsx` |
| MOB-04 | Média | Chamada a endpoint inexistente `/api/mobile/spreadsheet` (`apiGetSpreadsheetSummary`, sem uso) e `apiGetSettingsSummary` sem tela | `api.ts` |
| MOB-05 | Média | Pasta `android/` fora do git: customizações nativas não versionadas; build depende de `prebuild` | `mobile/.gitignore` |
| MOB-06 | Baixa | Dois estilos de tratamento de erro em `api.ts` (com e sem `ApiError`) | `api.ts` |
| MOB-07 | Baixa | `apiGetNotifications` devolve "ativo, sem itens" em qualquer erro HTTP (esconde 401) | `api.ts` |
| MOB-08 | Baixa | Lista dos 24 itens duplicada no app | `constants/checklist.ts` |
| MOB-09 | Baixa | Botão "WhatsApp do celular" implementado e não exibido; campos `admin_wa_links`/`admin_contacts` ignorados | `WhatsappReminderModal.tsx` |
| MOB-10 | Baixa | `formatBRL` sem uso; `AGENTS.md` manda usar Expo Router, que o projeto não usa | `utils/format.ts`, `AGENTS.md` |
| MOB-11 | Baixa | Sem testes automatizados e sem script de typecheck | `package.json` |
| MOB-12 | Baixa | Telas de admin sem cache offline; cada erro gera `Alert` | `useScreenData.ts` |
| MOB-13 | Baixa | Filas só andam com o app aberto (sem tarefa em segundo plano) | `useUploadQueue.ts` |

## 4. Backend e web

| ID | Prioridade | Problema | Onde |
|---|---|---|---|
| WEB-01 | Média | Tokens do app guardados no cache: `php artisan cache:clear` desconecta todos os usuários do app | `MobileTokenService` |
| WEB-02 | Média | `env()` chamado fora de `config/` (IA) quebra com `config:cache` | `GeminiSummaryService`, `SpreadsheetAiExtractorService`, `ExtractiveAssistantService` |
| WEB-03 | Média | Duas fontes de configuração de IA (`.env` e JSON) que não conversam | `GeminiSummaryService` x `OllamaService` |
| WEB-04 | Baixa | Análise por IA desativada com código morto após `return` | `analyzeAttachment`, `analyzeAll` |
| WEB-05 | Baixa | `SpreadsheetAiExtractorService` e `MobileApiController::spreadsheetSummary` sem uso; planilha sem fluxo de criação | Services, controller |
| WEB-06 | Baixa | Rota `POST /users/{id}/role` sem uso; `welcome.blade.php` sem uso aponta para `/dashboard` inexistente | `web.php`, views |
| WEB-07 | Baixa | Controllers grandes com regra inline (`AccountabilityController`, `MobileApiController` ~1100 linhas) e checagens de admin dentro dos métodos | Controllers |
| WEB-08 | Baixa | Views enormes com PHP/CSS/JS inline e helpers do CodeIgniter; Tailwind/Vite configurado e não usado | `resources/views` |
| WEB-09 | Baixa | Dependência de CDNs para ícones, alertas e geração de PDF | Views |
| WEB-10 | Baixa | Muitos `catch (Throwable)` silenciosos (falhas de notificação/histórico não aparecem nos logs) | Models, controllers |
| WEB-11 | Baixa | `README.md` de `web/` é o padrão do Laravel; `.env.example` mantém `APP_NAME=Laravel`, locale `en` | `web/` |
| WEB-12 | Baixa | Arquivos `.zip` grandes na raiz (`app.zip`, `database.zip`, `web_sem_vendor.zip`, `web/vendor.zip`), ignorados pelo git mas no disco | raiz |

## 5. Funcionalidades parcialmente implementadas

| Funcionalidade | Situação |
|---|---|
| Análise de documentos por IA (individual e em lote) | Endpoints retornam 503; relatório mostra extrações antigas |
| Planilha de lançamentos (receitas/aportes/despesas) | Tabela, somatórios e limpeza existem; criação só pelo seeder |
| Resumo de configurações no app (`settings-summary`) | Endpoint pronto, sem tela |
| Cobrança pelo WhatsApp do próprio celular (app) | Código pronto, sem botão |
| Gestão de usuários no app | Só listar/editar (sem criar/excluir) |
| Modo offline do app | Só lista/detalhe e upload; demais telas exigem conexão |
| Notificações no app | Só *polling* com app aberto; sem push |
| iOS | Sem configuração nem build |

## 6. Pontos que precisam de investigação

1. Qual URL o app instalado nos aparelhos usa hoje (o código força um IP local) e se há build de produção diferente do repositório.
2. Se o servidor de produção roda `php artisan config:cache` (afeta a IA) e se o cron do `schedule:run` está ativo (alerta diário).
3. Se o OpenWA está ativo em produção; se não, o tamanho atual da tabela `public_accountability_history` (efeito do BUS-03).
4. Se existem contas reais com a senha padrão do seeder.
5. Se a pasta `mobile/android/` local tem alterações manuais além do que o `prebuild` gera.
6. Se `public_html/` corresponde à raiz do domínio na hospedagem e se `storage/` está fora do acesso público.
7. Uso real do status `em_analise` (não tem efeito em nenhuma regra encontrada).
