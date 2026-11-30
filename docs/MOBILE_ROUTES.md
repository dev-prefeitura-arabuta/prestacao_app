# Mobile — Navegação, Telas e Módulos

> Complementa [MOBILE.md](MOBILE.md). Endpoints citados estão detalhados em [MOBILE_INTEGRATIONS.md](MOBILE_INTEGRATIONS.md).

## 1. Modelo de navegação

O app **não usa biblioteca de navegação** (nem Expo Router, nem React Navigation). Não há stack, tab ou drawer navigators, parâmetros de rota tipados, histórico de navegação nem deep links (`app.json` não define `scheme`).

A navegação é feita por estado em [`App.tsx`](../mobile/App.tsx), em quatro níveis de prioridade:

1. `booting` → splash com logo e spinner.
2. Sem `token`/`user` → `AuthFlow` (estado local `GuestScreen = 'home' | 'login' | 'forgot'`).
3. `user.is_developer` → `DeveloperHomeScreen` ou `ProfileScreen` (flag `devProfileOpen`).
4. `detail !== null` → `AccountabilityDetailScreen` em tela cheia (esconde cabeçalho e rodapé do App). Dentro dele, `selectedItemNumber` abre `AccountabilityItemScreen`.
5. Caso contrário → `AppHeader` + tela de `screen: AppScreen` + `BottomNav`.

Rotas internas (`AppScreen`, em [`src/navigation/types.ts`](../mobile/src/navigation/types.ts)):

| Valor | Título no cabeçalho | Quem acessa |
|---|---|---|
| `menu` | Menu Principal | Admin |
| `accountabilities` | Prestações de Contas | Todos |
| `review` | Para Avaliar | Admin |
| `pending_people` | Pendências por Pessoa | Admin |
| `annual_history` | Histórico Anual (— ano) | Admin |
| `audit` | Histórico de Auditoria | Admin |
| `users` | Usuários e Permissões | Admin |
| `settings` | Configurações | Admin |
| `profile` | Meu Perfil | Todos |

"Parâmetros" de navegação são estados do `App`: `historyYear` (filtro do histórico anual), `detail` (objeto da prestação aberta), `detailInitialItem` (item a abrir direto, vindo de "Para Avaliar"/"Pendências"/notificação).

**Guardas por perfil**:
- `navigateTo()` redireciona para `accountabilities` se um não-admin pedir tela fora de `USER_SCREENS = ['accountabilities', 'profile']`.
- Um `useEffect` reforça a mesma regra.
- `renderScreen()` retorna `null` para telas de admin quando `!isAdmin`.
- O servidor aplica a regra de verdade (`auth.mobile:admin`).

**Botão voltar**: além dos botões "← Voltar" da interface, o botão físico/gesto do Android é tratado por `BackHandler` (volta para a tela "pai"; na tela inicial fecha o app).

## 2. Diagramas

### 2.1 Estrutura geral

```mermaid
flowchart TD
    Boot([Boot / splash]) -->|sessão salva| Role{Perfil}
    Boot -->|sem sessão| Welcome

    subgraph Visitante["AuthFlow (visitante)"]
        Welcome[WelcomeScreen] -->|Entrar| Login[LoginScreen]
        Login -->|Esqueci minha senha| Forgot[ForgotPasswordScreen<br/>3 etapas]
        Forgot -->|← Login / senha redefinida| Login
        Login -->|← Home| Welcome
        Forgot -->|logo| Welcome
    end

    Login -->|login ok| Role
    Role -->|is_developer| Dev[DeveloperHomeScreen]
    Role -->|admin| Menu
    Role -->|usuário| Accs

    Dev -->|Meu Perfil| DevProfile[ProfileScreen]
    DevProfile -->|← Voltar| Dev

    subgraph Admin["Área autenticada (AppHeader + BottomNav)"]
        Menu[MenuScreen] --> Accs[AccountabilitiesScreen]
        Menu --> Review[ReviewQueueScreen]
        Menu --> Pend[PendingByUserScreen]
        Menu --> Annual[AnnualHistoryScreen]
        Menu --> Audit[AuditScreen]
        Settings[SettingsScreen] --> Profile[ProfileScreen]
        Settings --> Users[UsersScreen]
        Users --> UserEdit[UserEditScreen]
    end

    Accs --> Detail[AccountabilityDetailScreen]
    Annual --> Detail
    Review -->|item| Detail
    Pend -->|item| Detail
    Bell([Sininho / NotificationsModal]) --> Detail
    Detail --> Item[AccountabilityItemScreen]
```

