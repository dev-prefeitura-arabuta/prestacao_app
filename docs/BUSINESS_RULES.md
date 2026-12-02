# Regras de Negócio

> Regras extraídas do código. A maior parte está nos services de [`web/app/Services/`](../web/app/Services/), compartilhados entre web e API mobile. Onde web e mobile divergem, a diferença está indicada (detalhes em [PLATFORM_INTEGRATION.md](PLATFORM_INTEGRATION.md)).

## 1. Conceitos

| Conceito | Definição |
|---|---|
| **Prestação de contas** | Processo com título, descrição, prazo e um subconjunto dos 24 itens de checklist (`enabled_items`). Tabela `public_accountability` |
| **Item** | Um dos 24 documentos exigidos (ex.: 01 Balancete, 03 Notas fiscais, 08 Acervo fotográfico, 24 Termo de encerramento). Lista fixa em `Accountability::getItems()` |
| **Anexo** | Arquivo enviado para um item de uma prestação |
| **Status do item** | `pendente`, `enviado`, `confirmado`, `rejeitado`, `prazo_vencido` |
| **Permissão por item** | Cada usuário comum é responsável por certos números de item, válidos em **todas** as prestações |
| **Administrador principal** | Admin mais antigo (não desenvolvedor), marcado em `is_primary_admin` |
| **Conta de desenvolvedor** | Admin técnico (`is_developer`) que não participa do negócio |

## 2. Ciclo de vida do item

```mermaid
stateDiagram-v2
    [*] --> pendente: prestação criada (sem linha de status)
    pendente --> prazo_vencido: prazo passou (calculado na leitura, sem linha gravada)
    pendente --> enviado: usuário envia (precisa de anexo)
    prazo_vencido --> enviado: usuário envia
    rejeitado --> enviado: usuário corrige e reenvia
    enviado --> confirmado: admin confirma (individual ou em lote)
    enviado --> rejeitado: admin rejeita com motivo
    confirmado --> rejeitado: admin rejeita
    rejeitado --> confirmado: admin confirma
    enviado --> pendente: último anexo excluído
    rejeitado --> pendente: último anexo excluído
    confirmado --> [*]
```

Regras ([`ItemReviewService`](../web/app/Services/ItemReviewService.php), [`AccountabilitySubmissionService`](../web/app/Services/AccountabilitySubmissionService.php), [`AttachmentService`](../web/app/Services/AttachmentService.php)):

1. **Status calculado**: sem linha em `public_accountability_item_statuses`, o item é `prazo_vencido` se o prazo já passou, senão `pendente`. O status `prazo_vencido` só é **gravado** se o admin o escolher manualmente.
2. **Envio** marca como `enviado` apenas itens em `pendente`, `rejeitado` ou `prazo_vencido` (itens já `enviado`/`confirmado` não mudam).
3. **Confirmar ou rejeitar** exige ao menos um anexo no item.
4. **Rejeitar** exige motivo; apaga os lançamentos de planilha daquele item; avisa por e-mail e WhatsApp quem enviou anexos no item (exceto admins).
5. **Confirmar em lote** confirma todos os itens `enviado` que tenham anexo e estejam habilitados.
6. **Excluir o último anexo** de um item volta o status para `pendente` (inclusive se estava `confirmado`, quando quem exclui é admin).
7. Só admins alteram status (exceção na web: ver §8.2).

## 3. Visibilidade das prestações (lista "em aberto")

[`AccountabilityListingService::activeFor`](../web/app/Services/AccountabilityListingService.php), usado pelo web e pela API:

| Regra | Admin | Usuário |
|---|---|---|
| Finalizadas aparecem? | Não (vão para o Histórico Anual) | Não |
| Pausadas aparecem? | Sim | Não |
| Precisa ter itens liberados? | — | Sim (interseção entre permissões e itens habilitados) |
| Já enviada some? | — | Sim, se tem algum item `enviado/confirmado` **e** nenhum `rejeitado` **e** nenhum anexo ainda não enviado |
| Progresso | % de itens visíveis com ao menos um anexo | idem |

**Finalizada** (`Accountability::isFinalized`): `status` explícito de conclusão (`completed`, `finalizado`, `finalizada`, `concluido`, `concluida`) **ou** todos os itens habilitados `confirmado`.

> Atenção: o formulário web oferece o status `concluida`. Como ele está na lista acima, marcar `concluida` tira a prestação da lista e a leva ao Histórico Anual mesmo com itens pendentes.

