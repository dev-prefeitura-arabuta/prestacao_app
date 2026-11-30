# Mobile — Build e Distribuição

> Valores lidos de [`mobile/package.json`](../mobile/package.json), [`mobile/app.json`](../mobile/app.json) e da pasta local `mobile/android/`.

## 1. Situação atual

| Item | Valor encontrado |
|---|---|
| Tipo de projeto | Expo SDK 58 (fluxo *Continuous Native Generation*: `android/` é gerado por `expo prebuild` / `expo run:android`) |
| Pasta `android/` | Existe localmente, mas está **fora do git** (`/android` e `/ios` no [`mobile/.gitignore`](../mobile/.gitignore)). Quem clonar o repositório não a recebe |
| Pasta `ios/` | Não existe. `app.json` define `ios.supportsTablet: true` e `ios.bundleIdentifier: br.gov.arabuta.prestacaocontas` |
| EAS | [`mobile/eas.json`](../mobile/eas.json) com perfis `preview`, `preview-simulator` e `production` (ver §3.3) |
| Nome do app | "Prestação de Contas" (`slug: prestacao-de-contas`) |
| Pacote Android | `br.gov.arabuta.prestacaocontas` |
| Versão | `version 1.0.0` / `versionCode 1` / `versionName "1.0.0"` |
| Orientação | Retrato |
| Motor JS | Hermes (`hermesEnabled=true`) |
| Nova arquitetura | Ligada (`newArchEnabled=true`) |
| ABIs | `armeabi-v7a, arm64-v8a, x86, x86_64` |
| Gradle wrapper | 9.4.1 |
| Minificação release | R8 ligado (`android.enableMinifyInReleaseBuilds=true`); `shrinkResources` desligado |
| Assinatura release | **`signingConfigs.debug`** (`debug.keystore`) — não serve para publicação na Play Store |
| Expo Updates (OTA) | Desabilitado no manifest (`expo.modules.updates.ENABLED=false`) |
| Tráfego HTTP | Permitido (`usesCleartextTraffic="true"`) |
| Backup do Android | Permitido (`allowBackup="true"`) |

Permissões declaradas no `AndroidManifest.xml`: `INTERNET`, `CAMERA`, `READ_MEDIA_IMAGES`, `READ_EXTERNAL_STORAGE` e `WRITE_EXTERNAL_STORAGE` (até API 32), `RECORD_AUDIO`, `SYSTEM_ALERT_WINDOW`, `VIBRATE`. O código só precisa de internet, câmera e mídia; as demais vêm dos módulos/padrões do template.

## 2. Pré-requisitos para build local

| Ferramenta | Observação |
|---|---|
| Node.js | Ambiente de análise tinha v24.15.0. Usar a versão LTS suportada pelo Expo SDK 58 |
| npm | O projeto tem `package-lock.json` |
| JDK | 17 ou superior, conforme exigido pelo Android Gradle Plugin da versão do RN 0.88 (o projeto não fixa versão) |
| Android SDK | Instalado via Android Studio; `ANDROID_HOME` configurado ou `android/local.properties` com `sdk.dir` (esse arquivo é ignorado pelo git) |
| NDK / build-tools / compileSdk / minSdk / targetSdk | Definidos pelo plugin do Expo/React Native (`rootProject.ext.*`), não fixados no projeto |
| Dispositivo | Emulador Android ou aparelho com depuração USB. Expo Go serve para desenvolvimento, pois só são usados módulos que ele já inclui |
| Backend | Servidor Laravel acessível pelo aparelho (ver §4) |

## 3. Comandos

Scripts de [`mobile/package.json`](../mobile/package.json):

```powershell
cd mobile
npm install                 # dependências
npm start                   # expo start (Metro) — abrir com Expo Go ou emulador
npm run android             # expo run:android — gera android/ (se faltar), compila e instala build de debug
npm run ios                 # expo run:ios — requer macOS + Xcode (não testado no projeto)
npm run web                 # expo start --web (offline desligado nessa plataforma)
npm run lint                # expo lint
npx tsc --noEmit            # checagem de tipos (recomendado pelo AGENTS.md; não há script)
```

