# Aplicativo Mobile (React Native / Expo)

> Documentação técnica do aplicativo localizado em [`mobile/`](../mobile/). Descreve o comportamento **encontrado no código** (análise de 30/11/2026, commit `90ca677`). Navegação e telas: [MOBILE_ROUTES.md](MOBILE_ROUTES.md). Chamadas à API: [MOBILE_INTEGRATIONS.md](MOBILE_INTEGRATIONS.md). Build: [MOBILE_BUILD.md](MOBILE_BUILD.md).

## 1. Visão geral

App do "Sistema de Prestação de Contas" do Município de Arabutã. Ele dá acesso aos dois perfis de negócio:

- **Usuário comum**: vê as prestações em aberto em que tem itens liberados, anexa documentos (câmera, galeria, PDF/ZIP), inclusive sem internet (fila offline), e confirma o envio para avaliação.
- **Administrador**: além do acima, cria prestações, avalia itens (confirmar/rejeitar), vê a fila "Para Avaliar", as pendências por pessoa, os históricos anual e de auditoria, edita usuários e permissões, cobra usuários pelo WhatsApp e recebe notificações (sininho).
- **Conta de desenvolvedor**: no app, só vê o próprio perfil e um atalho para o painel web de logs.

Todo o dado vem da API REST `/api/mobile/*` do backend Laravel ([`web/routes/api.php`](../web/routes/api.php)).

## 2. Estrutura de diretórios

```
mobile/
├── App.tsx                      # Raiz: sessão, "roteador" por estado, cabeçalho e rodapé
├── index.ts                     # registerRootComponent(App)
├── app.json                     # Configuração Expo (nome, ícones, package Android)
├── package.json / package-lock.json
├── tsconfig.json                # extends expo/tsconfig.base, strict
├── eslint.config.js             # eslint-config-expo (flat)
├── AGENTS.md                    # Instruções para agentes de IA (genéricas do template Expo)
├── assets/                      # Ícones, splash, logos (brand-shield, sistema-logo)
├── android/                     # Projeto nativo gerado (prebuild) — IGNORADO no git
└── src/
    ├── api.ts                   # Cliente HTTP único + tipos + sessão + fila WhatsApp
    ├── components/              # Componentes de UI reutilizáveis (9 arquivos)
    ├── constants/checklist.ts   # Os 24 itens do checklist (cópia do backend)
    ├── hooks/                   # 4 hooks personalizados
    ├── navigation/types.ts      # Tipos de "rotas" (strings) e telas do usuário comum
    ├── offline/                 # Cache de telas e fila de anexos em arquivos
    ├── screens/                 # Telas (auth/, accountability/, admin/ + 2 na raiz)
    ├── theme/                   # Cores e StyleSheet global (styles.ts, ~1050 linhas)
    └── utils/                   # Formatação e seletor de imagem
```

## 3. Versões e bibliotecas

| Item | Versão (package.json) | Observação |
|---|---|---|
| Expo SDK | `~58.0.26` | Instalado: 58.0.26 |
| React Native | `0.88.1` | Nova arquitetura habilitada (`newArchEnabled=true`), Hermes |
| React / React DOM | `19.3.0` | |
| TypeScript | `~6.0.3` | `strict: true` |
| `@react-native-async-storage/async-storage` | `2.2.0` | Sessão (token/usuário), URL da API, fila WhatsApp |
| `expo-file-system` | `~58.0.15` | API nova (`File`, `Directory`, `Paths`) — cache offline e fila de anexos |
| `expo-image-picker` | `~58.0.10` | Câmera e galeria |
| `expo-document-picker` | `~58.0.5` | PDF, JPG, PNG, ZIP |
| `expo-status-bar` | `~58.0.5` | |
| `@expo/vector-icons` | `^15.0.2` | FontAwesome5 |
| `react-native-web` | `^0.21.4` | Permite `expo start --web` (recursos offline desligados na web) |
| ESLint / eslint-config-expo | `^9` / `~58.0.4` | `npm run lint` |