## 4. Acesso ao detalhe (usuário comum)

| Regra | Web (`/accountability/{id}`) | Mobile (`GET /accountabilities/{id}`) |
|---|---|---|
| Prestação pausada | Bloqueia | Bloqueia (403) |
| Sem itens liberados | Mostra vazio | Bloqueia (403) |
| Finalizada | Mostra | Bloqueia (403) |
| Já enviada (regra do §3) | Mostra, ocultando itens `enviado`/`confirmado` | Bloqueia (403) |
| Itens exibidos | Só permitidos e não enviados/confirmados | Todos os permitidos (com status) |

## 5. Anexos

[`AttachmentService`](../web/app/Services/AttachmentService.php) e [`UploadedFiles`](../web/app/Support/UploadedFiles.php):

- Tipos aceitos: `pdf`, `jpg`, `jpeg`, `png`, `webp`, `zip`. Se a extensão do nome faltar ou estiver errada, usa o MIME real (fotos de câmera).
- Tamanho máximo: **15 MB** por arquivo (o limite do PHP `upload_max_filesize` também se aplica → 413).
- O item precisa estar habilitado na prestação.
- Usuário comum: só em itens com permissão e que **não** estejam `confirmado`.
- Exclusão por usuário comum: só anexos **próprios**, em item permitido e não confirmado. Admin exclui qualquer um.
- Visualização/download: o usuário precisa ter permissão no item (não é verificada a prestação).
- Idempotência (mobile): `client_upload_id` (8–64 caracteres `[A-Za-z0-9_-]`), único no banco; reenvio devolve o anexo existente com `duplicate: true`.
- Excluir anexo também apaga lançamentos de planilha ligados a ele.
- **Não verificado**: prestação pausada ou finalizada (upload continua aceito).

## 6. Envio para avaliação

| Regra | Web | Mobile |
|---|---|---|
| Quem pode | Só usuário comum (admin recebe 403: "use Enviar por E-mail") | idem |
| Pré-condição | Pelo menos 1 item permitido com anexo | **Todos** os itens permitidos com anexo |
| Itens enviados | Os que têm anexo | Todos os permitidos (todos têm anexo) |
| Notificação interna aos admins | Sim ("Envio de anexos concluído" ou "Todos os anexos enviados!") | Sim |
| WhatsApp aos admins | Não | Sim, se `notify_admin` (padrão) e OpenWA ativo |
| Envio por item | Sim (`/item/{n}/submit`) | Não existe |

## 7. Prestações (criação, edição, pausa, duplicação, exclusão)

| Regra | Valor |
|---|---|
| Quem cria/edita/pausa/exclui | Admin (checado dentro dos métodos na web; `auth.mobile:admin` na API) |
| Título | 3–100 caracteres |
| Descrição | até 5000 |
| Prazo | Opcional; data válida entre 2000 e 2100 (web: `AAAA-MM-DD`; API: também `DD/MM/AAAA`, via [`DateInput`](../web/app/Support/DateInput.php)) |
| Itens | 1 a 24. Web exige ≥ 1; API trata vazio como "todos" |
| Status | `aberta`, `em_analise`, `concluida` (API: opcional, padrão `aberta`) |
| Pausa | Oculta dos usuários comuns; admin continua vendo |
| Duplicar (web) | Cria "Cópia de …" **pausada**, sem prazo, mesmos itens e descrição |
| Duplicar (mobile) | Abre o formulário de criação preenchido → cria **ativa** com o prazo informado |
| Exclusão | Lógica (`deleted_at`); arquivos ficam no disco |
| Envio por e-mail (web, admin) | Destinatários separados por `,` ou `;`, cada um validado; anexos até somar 20 MB (os excedentes são ignorados e informados) |

## 8. Regras com comportamento a observar

### 8.1 Histórico anual

- Ano da prestação = ano de `created_at` (senão do prazo, senão o ano atual).
- Só lista finalizadas. No web mostra totais de arquivos, receitas e despesas (da planilha) e progresso; no mobile só título e prazo.

### 8.2 Envio por item na web (`submitItem`)

O método verifica apenas: item existe entre os 24, permissão do usuário e existência de anexo. **Não** verifica se a prestação existe, se está pausada/finalizada, se o item está habilitado nela nem se o item já está `confirmado`. Uma requisição direta pode, portanto, voltar um item `confirmado` para `enviado`.

## 9. Usuários e permissões