### 3.1 Gerar APK

```powershell
cd mobile
npx expo prebuild --platform android   # só se android/ não existir (é gerado a partir do app.json)
cd android
.\gradlew.bat assembleRelease          # saída: android/app/build/outputs/apk/release/app-release.apk
```

O APK sai assinado com a chave de **debug** (configuração atual). Serve para instalar manualmente nos aparelhos da prefeitura, mas não para a Play Store. Uma reinstalação feita com outra chave exige desinstalar o app antes, o que apaga a fila offline do aparelho.

### 3.1.1 Publicar o APK na home do portal web

A página inicial (`/`) mostra o botão **"Baixar app Android"** quando existe o arquivo `web/storage/app/downloads/prestacao-contas.apk`. O download é feito pela rota pública `GET /download/android`, com o tipo `application/vnd.android.package-archive`. Para publicar uma versão nova, basta copiar o APK para esse caminho no servidor. O arquivo não vai para o git.

### 3.1.2 Portal web como PWA (iPhone sem loja)

Como o iOS não permite instalar app baixado de site, os usuários de iPhone usam o **portal web instalado como PWA**. O PWA também funciona no Android, como alternativa ao APK.

| Arquivo | Função |
|---|---|
| [`web/public_html/manifest.webmanifest`](../web/public_html/manifest.webmanifest) | Nome, ícones, cor, `start_url: ./login`, `display: standalone` |
| [`web/public_html/sw.js`](../web/public_html/sw.js) | Service worker. Guarda em cache **só** a página offline e os ícones; páginas e anexos sempre vêm do servidor (têm dados de sessão) |
| [`web/public_html/offline.html`](../web/public_html/offline.html) | Exibida quando a navegação falha por falta de conexão |
| `web/public_html/assets/pwa/` | Ícones gerados a partir de `mobile/assets/icon.png` (192, 512, maskable 512, apple-touch 180, favicon 32) |
| [`web/resources/views/partials/pwa.blade.php`](../web/resources/views/partials/pwa.blade.php) | Tags do `<head>` e registro do service worker; incluído em todas as páginas, exceto `print_pdf` e `welcome` |
| `web/public_html/.htaccess` | Tipo `application/manifest+json` e `Cache-Control: no-cache` no `sw.js` |

A home (`/`) mostra o botão **"Instalar app"**: no Android/Chrome abre o prompt de instalação do navegador; no iPhone/iPad mostra o passo a passo (Safari → Compartilhar → Adicionar à Tela de Início). O botão some quando o portal já está aberto como app instalado.

Requisitos: HTTPS no servidor (o service worker não registra em HTTP, exceto em `localhost`). Ao mudar `sw.js`, trocar a constante `CACHE` (`prestacao-pwa-v1`) para os aparelhos descartarem o cache antigo.

### 3.2 Gerar AAB (Play Store)

```powershell
cd mobile\android
.\gradlew.bat bundleRelease            # saída: android/app/build/outputs/bundle/release/app-release.aab
```

Para publicar é preciso, antes, configurar uma chave de upload própria (keystore fora do git: `*.jks` já está no `.gitignore`) em `signingConfigs.release`. Como `android/` é gerado, essa configuração deveria ir para um *config plugin* ou para o EAS Build, e não ser editada à mão.

### 3.3 EAS Build

Perfis em [`mobile/eas.json`](../mobile/eas.json):

| Perfil | Android | iOS |
|---|---|---|
| `preview` | APK, distribuição interna | `.ipa` *ad hoc* (exige conta Apple Developer e UDIDs dos aparelhos cadastrados) |
| `preview-simulator` | APK | `.app` para o **simulador** (não exige conta Apple paga) |
| `production` | AAB para a Play Store (`autoIncrement` do versionCode) | `.ipa` para App Store/TestFlight |

`appVersionSource: remote`: o número de build (versionCode/buildNumber) fica guardado no servidor da Expo, não no `app.json`.

Preparação (uma vez):