### 2.2 Rodapé (BottomNav)

```mermaid
flowchart LR
    subgraph Admin
        A1[Menu] --- A2[Prestações] --- A3[Configurações] --- A4[Sair]
    end
    subgraph Usuário
        U1[Prestações] --- U2[Meu Perfil] --- U3[Sair]
    end
```

"Menu" fica ativo em `menu`, `annual_history` e `audit`; "Configurações" em `settings`, `users` e `profile`.

### 2.3 Fluxo do usuário: anexar e enviar (com offline)

```mermaid
sequenceDiagram
    actor U as Usuário
    participant L as AccountabilitiesScreen
    participant D as AccountabilityDetailScreen
    participant I as AccountabilityItemScreen
    participant Q as uploadQueue (arquivos)
    participant API as /api/mobile

    U->>L: abre app
    L->>API: GET /accountabilities
    alt sem conexão
        L-->>U: cópia salva + aviso "Sem conexão"
    end
    U->>D: toca na prestação
    D->>API: GET /accountabilities/{id} (cache em disco)
    U->>I: abre item
    U->>I: Câmera / Galeria / Arquivo
    I->>API: POST /accountabilities/{id}/upload/{item} (client_upload_id)
    alt erro de rede
        I->>Q: copia arquivo + metadados
        Q-->>U: "Salvo no aparelho"
        loop a cada 30 s / app volta ao primeiro plano
            Q->>API: reenvia com o mesmo client_upload_id
        end
    end
    U->>D: Confirmar Envio (todos os itens com anexo)
    D->>API: POST /accountabilities/{id}/submit {notify_admin}
    API-->>D: itens → "enviado"; admins notificados
```

### 2.4 Fluxo do administrador: avaliar e cobrar

```mermaid
sequenceDiagram
    actor A as Admin
    participant R as ReviewQueueScreen
    participant I as AccountabilityItemScreen + ReviewActions
    participant W as WhatsappReminderModal
    participant API as /api/mobile

    A->>R: Menu → Para Avaliar
    R->>API: GET /review-queue
    A->>I: toca no item (abre detalhe já no item)
    alt Confirmar
        I->>API: POST /accountabilities/{id}/items/{n}/status {confirmado}
    else Rejeitar (motivo obrigatório)
        I->>API: POST .../status {rejeitado, rejection_reason}
        API-->>I: notified = nº de pessoas avisadas (e-mail/WhatsApp)
    end
    A->>W: Cobrar (item ou todos)
    W->>API: POST /accountabilities/{id}/remind-whatsapp
    alt não entregue via OpenWA
        W->>W: grava na fila AsyncStorage (reenvio a cada 45 s)
    end
```

## 3. Telas

Status: **Implementada** = funciona de ponta a ponta; **Parcial** = existe com lacunas relevantes.

### 3.1 Visitante

| Campo | WelcomeScreen | LoginScreen | ForgotPasswordScreen |
|---|---|---|---|
| Arquivo | [`src/screens/auth/WelcomeScreen.tsx`](../mobile/src/screens/auth/WelcomeScreen.tsx) | [`src/screens/auth/LoginScreen.tsx`](../mobile/src/screens/auth/LoginScreen.tsx) | [`src/screens/auth/ForgotPasswordScreen.tsx`](../mobile/src/screens/auth/ForgotPasswordScreen.tsx) |
| Navegação | Tela inicial sem sessão; logo nas outras telas de visitante | "Entrar" na Welcome; "← Login" na Forgot | "Esqueci minha senha" no Login |
| Componentes | `DesktopLogo` | `GuestTopBar`, `DesktopLogo`, `PrimaryButton` | `GuestTopBar`, `DesktopLogo`, `PrimaryButton`, `FeedbackBox` |
| Hooks | — | `useState`, `useEffect` | `useState` |
| Dados | — | E-mail (mantido no App após logout), lista de "login rápido" | E-mail inicial vindo do login |
| API | — | `GET /quick-users`, `POST /login` | `POST /forgot-password`, `POST /reset-password/verify`, `POST /reset-password` |
| Ações | Entrar | Escolher conta no seletor dev, digitar e-mail/senha, entrar, ir para recuperação | Enviar código, "já recebi o código", verificar, reenviar, redefinir |
| Estados | — | Loading no botão; erro via `Alert`; seletor vazio ("Nenhum usuário carregado") | Etapas 1→2→3; loading; feedback ok/erro inline |
| Permissões | Pública | Pública | Pública |
| Status | Implementada | **Parcial** — inclui seletor "Login Rápido (Dev)" e senha de desenvolvimento pré-preenchida também em produção | Implementada (código vale 90 s no servidor; a tela não mostra contador) |

