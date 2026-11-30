# Mobile — Build e Distribuição

> Levantamento feito **sem alterar** nenhum arquivo de configuração. Valores lidos de [`mobile/package.json`](../mobile/package.json), [`mobile/app.json`](../mobile/app.json) e da pasta local `mobile/android/`.

## 1. Situação atual

| Item | Valor encontrado |
|---|---|
| Tipo de projeto | Expo SDK 58 (fluxo *Continuous Native Generation*: `android/` é gerado por `expo prebuild` / `expo run:android`) |
| Pasta `android/` | Existe localmente, mas está **fora do git** (`/android` e `/ios` no [`mobile/.gitignore`](../mobile/.gitignore)). Quem clonar o repositório não a recebe |
| Pasta `ios/` | Não existe. Nenhuma configuração iOS além de `ios.supportsTablet: true` em `app.json` (sem `bundleIdentifier`) |
| EAS | Não configurado (sem `eas.json`) |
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

### 3.2 Gerar AAB (Play Store)

```powershell
cd mobile\android
.\gradlew.bat bundleRelease            # saída: android/app/build/outputs/bundle/release/app-release.aab
```

Para publicar é preciso, antes, configurar uma chave de upload própria (keystore fora do git: `*.jks` já está no `.gitignore`) em `signingConfigs.release`. Como `android/` é gerado, essa configuração deveria ir para um *config plugin* ou para o EAS Build, e não ser editada à mão.

### 3.3 Alternativa com EAS (não configurada)

O [`AGENTS.md`](../mobile/AGENTS.md) recomenda EAS (`npx eas-cli build`). Isso exigiria criar `eas.json`, conta Expo e credenciais. Hoje não há nada disso no repositório.

## 4. Configuração de ambiente (desenvolvimento x produção)

O app **não tem variáveis de ambiente**. A URL do backend está no código:

| Item | Onde | Valor atual |
|---|---|---|
| URL padrão | `DEFAULT_API_URL` em [`src/api.ts`](../mobile/src/api.ts) | IP fixo da rede local, porta 8000, HTTP |
| URLs que são substituídas pela padrão ao iniciar | `getApiUrl()` | `localhost:8000`, `10.0.2.2:8000`, outro IP local e uma URL HTTPS de produção antiga |
| Tela para alterar a URL | — | Não existe |

Consequências:

- Desenvolvimento: o backend precisa estar em `php artisan serve --host=0.0.0.0 --port=8000` na máquina com aquele IP, ou é preciso editar `DEFAULT_API_URL`.
- Produção: gerar um build com `DEFAULT_API_URL` apontando para o servidor HTTPS e conferir a lista de substituição em `getApiUrl()`, para o valor salvo não ser trocado no boot.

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