```powershell
npm install -g eas-cli
cd mobile
eas login
eas init        # cria o projeto na Expo e grava extra.eas.projectId no app.json
```

Build na nuvem (funciona a partir do Windows, inclusive para iOS):

```powershell
eas build -p android --profile preview
eas build -p ios --profile preview-simulator
eas device:create                          # cadastra o UDID de cada iPhone de teste (antes do preview iOS)
eas build -p ios --profile preview         # .ipa ad hoc para iPhones cadastrados
eas build -p ios --profile production      # pede login Apple e gera certificado/provisioning
eas submit -p ios --profile production     # envia para App Store Connect/TestFlight
```

**Build local (`--local`)**: o EAS só suporta build local em **macOS e Linux**.

| Plataforma | Windows nativo | Windows + WSL2 (Ubuntu) | macOS |
|---|---|---|---|
| Android | Não | Sim (Node, JDK 17 e Android SDK instalados **dentro** do WSL) | Sim |
| iOS | Não | Não | Sim (Xcode + CocoaPods) |

No Windows, sem WSL, o caminho local para Android continua sendo o Gradle (§3.1/§3.2).

**iOS e HTTP**: o iOS bloqueia HTTP sem TLS (App Transport Security). Por isso a URL padrão é HTTPS (`https://prestacao.sidelabs.com.br`), definida em `EXPO_PUBLIC_API_URL` nos perfis do `eas.json`.

## 4. Configuração de ambiente (desenvolvimento x produção)

O app **não tem variáveis de ambiente**. A URL do backend está no código:

| Item | Onde | Valor atual |
|---|---|---|
| URL padrão | `DEFAULT_API_URL` em [`src/api.ts`](../mobile/src/api.ts) | `EXPO_PUBLIC_API_URL` (definida no `eas.json`); se ausente, `https://prestacao.sidelabs.com.br` |
| URLs que são substituídas pela padrão ao iniciar | `getApiUrl()` | `localhost:8000`, `10.0.2.2:8000`, outro IP local e uma URL HTTPS de produção antiga |
| Tela para alterar a URL | — | Não existe |

Consequências:

- Desenvolvimento (temporário): o app usa o mesmo domínio HTTPS. Para apontar para outro servidor sem editar código: `$env:EXPO_PUBLIC_API_URL="https://outro.dominio"; npx expo start`, ou mudar o `env` do perfil no `eas.json`. O IP antigo `http://192.168.11.86:8000` salvo nos aparelhos é trocado pelo padrão no boot.
- Produção: se o domínio definitivo for outro, trocar `EXPO_PUBLIC_API_URL` nos perfis do `eas.json` e o padrão em `src/api.ts`, e incluir o domínio temporário na lista de substituição de `getApiUrl()`, para os aparelhos migrarem no boot.

## 5. Dependências de serviços externos

| Serviço | Necessário para | Observação |
|---|---|---|
| Backend Laravel (`/api/mobile/*`) | Todo o app | Ver [BACKEND.md](BACKEND.md) |
| SMTP (configurado no backend) | Código de recuperação de senha; aviso de rejeição por e-mail | Sem SMTP, "Esqueci minha senha" retorna erro 500 |
| OpenWA (gateway WhatsApp, no backend) | Cobranças, aviso de rejeição e aviso aos admins por WhatsApp | Sem ele, as cobranças caem na fila local do app |
| Expo (Metro / Expo Go) | Somente desenvolvimento | |

## 6. Lacunas para uma distribuição de produção

1. Chave de assinatura de release própria (hoje é a de debug).
2. URL HTTPS de produção configurável (variável `EXPO_PUBLIC_*` ou `extra` no `app.json`) e `usesCleartextTraffic` desligado.
3. Remover da tela de login o seletor "Login Rápido (Dev)" e a senha de desenvolvimento pré-preenchida.
4. Remover permissões não usadas (`RECORD_AUDIO`, `SYSTEM_ALERT_WINDOW`) via `app.json` (`android.blockedPermissions`).
5. Incrementar `versionCode` a cada build distribuído.
6. Versionar a configuração nativa (via `app.json`/config plugins), já que `android/` não está no git.