### 3.2 Área autenticada

| Tela | Arquivo | Navegação | Componentes | Hooks | Dados / API | Ações | Estados | Permissões | Status |
|---|---|---|---|---|---|---|---|---|---|
| **MenuScreen** | [`screens/admin/MenuScreen.tsx`](../mobile/src/screens/admin/MenuScreen.tsx) | Tela inicial do admin; rodapé "Menu" | `MenuButton` | `useScreenData`, `useState` | `GET /annual-history` (contagem por ano para o submenu) | Ir para Prestações, Para Avaliar, Pendências, Histórico Anual (todos ou ano), Auditoria | Pull-to-refresh; erro em `Alert` | Admin | Implementada |
| **AccountabilitiesScreen** | [`screens/accountability/AccountabilitiesScreen.tsx`](../mobile/src/screens/accountability/AccountabilitiesScreen.tsx) | Tela inicial do usuário; rodapé "Prestações"; menu | `OfflineBanner`, `WaQueueBanner`, `NewAccountabilityModal` | `useScreenData`, `useState` | `GET /accountabilities` com cache em disco | Abrir prestação; (admin) "Novo"; reenviar fila de anexos/cobranças | Refresh; vazio; offline com data da cópia; contadores de anexos aguardando | Todos (botão "Novo" e fila WA só admin) | Implementada |
| **NewAccountabilityModal** | [`screens/accountability/NewAccountabilityModal.tsx`](../mobile/src/screens/accountability/NewAccountabilityModal.tsx) | Botão "Novo" (lista) ou "Duplicar" (detalhe) | `FormModal`, `ChecklistPicker` | `useState`, `useEffect` | `POST /accountabilities` | Título, descrição, prazo (máscara DD/MM/AAAA, atalhos +15/+30/fim do mês), itens | Saving; validação local (título ≥ 3, ≥ 1 item); erro `Alert` | Admin | Implementada (Duplicar ≠ web: ver PLATFORM_INTEGRATION) |
| **AccountabilityDetailScreen** | [`screens/accountability/AccountabilityDetailScreen.tsx`](../mobile/src/screens/accountability/AccountabilityDetailScreen.tsx) | `openDetail(id)` a partir da lista, histórico, notificação, fila e pendências | `OfflineBanner`, `WaQueueBanner`, `AccountabilityItemScreen`, `WhatsappReminderModal`, `NewAccountabilityModal` | `useState`, `useMemo` | Objeto `detail` vindo do App (`GET /accountabilities/{id}`); `POST /submit`; `POST /confirm-sent` | Abrir item; (usuário) confirmar envio com opção "Avisar Administrador no WhatsApp"; (admin) Cobrar, Confirmar N enviados, Duplicar | Refresh; offline (avaliação em lote desabilitada); envio bloqueado enquanto houver anexo na fila; mensagens de "faltam itens" | Todos; ações de admin condicionadas | Implementada |
| **AccountabilityItemScreen** | [`screens/accountability/AccountabilityItemScreen.tsx`](../mobile/src/screens/accountability/AccountabilityItemScreen.tsx) | Toque em um item no detalhe (ou abertura direta) | `ReviewActions`, `OfflineBanner`, `ImagePreviewModal` | `useState` | `POST /upload/{item}`, `DELETE /attachments/{id}`, `GET /attachments/{id}/preview?token=` | Câmera, Galeria, Anexar PDF/ZIP; visualizar (imagem no modal, demais no navegador); excluir; remover da fila; (admin) Cobrar, Confirmar/Rejeitar | Enviando; excluindo; fila "aguardando"/"recusado"; vazio | Usuário edita se item ≠ `confirmado`; admin sempre | Implementada |
| **ReviewActions** (bloco + modal de rejeição) | [`screens/accountability/ReviewActions.tsx`](../mobile/src/screens/accountability/ReviewActions.tsx) | Dentro do item, só admin | `FormModal` | `useState` | `POST /accountabilities/{id}/items/{n}/status` | Confirmar; Rejeitar com motivos prontos (do servidor, ou 4 locais de reserva) + texto | Desabilitado sem anexos ou offline; saving | Admin | Implementada |
| **WhatsappReminderModal** | [`screens/accountability/WhatsappReminderModal.tsx`](../mobile/src/screens/accountability/WhatsappReminderModal.tsx) | Botão "Cobrar" no detalhe (todos) ou no item | `FormModal` | `useState`, `useEffect` | `GET /users` (reserva), `POST /remind-whatsapp` | Mensagem personalizada opcional; "Enviar Cobrança (API WhatsApp)" por pessoa | Enviando; sem WhatsApp; falha → fila em cache | Admin | **Parcial** — modo "abrir no WhatsApp do celular" (`wa.me`) está implementado mas sem botão |
| **ReviewQueueScreen** | [`screens/admin/ReviewQueueScreen.tsx`](../mobile/src/screens/admin/ReviewQueueScreen.tsx) | Menu → Para Avaliar | — | `useScreenData` | `GET /review-queue` | Abrir item para avaliar | Refresh; vazio "Tudo em dia!" | Admin | Implementada |
| **PendingByUserScreen** | [`screens/admin/PendingByUserScreen.tsx`](../mobile/src/screens/admin/PendingByUserScreen.tsx) | Menu → Pendências por Pessoa | — | `useScreenData`, `useState` | `GET /pending-by-user`; `POST /remind-whatsapp` (na 1ª prestação da pessoa, com texto agrupado) | Abrir item; "Cobrar tudo no WhatsApp" (API ou `wa.me` de reserva) | Refresh; vazio; sem WhatsApp (botão desabilitado) | Admin | Implementada |
| **AnnualHistoryScreen** | [`screens/admin/AnnualHistoryScreen.tsx`](../mobile/src/screens/admin/AnnualHistoryScreen.tsx) | Menu → Histórico Anual → (Todos / ano) | — | `useScreenData` | `GET /annual-history` | Abrir prestação finalizada | Refresh; vazio | Admin | Implementada (sem KPIs/valores do web) |
| **AuditScreen** | [`screens/admin/AuditScreen.tsx`](../mobile/src/screens/admin/AuditScreen.tsx) | Menu → Histórico de Auditoria | — | `useScreenData` | `GET /audit-history` (últimos 40) | Somente leitura | Refresh; vazio | Admin | Implementada (sem título da prestação, sem filtros) |
| **SettingsScreen** | [`screens/admin/SettingsScreen.tsx`](../mobile/src/screens/admin/SettingsScreen.tsx) | Rodapé "Configurações" | `MenuButton` | — | — | Ir para Meu Perfil / Usuários | — | Admin | Implementada (só hub; `GET /settings-summary` existe e não é usado) |
| **UsersScreen** | [`screens/admin/UsersScreen.tsx`](../mobile/src/screens/admin/UsersScreen.tsx) | Configurações → Usuários e Permissões | `BackLink`, `UserEditScreen` | `useScreenData`, `useState` | `GET /users`, `GET /users/{id}` | Abrir edição | Refresh; abrindo | Admin | **Parcial** — não cria nem exclui usuários (só web) |
| **UserEditScreen** | [`screens/admin/UserEditScreen.tsx`](../mobile/src/screens/admin/UserEditScreen.tsx) | Toque em usuário | `BackLink`, `ChecklistPicker`, `PrimaryButton` | `useState` | `POST /users/{id}` | Nome, e-mail, WhatsApp, nova senha, perfil (travado para admin principal), itens permitidos | Saving; validação local; erro `Alert` | Admin | Implementada |
| **ProfileScreen** | [`screens/ProfileScreen.tsx`](../mobile/src/screens/ProfileScreen.tsx) | Usuário: rodapé "Meu Perfil"; admin: Configurações; dev: atalho | `BackLink`, `FeedbackBox`, `PrimaryButton` | `useState`, `useEffect` | `GET /me`, `POST /profile` (multipart), `DELETE /profile/avatar`, imagem `GET /avatar/{id}` | Foto (câmera/galeria/remover), nome, e-mail, WhatsApp, nova senha | Saving; feedback ok/erro; erro de imagem | Todos | Implementada |
| **DeveloperHomeScreen** | [`screens/DeveloperHomeScreen.tsx`](../mobile/src/screens/DeveloperHomeScreen.tsx) | Tela inicial da conta de desenvolvedor | — | — | — (abre `<apiUrl>/logs` no navegador) | Abrir painel web; Meu Perfil; Sair | — | Desenvolvedor | Implementada |
| **NotificationsModal** | [`components/NotificationsModal.tsx`](../mobile/src/components/NotificationsModal.tsx) | Sininho do `AppHeader` | `FormModal` | (estado de `useAdminNotifications`) | `GET /notifications`, `POST /notifications/toggle`, `/read-all`, `/{id}/read` | Ativar/pausar alertas; marcar lidas; abrir prestação | Vazio; não lidas destacadas | Admin | Implementada |

