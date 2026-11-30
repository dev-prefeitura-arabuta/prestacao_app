# Fluxos Operacionais

> Fluxos de ponta a ponta, indicando a plataforma de cada passo. Regras detalhadas em [BUSINESS_RULES.md](BUSINESS_RULES.md).

## 1. Ciclo completo de uma prestação

```mermaid
flowchart TD
    A[Admin cria prestação<br/>web ou app] --> B{Pausada?}
    B -->|sim: cópia via web| B1[Admin ajusta título/prazo e reativa]
    B1 --> C
    B -->|não| C[Usuários veem a prestação<br/>só com seus itens]
    C --> D[Usuário anexa documentos<br/>web: upload múltiplo<br/>app: câmera/galeria/arquivo, inclusive offline]
    D --> E[Usuário envia<br/>web: itens com anexo ou item a item<br/>app: todos os itens precisam de anexo]
    E --> F[Itens = enviado<br/>notificação interna aos admins<br/>app: + WhatsApp opcional]
    F --> G[Admin avalia em 'Para avaliar'<br/>web ou app]
    G -->|confirmar| H[Item = confirmado]
    G -->|rejeitar + motivo| I[Item = rejeitado<br/>e-mail + WhatsApp a quem enviou]
    I --> D
    H --> J{Todos os itens<br/>confirmados?}
    J -->|não| G
    J -->|sim| K[Prestação finalizada<br/>sai da lista → Histórico Anual]
    K --> L[Admin gera PDF consolidado<br/>ou envia por e-mail — só web]

    C -.prazo vence.-> M[Itens sem status → prazo_vencido]
    M -.08:00 diário.-> N[Alerta WhatsApp aos responsáveis]
    C -.admin.-> O[Cobrança manual<br/>web: link wa.me<br/>app: OpenWA ou wa.me]
```

## 2. Login

```mermaid
sequenceDiagram
    actor U as Pessoa
    participant W as Web (sessão)
    participant M as App
    participant API as /api/mobile
    participant DB as users

    alt Web
        U->>W: POST /login {login, password}
        W->>DB: busca por e-mail + password_verify
        W-->>U: sessão (user_id, role, is_developer) → /accountability ou /logs
    else App
        U->>M: e-mail + senha
        M->>API: POST /login {email, password}
        API->>DB: idem
        API-->>M: {token (7 dias), user}
        M->>M: salva token e usuário no AsyncStorage
        M-->>U: Menu (admin) / Prestações (usuário) / Desenvolvedor
    end
```

Limites: 5 tentativas/min por e-mail+IP e 20/min por IP em ambos.

## 3. Recuperação de senha

```mermaid
sequenceDiagram
    actor U as Pessoa
    participant C as Web ou App
    participant S as PasswordResetService
    participant SMTP as SMTP

    U->>C: e-mail
    C->>S: issueCode
    S->>SMTP: código de 6 dígitos (válido 90 s)
    C-->>U: mensagem genérica
    U->>C: código
    C->>S: verifyCode (5 erros/h invalidam)
    U->>C: nova senha (≥ 6)
    C->>S: resetPassword (web: até 10 min após validar; app: revalida o código)
    C-->>U: volta ao login
```

## 4. Upload offline no app

1. Usuário escolhe foto/arquivo; o app gera `client_upload_id` e tenta enviar.
2. Falha de rede → cópia do arquivo e metadados em `upload-queue/` no aparelho; aviso "Salvo no aparelho".
3. `useUploadQueue` tenta de novo a cada 30 s e quando o app volta ao primeiro plano.
4. Servidor grava o anexo; se o mesmo `client_upload_id` chegar de novo, devolve `duplicate: true` sem duplicar.
5. Resposta 401 pausa a fila até novo login; 5xx/408/429 tentam depois; outras recusas (ex.: item confirmado) marcam o envio como "recusado" para o usuário remover.
6. Enquanto houver anexo pendente, o botão "Confirmar Envio" fica bloqueado.
7. No logout com fila, o usuário escolhe manter (envia no próximo login da mesma conta) ou descartar.

Somente lista e detalhe de prestações ficam disponíveis offline (última cópia salva). Avaliação, criação, cobrança e envio exigem conexão.

## 5. Avaliação pelo administrador

1. Admin abre "Para avaliar" (web `/review` ou app) — itens `enviado`, mais antigos primeiro.
2. Abre o item, visualiza anexos.
3. **Confirmar**: item vira `confirmado`; o usuário não pode mais alterar anexos daquele item.
4. **Rejeitar**: escolhe motivos prontos e/ou escreve; o item vira `rejeitado`, os lançamentos de planilha do item são apagados e quem enviou recebe e-mail e WhatsApp (se ativos). A prestação volta a aparecer na lista do usuário.
5. **Confirmar enviados**: confirma em lote todos os `enviado` da prestação.

## 6. Cobrança

| Caminho | Web | App |
|---|---|---|
| Por pessoa (todas as pendências) | `/pendencias` → link `wa.me` com texto pronto; o admin envia do próprio WhatsApp; **não** registra auditoria | Pendências por Pessoa → `remind-whatsapp` (OpenWA); se não entregar, abre `wa.me`; registra auditoria |
| Por prestação ou item | — | Detalhe/item → "Cobrar" → escolhe pessoa → OpenWA; se não entregar, vai para a fila local com reenvio a cada 45 s |
| Automática por atraso | Comando diário 08:00 ou botão em Configurações (dev) | — |

## 7. Notificações internas (sininho)

- Criadas no envio de prestação (web e app) e no envio de item (web), uma por admin de negócio com notificações ativas.
- Web: lidas pelo `navbar` via `/notifications`.
- App: *polling* a cada 30 s com o app aberto. Tocar numa notificação marca como lida e abre a prestação.
- Cada admin pode pausar as notificações; enquanto pausado, novas notificações não são criadas para ele.

## 8. Encerramento e arquivo

1. Prestação finalizada (todos confirmados ou status de conclusão) aparece no Histórico Anual pelo ano de criação.
2. Web: PDF consolidado gerado no navegador (capa configurável, índice, anexos PDF e imagens; ZIPs são abertos com JSZip) e envio por e-mail com anexos até 20 MB.
3. App: apenas consulta do histórico e do detalhe.

## 9. Administração técnica (desenvolvedor)

1. `php artisan app:developer email@dominio` (o admin principal não pode ser desenvolvedor).
2. Login web leva a `/logs`.
3. Configurações → SMTP, WhatsApp (salvar, ativar, iniciar sessão, ler QR, testar, disparar alertas) e IA.
4. No app, a conta só acessa o perfil e o atalho para o painel web.