**Não utilizadas** (vale registrar porque o `AGENTS.md` sugere o contrário): Expo Router, React Navigation, Redux/Zustand, Context API, `expo-secure-store`, `@react-native-community/netinfo`, `expo-notifications`, `expo-location`. Não há testes automatizados no mobile.

## 4. Arquitetura adotada

Arquitetura simples em camadas, sem biblioteca de navegação nem store global:

```mermaid
flowchart TD
    App["App.tsx<br/>estado global + roteamento por useState"]
    Auth["screens/auth/AuthFlow<br/>(home → login ⇄ esqueci senha)"]
    Screens["screens/*<br/>telas de negócio"]
    Comp["components/*<br/>UI reutilizável"]
    Hooks["hooks/*<br/>useScreenData, useUploadQueue,<br/>useWaRetryQueue, useAdminNotifications"]
    Offline["offline/*<br/>screenCache, uploadQueue, fileStore"]
    Api["src/api.ts<br/>fetch / XMLHttpRequest"]
    AS[("AsyncStorage")]
    FS[("Arquivos privados<br/>Paths.document")]
    BE["Backend Laravel<br/>/api/mobile/*"]

    App --> Auth
    App --> Screens
    App --> Hooks
    Screens --> Comp
    Screens --> Hooks
    Screens --> Api
    Hooks --> Api
    Hooks --> Offline
    Offline --> Api
    Offline --> FS
    Api --> AS
    Api --> BE
```

- **Estado**: todo em `useState` dentro de `App.tsx` (token, usuário, tela atual, detalhe aberto, ano do histórico, modal de notificações) e repassado por *props* (prop drilling). Não existem Contexts nem stores.
- **Roteamento**: uma variável `screen: AppScreen` + renderização condicional (ver [MOBILE_ROUTES.md](MOBILE_ROUTES.md)).
- **Camada de dados**: `src/api.ts` concentra todas as chamadas, os tipos de resposta e o acesso ao AsyncStorage.
- **Offline**: `src/offline/` grava JSON e cópias de arquivos na pasta privada do app.

## 5. Gerenciamento de sessão e autenticação

| Aspecto | Comportamento encontrado | Arquivo |
|---|---|---|
| Login | `POST /api/mobile/login` com `{email, password}`. Resposta `{token, user}` | [`src/api.ts`](../mobile/src/api.ts) `apiLogin` |
| Token | Opaco (64 hex), emitido por `MobileTokenService`, válido **7 dias** no cache do Laravel (só o hash SHA-256 fica salvo no servidor) | [`web/app/Services/MobileTokenService.php`](../web/app/Services/MobileTokenService.php) |
| Envio | Cabeçalho `Authorization: Bearer <token>`; na pré-visualização de anexos vai também como `?token=` | `api.ts`, `AccountabilityItemScreen.tsx` |
| Persistência | `@prestacao_token` e `@prestacao_user` no AsyncStorage (texto puro) | `api.ts` |
| Restauração | No boot, `getStoredSession()` → define a tela inicial → `GET /me` em segundo plano atualiza o usuário (ex.: conta que virou desenvolvedor) | [`App.tsx`](../mobile/App.tsx) |
| Tela inicial | Desenvolvedor → perfil; admin → `menu`; usuário → `accountabilities` | `homeScreenFor()` |
| Logout | Avisa se há anexos na fila (manter/descartar), limpa o cache de telas e remove token/usuário do AsyncStorage. **Não chama** `POST /api/mobile/logout` (o token continua válido no servidor) | `App.tsx` `handleLogout/doLogout` |
| Expiração | Não há tratamento global de HTTP 401: as telas exibem o alerta "Não autenticado." e o usuário precisa sair e entrar. Só a fila de anexos reconhece 401 (`authExpired`) | `useScreenData.ts`, `uploadQueue.ts` |
| Perfil | `role` (`admin`/`user`) e `is_developer` vêm do servidor; o app calcula `isAdmin = role === 'admin' && !is_developer` | `App.tsx` |

