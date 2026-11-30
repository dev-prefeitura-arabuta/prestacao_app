# Arquitetura Geral

## 1. Componentes

| Componente | Pasta | Tecnologia | Papel |
|---|---|---|---|
| Backend + portal web | [`web/`](../web/) | Laravel 12, PHP 8.2, Blade, MySQL | Dados, regras, autenticação, portal web, API do app, integrações, agendamento |
| App mobile | [`mobile/`](../mobile/) | React Native 0.88 + Expo SDK 58, TypeScript | Cliente Android para usuários e administradores |
| Gateway WhatsApp | `web/services/openwa/` (fora do git) | OpenWA (Node) | Envio de mensagens WhatsApp |
| Serviços externos | — | SMTP, Groq/Gemini/OpenRouter, Ollama, Tesseract | E-mail, IA, OCR |

O repositório é um monorepo simples, sem ferramenta de workspace: `web/` e `mobile/` são independentes e não compartilham código.

## 2. Visão de contexto

```mermaid
flowchart TB
    U1([Usuário de setor])
    U2([Administrador])
    U3([Desenvolvedor])

    subgraph Sistema["Sistema de Prestação de Contas"]
        WEB[Portal Web]
        APP[App Android]
        API[Backend Laravel<br/>web + /api/mobile]
        DB[(MySQL + storage)]
    end

    U1 --> WEB
    U1 --> APP
    U2 --> WEB
    U2 --> APP
    U3 --> WEB
    WEB --> API
    APP --> API
    API --> DB
    API --> SMTP[[SMTP]]
    API --> OWA[[OpenWA → WhatsApp]]
    API --> IA[[Groq / Gemini / Ollama]]
```

Diagrama detalhado de comunicação: [PLATFORM_INTEGRATION.md §1](PLATFORM_INTEGRATION.md#1-arquitetura-de-comunicação).

## 3. Decisões de arquitetura observadas

| Decisão | Consequência |
|---|---|
| Monólito Laravel servindo HTML e API | Um único deploy; regras reaproveitadas via services |
| Autenticação própria (sessão manual na web, token opaco em cache na API) em vez de Laravel Auth/Sanctum | Simples, mas sem revogação por usuário e com perfil em cache de sessão |
| Classe `Actor` + `ActionException` | Mesma regra de negócio para os dois canais, cada um formata o erro |
| Checklist fixo de 24 itens em código | Sem cadastro de itens; app mantém cópia |
| Permissão por item global (não por prestação) | Configuração simples; não permite responsáveis diferentes por prestação |
| Tabelas legadas (`public_accountability*`) sem FKs | Herança da versão CodeIgniter |
| Views em PHP puro dentro de `.blade.php` | Migração incremental do CodeIgniter |
| `public_html/` como pasta pública | Hospedagem compartilhada/cPanel |
| App sem biblioteca de navegação nem store | Poucas dependências; estado concentrado em `App.tsx` |
| Offline no app por arquivos + idempotência no servidor | Funciona em campo sem internet, sem duplicar anexos |
| Configurações técnicas restritas à conta de desenvolvedor | Separação entre gestor e suporte técnico |

## 4. Camadas do backend

```mermaid
flowchart TD
    subgraph Entrada
        W[routes/web.php] --> MW1[auth.session · business · admin · developer]
        A[routes/api.php] --> MW2[auth.mobile · mobile.business · throttle]
    end
    MW1 --> C[Controllers]
    MW2 --> C
    C --> ACT[Support/Actor]
    C --> SV[Services]
    SV --> MOD[Models]
    SV --> SUP[Support: Phone, DateInput, UploadedFiles, BrazilianDocument]
    MOD --> DB[(DB)]
    SV --> EXT[SMTP · OpenWA · IA · OCR]
```

## 5. Camadas do app

```mermaid
flowchart TD
    APP[App.tsx<br/>sessão, roteamento por estado] --> SCR[screens/]
    SCR --> CMP[components/]
    SCR --> HK[hooks/]
    HK --> OFF[offline/]
    SCR --> API[api.ts]
    HK --> API
    OFF --> API
    API --> AS[(AsyncStorage)]
    OFF --> FS[(Arquivos privados)]
    API --> BE[[/api/mobile]]
```

## 6. Implantação

| Item | Situação encontrada |
|---|---|
| Ambiente-alvo (informado pelo responsável, não está no código) | Manutenção apenas, ~30 usuários; Oracle Always Free + Gmail SMTP |
| Pasta pública | `web/public_html/` (com `.htaccess` e `index.php`) |
| Processos necessários | PHP-FPM/Apache, MySQL, cron `schedule:run`, OpenWA, (opcional) Tesseract e Ollama |
| Filas | `QUEUE_CONNECTION=database`, mas nenhum Job definido: tudo síncrono na requisição (incluindo envio de e-mail e WhatsApp) |
| CI/CD | Não há configuração no repositório |
| App | Distribuição manual de APK (sem loja, sem EAS) |

## 7. Números

| Métrica | Valor |
|---|---|
| Rotas HTTP | 105 (71 web + 33 API + `/up`) |
| Controllers | 12 |
| Services | 17 |
| Models | 13 |
| Tabelas | 20 (14 de negócio + 6 do framework) |
| Telas web | 18 (+ 404) |
| Telas mobile | 16 (+ 5 modais) |
| Testes backend | ~214 métodos |
| Testes mobile | 0 |
