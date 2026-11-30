# Sistema de Prestação de Contas — Documentação Técnica

Sistema do Município de Arabutã para reunir, avaliar e arquivar os documentos das prestações de contas de convênios (checklist de 24 itens: balancete, notas, extratos, ART, fotos, termos etc.).

- **Usuários de setor** anexam os documentos dos itens pelos quais são responsáveis e enviam para avaliação.
- **Administradores** criam as prestações, avaliam (confirmam ou rejeitam com motivo), cobram pendências pelo WhatsApp e geram o dossiê em PDF.
- **Desenvolvedor** cuida das configurações técnicas (SMTP, WhatsApp, IA) e dos logs.

Situação analisada: commit `90ca677` (30/11/2026). A documentação descreve o comportamento real do código, sem presumir funcionalidades.

## Componentes

| Pasta | O que é | Detalhes |
|---|---|---|
| [`web/`](../web/) | Backend Laravel 12 + portal web (Blade) + API REST `/api/mobile` | [BACKEND.md](BACKEND.md), [FRONTEND.md](FRONTEND.md) |
| [`mobile/`](../mobile/) | App React Native (Expo SDK 58) para Android | [MOBILE.md](MOBILE.md) |

```mermaid
flowchart LR
    Web[Portal Web] -->|sessão| BE[Backend Laravel]
    App[App Android] -->|token Bearer| BE
    BE --> DB[(MySQL)]
    BE --> SMTP[[SMTP]]
    BE --> WA[[OpenWA / WhatsApp]]
    BE --> IA[[IA / OCR]]
```

## Como executar (desenvolvimento)

```powershell
# Backend + portal web
cd web
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=0.0.0.0 --port=8000

# App (outro terminal)
cd mobile
npm install
npm start
```

O app usa a URL de API definida em `EXPO_PUBLIC_API_URL` no build (padrão `https://prestacao.sidelabs.com.br`, em `mobile/src/api.ts`); ver [MOBILE_BUILD.md §4](MOBILE_BUILD.md#4-configuração-de-ambiente-desenvolvimento-x-produção).

## Índice

| Documento | Conteúdo |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Componentes, decisões, camadas, implantação, números |
| [ROUTES.md](ROUTES.md) | As 106 rotas (web e API), middlewares, agendamentos e comandos |
| [FRONTEND.md](FRONTEND.md) | Telas do portal web, navegação, AJAX |
| [BACKEND.md](BACKEND.md) | Stack, controllers, services, autenticação, testes |
| [DATABASE.md](DATABASE.md) | Tabelas, diagrama ER, arquivos em disco, seeders |
| [BUSINESS_RULES.md](BUSINESS_RULES.md) | Ciclo de vida dos itens, visibilidade, anexos, envio, notificações |
| [USER_PERMISSIONS.md](USER_PERMISSIONS.md) | Perfis e matrizes de permissão (web e app) |
| [INTEGRATIONS.md](INTEGRATIONS.md) | SMTP, OpenWA, IA, OCR, CDNs |
| [FLOWS.md](FLOWS.md) | Fluxos operacionais ponta a ponta |
| [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md) | Problemas por prioridade, funcionalidades parciais, pontos a investigar |
| [MOBILE.md](MOBILE.md) | Arquitetura do app, sessão, armazenamento, recursos do dispositivo, segurança |
| [MOBILE_ROUTES.md](MOBILE_ROUTES.md) | Navegação, telas, componentes e hooks do app |
| [MOBILE_INTEGRATIONS.md](MOBILE_INTEGRATIONS.md) | Cada chamada do app à API, cobertura e divergências |
| [MOBILE_BUILD.md](MOBILE_BUILD.md) | Build local, APK/AAB, ambiente, lacunas para produção |
| [PLATFORM_INTEGRATION.md](PLATFORM_INTEGRATION.md) | Web x backend x app: o que é compartilhado, exclusivo e divergente |

## Glossário

| Termo | Significado |
|---|---|
| Prestação | Processo de prestação de contas (tabela `public_accountability`) |
| Item | Um dos 24 documentos do checklist |
| Pausada | Prestação oculta para os usuários enquanto o admin ajusta |
| Finalizada | Todos os itens confirmados ou status de conclusão; vai para o Histórico Anual |
| Admin principal | Administrador mais antigo; não pode ser rebaixado nem excluído |
| OpenWA | Gateway que envia mensagens pelo WhatsApp Web |