**Contagem**: 16 telas + 5 modais (`NewAccountabilityModal`, `WhatsappReminderModal`, modal de rejeição em `ReviewActions`, `NotificationsModal`, `ImagePreviewModal`).

## 4. Diferenças de comportamento por perfil

| Elemento | Usuário | Admin | Desenvolvedor |
|---|---|---|---|
| Tela inicial | Prestações | Menu | Desenvolvedor |
| Rodapé | Prestações, Meu Perfil, Sair | Menu, Prestações, Configurações, Sair | (sem rodapé) |
| Sininho | — | Sim (polling 30 s) | — |
| Lista de prestações | Só não pausadas, com itens liberados, ainda não enviadas (ou com rejeição/anexos não enviados) | Todas não finalizadas, inclusive pausadas | Bloqueada pelo servidor (403) |
| Itens no detalhe | Só os permitidos ao usuário | Todos os habilitados + responsáveis por item | — |
| Rodapé do detalhe | Confirmar Envio | Cobrar / Confirmar enviados / Duplicar | — |

## 5. Componentes, hooks e módulos auxiliares

### 5.1 Componentes ([`src/components/`](../mobile/src/components/))

| Nome | Arquivo | Responsabilidade | Entradas (props) | Usado em |
|---|---|---|---|---|
| `AppHeader` | `AppHeader.tsx` | Cabeçalho azul com escudo, título, "Olá, nome" e sininho opcional | `title`, `userName`, `bell?{enabled, unread, onPress}` | `App.tsx` |
| `BottomNav` | `BottomNav.tsx` | Rodapé fixo; itens dependem de `isAdmin` | `screen`, `isAdmin`, `onNavigate`, `onLogout` | `App.tsx` |
| `BrandShieldIcon`, `DesktopLogo` (+ `BRAND_SHIELD_IMG`, `SISTEMA_LOGO_IMG`) | `Brand.tsx` | Logos do sistema | `size` / `height` | Cabeçalhos, telas de visitante, splash |
| `FormModal` | `FormModal.tsx` | Modal tipo *bottom sheet* com título e fechar | `visible`, `onClose`, `title`, `headerLeft?`, `children` | Modais de criação, cobrança, rejeição, notificações |
| `ImagePreviewModal` | `ImagePreviewModal.tsx` | Visualização de imagem em tela cheia | `image {uri,name} \| null`, `onClose` | Item |
| `NotificationsModal` | `NotificationsModal.tsx` | Lista/ações do sininho | `visible`, `onClose`, `notif`, `onOpenItem` | `App.tsx` |
| `OfflineBanner` | `OfflineBanner.tsx` | Aviso de dados em cache e anexos pendentes/recusados, com "Enviar agora" | `offlineSince?`, `pendingCount?`, `failedCount?`, `flushing?`, `onRetry?` | Lista, detalhe, item |
| `WaQueueBanner` | `WaQueueBanner.tsx` | Aviso de cobranças em cache com "Reenviar" e limpar | `wa`, `subtitle` | Lista e detalhe (admin) |
| `PrimaryButton`, `FeedbackBox`, `BackLink`, `MenuButton`, `ChecklistPicker` | `ui.tsx` | Botão laranja com spinner; caixa de sucesso/erro; link voltar; botão de menu; lista de 24 itens com "Marcar/Desmarcar Todos" | variadas | Várias telas |