Ver [USER_PERMISSIONS.md](USER_PERMISSIONS.md). Regras de dados:

- Nome 3–100; e-mail único (minúsculas); senha ≥ 6; WhatsApp opcional, mas se informado precisa ser telefone brasileiro válido (DDD existente; celular 11 dígitos começando com 9 ou fixo 10 dígitos começando com 2–5), armazenado como `(DD) NNNNN-NNNN`.
- Administrador principal não pode virar usuário comum nem ser excluído.
- Conta de desenvolvedor é sempre admin e só é vista/editada por outro desenvolvedor.
- Ninguém exclui a própria conta logada.

## 10. Recuperação de senha

[`PasswordResetService`](../web/app/Services/PasswordResetService.php):

- Código de 6 dígitos, guardado como SHA-256, válido por **90 segundos**.
- Resposta sempre genérica (não revela se o e-mail existe).
- Novo código invalida os anteriores.
- 5 códigos errados para o mesmo e-mail (janela de 1 h) invalidam todos os códigos ativos.
- Web: após validar o código, há 10 minutos (`VERIFIED_TTL_SECONDS`) para definir a senha. Mobile: o código é validado de novo na etapa final (precisa ainda estar dentro dos 90 s).
- Depende de SMTP ativo; sem ele, erro.

## 11. Notificações e cobranças

| Evento | Canal | Destinatário | Condição |
|---|---|---|---|
| Envio de prestação (web/mobile) | Notificação interna (sininho) | Admins de negócio com notificações ativas | Sempre |
| Envio de item (web) | Notificação interna | idem | Usuário comum |
| Envio de prestação (mobile) | WhatsApp | Admins com WhatsApp válido | `notify_admin` e OpenWA ativo |
| Rejeição de item | E-mail + WhatsApp | Quem enviou anexos no item (não admins) | SMTP / OpenWA ativos |
| Cobrança manual (mobile) | WhatsApp via servidor; senão link `wa.me` | Usuário escolhido | Usuário com WhatsApp |
| Cobrança manual (web, `/pendencias`) | Link `wa.me` (o admin envia pelo próprio WhatsApp) | Usuário | Usuário com WhatsApp |
| Alerta de atraso | WhatsApp | Responsáveis por itens `pendente/rejeitado/prazo_vencido` em prestações vencidas | Diário 08:00 ou manual; 1 aviso por usuário/item/dia (salvo `--force`) |

Texto da cobrança agrupada (`ReviewController::reminderText`): lista "• Prestação — Item NN (rejeitado…)(prazo vencido)". O alerta de atraso ([`OverdueWhatsappNotifierService`](../web/app/Services/OverdueWhatsappNotifierService.php)) ajusta gênero do nome e do item no texto e inclui o link do portal (`APP_URL`).

## 12. Atualizações de 02/12/2026 (resumo)

> Regras introduzidas depois da redação deste documento. Detalhes, critérios de aceite e decisões em aberto em [REQUIREMENTS.md](REQUIREMENTS.md).

- **Esferas Estadual/Federal**: toda prestação tem `sphere` (padrão `estadual`). As permissões de usuário passam a ser **por item e por esfera**. Web: esfera escolhida na sidebar (sessão); app: cabeçalho `X-Sphere`. Listas, fila, pendências, históricos e auditoria mostram só a esfera ativa; o detalhe usa a esfera da prestação.
- **Catálogo de checklist** (`accountability_checklist_items`): substitui a lista fixa de 24 itens das seções 1 e 5. Admin edita no web (`/checklist-items`). Número do item é imutável; item em uso por qualquer prestação da esfera (inclusive excluída) não pode ser removido; remover apaga as permissões do item. Renomear afeta também prestações já existentes. Sem itens na esfera, não é possível criar prestação.
- **Visualizador** (`role = 'viewer'`): vê tudo como o admin e não grava nada (middleware `readonly` na web e na API). Exceções: trocar esfera, notificações, assistente documental e o próprio perfil. Não aparece em Pendências e não recebe notificações (`businessAdmins` só inclui `admin`).
- **Fotos geolocalizadas**: fotos da câmera do app exigem GPS; o servidor grava `latitude/longitude/location_accuracy` e carimba data/hora, coordenadas e endereço na imagem (sobrescreve o arquivo). Coordenada fora da faixa → 422. Galeria, arquivos e uploads web ficam sem localização.
- **Impressão da auditoria**: `GET /history/{id}/print` (admin e visualizador), registros em ordem cronológica.