## 6. Armazenamento local e persistência

| Onde | Chave / caminho | Conteúdo | Limpo no logout? |
|---|---|---|---|
| AsyncStorage | `@prestacao_token` | Token Bearer | Sim |
| AsyncStorage | `@prestacao_user` | JSON do usuário (id, nome, e-mail, WhatsApp, role, is_developer, avatar_url) | Sim |
| AsyncStorage | `@prestacao_api_url` | URL base da API | Não |
| AsyncStorage | `@prestacao_wa_retry_queue` | Fila de cobranças de WhatsApp não entregues (global, não separada por usuário) | **Não** |
| Arquivos (`Paths.document/offline-cache/`) | `u<userId>_list.json`, `u<userId>_detail_<id>.json` | Última resposta da lista e de cada detalhe de prestação, com `savedAt` | Sim (todos os usuários) |
| Arquivos (`Paths.document/upload-queue/`) | `<id>.json` + `<id>.<ext>` | Metadados e cópia do arquivo de cada anexo pendente | Só se o usuário escolher "Descartar e sair" |

Na web (`Platform.OS === 'web'`) a pasta privada não existe: `OFFLINE_SUPPORTED = false`, então cache e fila de anexos ficam desligados.

## 7. Componentes, hooks e módulos

Ver detalhamento item a item em [MOBILE_ROUTES.md §5](MOBILE_ROUTES.md#5-componentes-hooks-e-módulos-auxiliares).

## 8. Funcionalidades que dependem do dispositivo

| Recurso | Implementado? | Como funciona | Arquivo |
|---|---|---|---|
| Câmera | Sim | `ImagePicker.requestCameraPermissionsAsync` + `launchCameraAsync` (qualidade 0,72). Usada para anexos e foto de perfil (perfil com corte 1:1) | [`utils/pickImage.ts`](../mobile/src/utils/pickImage.ts) |
| Galeria | Sim | `requestMediaLibraryPermissionsAsync` + `launchImageLibraryAsync` (somente imagens) | idem |
| Seletor de arquivos | Sim | `DocumentPicker.getDocumentAsync` com PDF, JPEG, PNG e ZIP, `copyToCacheDirectory: true` | `AccountabilityItemScreen.tsx` |
| Upload de imagens/arquivos | Sim | `multipart/form-data`; no Android/iOS via `XMLHttpRequest` (o `fetch` do Expo 58 rejeita `{uri,name,type}`), timeout 60 s; na web via `fetch` + `Blob` | `api.ts` `uploadMultipart` |
| Permissões do SO | Parcial | Pedidas sob demanda (câmera, galeria). Manifest declara também `RECORD_AUDIO`, `SYSTEM_ALERT_WINDOW`, `VIBRATE`, que o código não usa | `android/app/src/main/AndroidManifest.xml` |
| Notificações push | **Não** | O "sininho" do admin é *polling* HTTP a cada 30 s enquanto o app está aberto; não há push nem notificação local | `hooks/useAdminNotifications.ts` |
| Geolocalização | Não | — | — |
| Detecção de conectividade | Indireta | Não usa NetInfo; "offline" é inferido quando o `fetch` lança erro de rede (`ApiError.network` ou `TypeError`) | `api.ts` `isNetworkError` |
| Modo offline (leitura) | Parcial | Somente lista de prestações e detalhe de prestação têm cache (`loadWithCache`). Telas de admin (fila, pendências, históricos, usuários) não funcionam offline | `offline/screenCache.ts` |
| Fila de requisições (anexos) | Sim | Anexo que falha por rede é copiado para `upload-queue/` e reenviado depois | `offline/uploadQueue.ts` |
| Retry automático (anexos) | Sim | A cada 30 s enquanto houver pendentes e sempre que o app volta ao primeiro plano (`AppState`). Erros 5xx/408/429 tentam de novo; 401 pausa; outros 4xx marcam como `failed` | `hooks/useUploadQueue.ts` |
| Idempotência de upload | Sim | `client_upload_id` (8–64 caracteres) gravado com unicidade no servidor; reenvio devolve `duplicate: true` | `uploadQueue.ts` + `AttachmentService` |
| Fila de cobranças WhatsApp | Sim | Falha ao cobrar via API vai para o AsyncStorage; reenvio automático a cada 45 s (somente admin) | `hooks/useWaRetryQueue.ts` |
| Sincronização em segundo plano | **Não** | Sem background fetch/task: as filas só andam com o app aberto | — |
| Abrir links externos | Sim | `Linking.openURL` para PDFs/ZIPs (navegador), `wa.me` e painel web de logs | várias telas |
| Impressão | Não | (A impressão/PDF consolidado existe só no web) | — |
| Botão "voltar" do Android | Sim | `BackHandler`: item → lista de itens → fecha a prestação; telas internas voltam ao "pai" (menu/configurações); edição de usuário e telas de login tratam o próprio voltar; na tela inicial sai do app | `App.tsx`, `AccountabilityDetailScreen.tsx`, `UsersScreen.tsx`, `AuthFlow.tsx` |

## 9. Segurança mobile

Resumo (detalhes e prioridades em [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md)):

| Tema | Situação | Risco |
|---|---|---|
| Armazenamento do token | AsyncStorage sem criptografia; `android:allowBackup="true"` permite que entre em backups do aparelho | Médio |
| Revogação | Logout não revoga o token no servidor; troca/redefinição de senha não revoga tokens existentes (validade de 7 dias) | Médio |
| Token na URL | Pré-visualização usa `?token=`; para PDF/ZIP a URL é aberta no navegador do sistema (fica no histórico do navegador e nos logs de acesso do servidor) | Médio |
| Transporte | URL padrão em HTTP (IP da rede local) e `usesCleartextTraffic="true"` no Android | Alto se usado fora da rede local |
| Tela de login | Mostra um seletor "Login Rápido (Dev)" e **pré-preenche a senha padrão de desenvolvimento**, com dica visível na tela, também em builds de release. A lista de usuários só aparece se o servidor tiver `QUICK_LOGIN=true` | Alto (engenharia social / contas com senha padrão) |
| Assinatura do APK release | Usa o `debug.keystore` | Alto para distribuição |
| Controle de acesso | Feito no servidor (`auth.mobile`, `auth.mobile:admin`, `mobile.business`, `AttachmentService`, `ItemReviewService`). O app esconde telas de admin para usuário comum, mas a regra real está no backend | Adequado |
| Dados sensíveis em cache | Lista/detalhe de prestações em JSON e cópias de documentos na pasta privada do app; apagados no logout (exceto fila de anexos, se mantida) | Baixo |
| Fila WhatsApp compartilhada | Não é separada por usuário nem limpa no logout: outro admin no mesmo aparelho reenviaria as cobranças com o próprio token | Baixo |
| Mensagens de erro | Algumas respostas 500 do backend incluem `$e->getMessage()`, exibido no app | Baixo |

## 10. Configurações de ambiente

Não há `.env`, `app.config.js`, `EXPO_PUBLIC_*` nem `eas.json`. A URL do servidor é definida em código:

- `DEFAULT_API_URL` em [`src/api.ts`](../mobile/src/api.ts) vem de `EXPO_PUBLIC_API_URL` (no `eas.json`), com padrão `https://prestacao.sidelabs.com.br`.
- `getApiUrl()` lê `@prestacao_api_url`, mas **substitui pelo padrão** se o valor salvo for vazio ou um de vários endereços antigos (inclusive `localhost`, `10.0.2.2` e uma URL HTTPS de produção).
- Não existe campo na interface para alterar a URL (o [`README.md`](../README.md) da raiz ainda diz que ela é informada na tela de login).

Na prática, mudar de servidor exige mudar `EXPO_PUBLIC_API_URL` (e conferir a lista de substituição em `getApiUrl()`) e gerar um novo build. Ver [MOBILE_BUILD.md](MOBILE_BUILD.md).