### 5.2 Hooks ([`src/hooks/`](../mobile/src/hooks/))

| Nome | Responsabilidade | Entrada | Saída | Comportamentos relevantes |
|---|---|---|---|---|
| `useScreenData<T>` | Carrega dados ao montar e expõe `reload` | `loader()`, `initial` | `{data, loading, reload}` | Qualquer erro vira `Alert('Aviso', ...)`; `loader` capturado só na montagem (deps vazias) |
| `useUploadQueue` | Estado da fila offline de anexos do usuário logado | `token`, `userId`, `onSent?` | `{supported, items, flushing, pendingFor, enqueue, remove, flush}` | Lê a fila do disco e assina mudanças; com pendentes, tenta a cada 30 s e no `AppState === 'active'` |
| `useWaRetryQueue` | Fila de cobranças de WhatsApp não entregues | `token`, `isAdmin` | `{queue, setQueue, flushing, flush, clear}` | Reenvio automático a cada 45 s para admin; alerta com resultado no reenvio manual |
| `useAdminNotifications` | Sininho do admin | `token`, `isAdmin` | `{enabled, unread, items, refresh, toggle, markAllRead, markRead}` | Polling 30 s enquanto ativo; toggle otimista; erros ignorados |

### 5.3 Módulos de dados e utilitários

| Módulo | Arquivo | Responsabilidade |
|---|---|---|
| Cliente da API | [`src/api.ts`](../mobile/src/api.ts) | 41 funções exportadas: chamadas HTTP, tipos (`MobileUser`, `AccountabilityDetail`, …), `ApiError`, `isNetworkError`, sessão no AsyncStorage, fila de cobranças WhatsApp |
| Arquivos offline | [`src/offline/fileStore.ts`](../mobile/src/offline/fileStore.ts) | `OFFLINE_SUPPORTED`, criação de pastas, leitura/gravação de JSON tolerante a corrupção |
| Cache de telas | [`src/offline/screenCache.ts`](../mobile/src/offline/screenCache.ts) | `loadWithCache(userId, key, loader)` → `{data, offlineSince}`; `clearScreenCache()`; `formatOfflineSince()` |
| Fila de anexos | [`src/offline/uploadQueue.ts`](../mobile/src/offline/uploadQueue.ts) | `enqueueUpload`, `listPendingUploads`, `removePendingUpload`, `clearPendingUploads`, `flushUploadQueue` (serializado: chamadas simultâneas compartilham a mesma execução), `newUploadId` |
| Checklist | [`src/constants/checklist.ts`](../mobile/src/constants/checklist.ts) | Cópia dos 24 itens de `Accountability::getItems()` |
| Tipos de navegação | [`src/navigation/types.ts`](../mobile/src/navigation/types.ts) | `GuestScreen`, `AppScreen`, `USER_SCREENS`, `HistoryYears` |
| Formatação | [`src/utils/format.ts`](../mobile/src/utils/format.ts) | `formatBRL` (não usado), `formatFileSize`, máscara de data, prazos rápidos, `padItem`, `errorMessage`, `joinApiUrl`, `IMAGE_EXTS` |
| Seletor de imagem | [`src/utils/pickImage.ts`](../mobile/src/utils/pickImage.ts) | Pede permissão, abre câmera/galeria e normaliza extensão |
| Tema | [`src/theme/colors.ts`](../mobile/src/theme/colors.ts), [`styles.ts`](../mobile/src/theme/styles.ts) | Paleta e rótulos/cores por status (`pendente`, `enviado`, `confirmado`, `rejeitado`, `prazo_vencido`); StyleSheet único |
