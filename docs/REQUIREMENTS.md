# Requisitos do Sistema

> Levantamento de 02/12/2026, feito a partir do código (inclusive alterações ainda não commitadas nessa data) e dos demais documentos de [`docs/`](README.md). Descreve o sistema **como ele é hoje**, sem propor reescrita. Contexto: só manutenção, ~30 usuários, hospedagem simples (Oracle Always Free + Gmail SMTP).
>
> **Atenção:** parte da documentação anterior ([BUSINESS_RULES.md](BUSINESS_RULES.md), [USER_PERMISSIONS.md](USER_PERMISSIONS.md), [DATABASE.md](DATABASE.md), [ROUTES.md](ROUTES.md)) foi escrita antes das esferas Estadual/Federal, do catálogo de checklist editável e do papel Visualizador. Onde houver conflito, vale este documento e o código.

Convenções: **RF** = requisito funcional, **RNF** = não funcional, **DEC** = decisão em aberto. Os IDs `SEC-xx`, `BUS-xx`, `MOB-xx`, `WEB-xx` referem-se a [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).

---

## 1. Atores e perfis

### 1.1 Perfis

| Perfil | Como é definido | Propósito |
|---|---|---|
| **Usuário de setor** | `users.role = 'user'` | Responsável por anexar e enviar os documentos de certos itens do checklist. Permissões por **número de item e por esfera** (`user_accountability_permissions.sphere`), válidas para todas as prestações daquela esfera |
| **Administrador** | `role = 'admin'`, `is_developer = false` | Gestor: cria prestações, avalia itens, cobra, gerencia usuários, catálogo de checklist e configurações gerais |
| **Administrador principal** | Admin com `is_primary_admin = true` (o mais antigo não desenvolvedor) | Igual ao admin, mas não pode ser rebaixado, excluído nem virar desenvolvedor |
| **Desenvolvedor** | `role = 'admin'` + `is_developer = true`, só via `php artisan app:developer` | Configurações técnicas (SMTP, WhatsApp/OpenWA, IA) e logs. Não participa do negócio; invisível para os demais admins |
| **Visualizador** (`viewer`) | `role = 'viewer'` (migração `2026_12_02_000003`) | Enxerga as prestações **como o administrador** (todas, inclusive pausadas, todos os itens, fila de avaliação, pendências, históricos, auditoria), mas **não grava nada**. Implementado em [`Role`](../web/app/Support/Role.php), [`EnsureReadOnlyAllowed`](../web/app/Http/Middleware/EnsureReadOnlyAllowed.php) (`readonly`) e `Actor::assertCanWrite()` |

Exceções de gravação liberadas ao Visualizador: trocar a esfera exibida (`POST /sphere`), marcar/pausar notificações e perguntar ao assistente documental (`/accountability/{id}/assistant`). Também edita o próprio perfil (rotas fora do grupo `readonly`).

### 1.2 O que cada perfil faz, por canal

Legenda: ✓ permitido · ✗ bloqueado no servidor · — não existe no canal · ✓* com restrição descrita.

| Funcionalidade | Usuário (web / app) | Admin (web / app) | Visualizador (web / app) | Desenvolvedor (web / app) |
|---|---|---|---|---|
| Login, recuperação de senha, perfil próprio | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ (no app só o perfil) |
| Trocar esfera Estadual/Federal | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | — / — |
| Listar prestações em aberto | ✓* só com itens liberados / idem | ✓ inclusive pausadas / idem | ✓ como admin / idem | ✗ (vai para Logs) / ✗ |
| Detalhe da prestação | ✓* abre mesmo já enviada, oculta itens enviados / ✓* 403 se já enviada, finalizada ou sem itens | ✓ / ✓ | ✓ só abre itens com anexo / idem | ✗ / ✗ |
| Anexar arquivos | ✓ upload múltiplo / ✓ câmera (com GPS), galeria, arquivo, offline | ✓ / ✓ | ✗ / ✗ | ✗ / ✗ |
| Excluir anexo | ✓* só próprio, item não confirmado / idem | ✓ qualquer / ✓ | ✗ / ✗ | ✗ / ✗ |
| Visualizar/baixar anexo | ✓* itens permitidos / idem | ✓ / ✓ | ✓ / ✓ | ✗ / ✗ |
| Enviar prestação para avaliação | ✓* parcial (itens com anexo) / ✓* exige anexo em **todos** os itens | ✗ / ✗ | ✗ / ✗ | ✗ / ✗ |
| Enviar item individual | ✓ / — | ✓ (sem efeito prático) / — | ✗ / — | ✗ / — |
| Criar prestação | ✗ / ✗ | ✓ / ✓ | ✗ / ✗ | ✗ / ✗ |
| Editar, pausar, excluir prestação | ✗ / — | ✓ / — | ✗ / — | ✗ / — |
| Duplicar prestação | ✗ / ✗ | ✓ cria **pausada, sem prazo** / ✓ formulário preenchido, cria **ativa** | ✗ / ✗ | ✗ / ✗ |
| Confirmar/rejeitar item, confirmar em lote | ✗ / ✗ | ✓ / ✓ | ✗ / ✗ | ✗ / ✗ |
| Para avaliar, Pendências por pessoa | ✗ / ✗ | ✓ / ✓ | ✓ consulta / ✓ consulta | ✗ / ✗ |
| Cobrar por WhatsApp | ✗ / ✗ | ✓ link `wa.me` / ✓ OpenWA com fallback `wa.me` | ✗ / ✗ | Disparo manual do alerta de atraso / — |
| Histórico anual | ✗ / ✗ | ✓ com totais / ✓ só título e prazo | ✓ / ✓ | ✗ / ✗ |
| Auditoria | ✗ / ✗ | ✓ lista, detalhe e **impressão** / ✓ últimos 40 registros | ✓ / ✓ | ✗ / ✗ |
| Relatório, PDF consolidado, assistente | ✓* itens permitidos / — | ✓ / — | ✓ / — | ✗ / — |
| Enviar prestação por e-mail | ✗ / — | ✓ / — | ✗ / — | ✗ / — |
| Notificações (sininho) | ✗ / ✗ | ✓ / ✓ (*polling* 30 s) | ✓* rota liberada, mas **nunca recebe** notificações / idem | ✗ / ✗ |
| Usuários e permissões | ✗ / ✗ | ✓ CRUD / ✓* só listar e editar | ✗ / ✗ | ✓ vê todos / ✗ |
| Catálogo de itens do checklist | ✗ / ✗ | ✓ / — (só leitura via `GET /checklist-items`) | ✗ / ✗ | ✓ (rota `admin` aceita) / — |
| Configurações gerais e capa do PDF | ✗ / ✗ | ✓ / — | ✗ / ✗ | ✓ / — |
| SMTP, WhatsApp, IA, Logs | ✗ / ✗ | ✗ / ✗ | ✗ / ✗ | ✓ / — |

### 1.3 Divergências entre canais e entre perfis

| # | Divergência | Impacto | Ver |
|---|---|---|---|
| D1 | Pré-condição de envio: web aceita envio parcial; app exige anexo em todos os itens | Usuário tem experiências diferentes; um envio parcial pelo web some da lista do app | DEC-02 |
| D2 | Duplicar: web cria pausada e sem prazo; app cria ativa com prazo | Cópia ativa fica visível aos usuários imediatamente | DEC-03 |
| D3 | Detalhe de prestação já enviada: web abre (oculta itens enviados), app 403 | Usuário não consegue rever o que enviou pelo app | RF-13 |
| D4 | Mudança de perfil vale na hora no app e só no próximo login na web | Admin rebaixado continua admin na web até sair (SEC-09) | RNF-03 |
| D5 | Foto de perfil: web exige login; API é pública | Enumeração de fotos (SEC-10) | RNF-07 |
| D6 | Geolocalização: só fotos da **câmera do app** têm GPS; galeria, arquivos e uploads web ficam sem localização | Prova de local da obra não é uniforme | DEC-08 |
| D7 | Visualizador tem rota de notificações, mas `AdminNotification::notifyAdmins` usa `User::businessAdmins()` (só `role = admin`) | Sininho do visualizador fica sempre vazio | DEC-07 |
| D8 | Auditoria: web tem lista completa, detalhe e impressão; app só os últimos 40 registros da esfera | Consulta detalhada só no web | — |
| D9 | Gestão de usuários no app não cria nem exclui | Admin precisa do web para cadastrar | DEC-06 |
| D10 | Catálogo de checklist só é editável no web; o app mostra "Cadastre os itens no painel web" se a esfera estiver vazia | Esperado | — |

---

## 2. Requisitos funcionais

Cada RF tem critérios de aceite (CA) verificáveis. Referências de código relativas a `web/` e `mobile/`.

### 2.1 Acesso e conta

**RF-01 — Login no portal web.** O sistema autentica por e-mail e senha e grava na sessão `user_id`, `user_role`, `is_developer`.
- CA1: credenciais válidas redirecionam para `/accountability` (ou `/logs` se desenvolvedor).
- CA2: senha errada não autentica e não revela qual campo está errado.
- CA3: rotas protegidas sem sessão redirecionam para `/login`.
- CA4: mais de 5 tentativas/min por e-mail+IP (ou 20/min por IP) recebem bloqueio temporário.
- Código: [`AuthController`](../web/app/Http/Controllers/AuthController.php), `AppServiceProvider` (`throttle:login`).

**RF-02 — Login no app.** `POST /api/mobile/login` emite token Bearer válido por 7 dias; o app guarda token e usuário no aparelho.
- CA1: token emitido autentica `GET /me`; token revogado ou expirado recebe 401.
- CA2: `POST /logout` revoga o token no servidor.
- CA3: o app direciona admin e visualizador ao Menu, usuário às Prestações e desenvolvedor só ao Perfil.
- Código: [`MobileApiController::login`](../web/app/Http/Controllers/Api/MobileApiController.php), [`MobileTokenService`](../web/app/Services/MobileTokenService.php), [`App.tsx`](../mobile/App.tsx). Observação: o app **não chama** `/logout` ao sair (SEC-04).

**RF-03 — Recuperação de senha (web e app).** Código de 6 dígitos enviado por e-mail, válido por 90 s.
- CA1: resposta genérica, sem revelar se o e-mail existe.
- CA2: novo código invalida os anteriores; 5 códigos errados em 1 h invalidam todos.
- CA3: web: após validar o código, 10 min para definir a senha; app: o código é revalidado na etapa final.
- CA4: nova senha ≥ 6 caracteres; sem SMTP ativo, mensagem de erro.
- Código: [`PasswordResetService`](../web/app/Services/PasswordResetService.php).

**RF-04 — Perfil próprio.** Qualquer perfil edita nome, e-mail, WhatsApp, senha e foto.
- CA1: e-mail único (minúsculas); WhatsApp opcional, mas se informado deve ser telefone brasileiro válido, gravado como `(DD) NNNNN-NNNN`.
- CA2: troca de senha exige confirmação igual.
- CA3: avatar só em formato de imagem aceito; remoção apaga o arquivo.
- Código: [`ProfileService`](../web/app/Services/ProfileService.php), [`ProfileController`](../web/app/Http/Controllers/ProfileController.php), `MobileApiController::updateProfile`.

### 2.2 Esferas e catálogo de checklist

**RF-05 — Esfera ativa (Estadual/Federal).** Toda prestação pertence a uma esfera (`public_accountability.sphere`, padrão `estadual`). O usuário escolhe a esfera em que está trabalhando.
- CA1: web: seletor na sidebar (`POST /sphere`), guardado na sessão; ao trocar, telas de detalhe voltam para a lista da seção.
- CA2: app: seletor no cabeçalho do Menu, Prestações, Para avaliar, Pendências, Histórico anual e Auditoria; enviado em todas as chamadas no cabeçalho `X-Sphere`; ao trocar, a tela é recriada.
- CA3: listas, fila de avaliação, pendências, histórico anual e auditoria do app mostram só a esfera ativa.
- CA4: o detalhe de uma prestação usa sempre a esfera **da prestação**, não a ativa.
- CA5: valor ausente ou inválido = Estadual.
- Código: [`Sphere`](../web/app/Enums/Sphere.php), [`ActiveSphere`](../web/app/Support/ActiveSphere.php), [`SphereController`](../web/app/Http/Controllers/SphereController.php), [`AppHeader.tsx`](../mobile/src/components/AppHeader.tsx).

**RF-06 — Catálogo de itens por esfera.** Os itens do checklist deixam de ser fixos no código e ficam em `accountability_checklist_items` (esfera, número, título até 500, título curto até 40). Só admin, pelo web (`/checklist-items`).
- CA1: novo item recebe o próximo número da esfera (maior + 1).
- CA2: o número de um item nunca muda; renomear é sempre permitido.
- CA3: item usado em qualquer prestação da esfera (inclusive excluídas: habilitado, com status ou anexo) **não pode ser removido**; a mensagem sugere renomear.
- CA4: remover item apaga as permissões de usuário daquele item na esfera.
- CA5: sem itens na esfera, criar prestação é bloqueado (web redireciona ao catálogo; API 422).
- Código: [`ChecklistItemService`](../web/app/Services/ChecklistItemService.php), [`ChecklistItemController`](../web/app/Http/Controllers/ChecklistItemController.php), [`ChecklistItemRequest`](../web/app/Http/Requests/ChecklistItemRequest.php), `GET /api/mobile/checklist-items`.

**RF-07 — Carga inicial dos catálogos.** Estadual com os 24 itens históricos; Federal com cópia dos 24 itens do Estadual, **somente enquanto não existir prestação federal**.
- CA1: após as migrações, as duas esferas têm 24 itens.
- CA2: a cópia não roda (nem sobrescreve) se já houver prestação federal.
- Código: migrações `2026_12_02_000001`, `000002`, `000004`.

### 2.3 Prestações de contas

**RF-08 — Criar prestação.** Admin cria na esfera ativa, pelo web ou app.
- CA1: título 3–100; descrição ≤ 5000; prazo opcional entre 2000 e 2100 (web `AAAA-MM-DD`; API também `DD/MM/AAAA`).
- CA2: web exige ≥ 1 item; API trata lista vazia como "todos os itens da esfera"; itens fora do catálogo são descartados.
- CA3: status inicial `aberta` (opções `aberta`, `em_analise`, `concluida`).
- CA4: registro de auditoria "Prestação de contas {Esfera} criada … com N item(ns)".
- Código: `AccountabilityController::store`, `MobileApiController::createAccountability`, [`NewAccountabilityModal.tsx`](../mobile/src/screens/accountability/NewAccountabilityModal.tsx).

**RF-09 — Editar, pausar/reativar e excluir prestação (web, admin).**
- CA1: edição usa o catálogo da esfera da prestação (a esfera não é editável).
- CA2: pausada fica invisível para usuários de setor; admin e visualizador continuam vendo.
- CA3: exclusão é lógica (`deleted_at`); arquivos permanecem no disco; histórico de auditoria continua consultável.
- Código: `AccountabilityController::update`, `togglePause`, `delete`.

**RF-10 — Duplicar prestação.**
- CA1 (web): cria "Cópia de …" na mesma esfera, **pausada**, sem prazo, com os mesmos itens e descrição.
- CA2 (app): abre o formulário de criação preenchido (título, descrição, itens) e cria na esfera ativa, **ativa**, com o prazo informado.
- Código: `AccountabilityController::duplicate`, `AccountabilityDetailScreen.tsx` (`onDuplicated`). Divergência: DEC-03.

**RF-11 — Lista de prestações em aberto.**
- CA1: finalizadas não aparecem para ninguém (vão para o Histórico Anual).
- CA2: pausadas só para admin/visualizador.
- CA3: usuário de setor só vê prestações com interseção entre suas permissões (na esfera) e os itens habilitados.
- CA4: para o usuário, prestação já enviada some (algum item `enviado`/`confirmado`, nenhum `rejeitado` e nenhum anexo não enviado) e volta se houver rejeição ou anexo novo.
- CA5: progresso = % de itens visíveis com pelo menos um anexo; ordem da mais recente para a mais antiga.
- Código: [`AccountabilityListingService::activeFor`](../web/app/Services/AccountabilityListingService.php).

**RF-12 — Status do item.** `pendente`, `enviado`, `confirmado`, `rejeitado`, `prazo_vencido`.
- CA1: sem linha gravada, o item é `prazo_vencido` se o prazo passou, senão `pendente`.
- CA2: excluir o último anexo de um item volta o status para `pendente`.
- Código: [`AccountabilityItemStatus`](../web/app/Models/AccountabilityItemStatus.php), [`ItemReviewService`](../web/app/Services/ItemReviewService.php).

**RF-13 — Detalhe da prestação.**
- CA1 (usuário, web): bloqueia pausada; mostra só itens permitidos e ainda não enviados/confirmados.
- CA2 (usuário, app): 403 se pausada, finalizada, sem itens liberados ou já enviada; mostra todos os itens permitidos com status.
- CA3 (visualizador): vê como admin; só abre itens que têm anexo; não vê botões de anexar, avaliar, cobrar, duplicar.
- CA4: anexos exibem link "📍 lat,long (±m)" para o Google Maps quando têm localização.
- Código: `AccountabilityController::show`, `MobileApiController::showAccountability`, [`show.blade.php`](../web/resources/views/accountability/show.blade.php), `AccountabilityDetailScreen.tsx`, `AccountabilityItemScreen.tsx`.

**RF-14 — Finalização e Histórico Anual.**
- CA1: prestação é finalizada quando o `status` é de conclusão (`concluida` e sinônimos) **ou** todos os itens habilitados estão `confirmado`.
- CA2: o ano é o de `created_at` (senão do prazo, senão o atual); filtrado pela esfera ativa.
- CA3: web mostra totais de arquivos, receitas/despesas (planilha) e progresso; app só título e prazo.
- Código: `Accountability::isFinalized`, [`AnnualHistoryController`](../web/app/Http/Controllers/AnnualHistoryController.php), `MobileApiController::annualHistory`.

### 2.4 Anexos

**RF-15 — Enviar anexo.**
- CA1: tipos `pdf`, `jpg`, `jpeg`, `png`, `webp`, `zip`; extensão ausente/errada é resolvida pelo MIME real.
- CA2: máximo 15 MB por arquivo (limite do PHP pode responder 413 antes).
- CA3: item precisa estar habilitado na prestação; usuário de setor só em itens permitidos (na esfera da prestação) e não `confirmado`.
- CA4: visualizador recebe 403 "Seu acesso é somente para visualização." (web volta com erro).
- CA5: **não** verifica se a prestação está pausada ou finalizada (BUS-02).
- Código: [`AttachmentService`](../web/app/Services/AttachmentService.php), [`UploadedFiles`](../web/app/Support/UploadedFiles.php).

**RF-16 — Visualizar e baixar anexo.**
- CA1: usuário de setor só em itens permitidos; admin/visualizador em todos.
- CA2: resposta inline com cabeçalhos seguros; arquivo inexistente → 404.
- CA3: não verifica pausa/visibilidade da prestação (BUS-08).
- Código: `AttachmentService::findViewable`.

**RF-17 — Excluir anexo.**
- CA1: usuário de setor só exclui anexo próprio, em item permitido e não confirmado; admin exclui qualquer um.
- CA2: apaga o arquivo e os lançamentos de planilha ligados; último anexo volta o item a `pendente`.

**RF-18 — Upload offline idempotente (app).**
- CA1: sem rede, o arquivo e os metadados (inclusive localização e hora da captura) ficam na fila do aparelho; reenvio a cada 30 s e ao voltar ao primeiro plano.
- CA2: o mesmo `client_upload_id` (8–64 `[A-Za-z0-9_-]`) devolve o anexo existente com `duplicate: true`, inclusive se o item foi confirmado depois.
- CA3: identificador de outro usuário não é reaproveitado; identificador inválido → 422.
- CA4: 401 pausa a fila até novo login; 5xx/408/429 tentam depois; outras recusas marcam o envio como "recusado".
- CA5: enquanto houver anexo pendente, "Confirmar Envio" fica bloqueado; no logout o usuário escolhe manter ou descartar a fila.
- Código: [`uploadQueue.ts`](../mobile/src/offline/uploadQueue.ts), `useUploadQueue.ts`, `AttachmentService::findByClientUploadId`.

**RF-19 — Foto geolocalizada com carimbo (app, câmera).**
- CA1: ao fotografar pela câmera, o app exige permissão de localização e GPS ligado **antes** de abrir a câmera; sem posição (fix em até 20 s ou última leitura com até 5 min), a foto é descartada com aviso.
- CA2: o app envia `latitude`, `longitude`, `location_accuracy`, `captured_at` (ISO 8601 com fuso do aparelho) e, se houver internet, `location_address` (geocodificação reversa do aparelho, ≤ 200 caracteres).
- CA3: o servidor valida a faixa (|lat| ≤ 90, |long| ≤ 180); par incompleto ou inválido → 422 "Localização da foto inválida.".
- CA4: o servidor grava a posição no banco (`latitude`, `longitude`, `location_accuracy`) e **carimba** data/hora, coordenadas e endereço numa faixa no rodapé da imagem (JPG/PNG/WEBP), sobrescrevendo o arquivo e aplicando a rotação EXIF.
- CA5: hora de captura vazia, inválida ou mais de 10 min no futuro → usa a hora do servidor (fuso `America/Sao_Paulo`).
- CA6: falha ao carimbar não impede o anexo (posição continua no banco; erro vai ao log).
- CA7: fotos da galeria, arquivos e uploads pela web não têm localização nem carimbo.
- Código: [`pickImage.ts`](../mobile/src/utils/pickImage.ts), [`PhotoStamp`](../web/app/Support/PhotoStamp.php), `AttachmentService::parseLocation`/`store`, migração `2026_12_02_000005`, fonte em `web/resources/fonts/`.

### 2.5 Envio para avaliação

**RF-20 — Enviar prestação pelo web (usuário de setor).**
- CA1: exige pelo menos um item permitido com anexo; envia esses itens.
- CA2: só muda para `enviado` itens em `pendente`, `rejeitado` ou `prazo_vencido`.
- CA3: admin recebe 403 ("use Enviar por E-mail"); visualizador é barrado pelo `readonly`.
- CA4: notificação interna aos admins de negócio com notificações ativas.
- Código: [`AccountabilitySubmissionService`](../web/app/Services/AccountabilitySubmissionService.php), `AccountabilityController::submitAccountability`.

**RF-21 — Enviar prestação pelo app.**
- CA1: exige anexo em **todos** os itens permitidos (422 caso contrário).
- CA2: mesma regra de status e notificação interna do RF-20.
- CA3: se `notify_admin` (padrão) e OpenWA ativo, envia WhatsApp aos admins com WhatsApp válido.
- Código: `MobileApiController::submitAccountability`.

**RF-22 — Enviar item individual (web).**
- CA1: exige permissão no item e ao menos um anexo.
- CA2: notifica os admins ("Item NN enviado").
- CA3 (lacuna, BUS-01): não verifica prestação existente/pausada/finalizada, item habilitado nem status `confirmado`.
- Código: `AccountabilityController::submitItem`.

### 2.6 Avaliação

**RF-23 — Fila "Para avaliar".** Lista itens `enviado` com anexo, da esfera ativa, mais antigos primeiro (web `/review`, app `review-queue`).

**RF-24 — Confirmar ou rejeitar item.**
- CA1: só admin; exige ao menos um anexo no item e item habilitado.
- CA2: rejeitar exige motivo (motivos prontos e/ou texto); apaga lançamentos de planilha do item; avisa por e-mail e WhatsApp quem enviou anexos (exceto admins); falha no aviso não impede a rejeição.
- CA3: confirmar não envia aviso; item confirmado não aceita anexo/exclusão do usuário de setor.
- Código: [`ItemReviewService`](../web/app/Services/ItemReviewService.php), [`RejectionNotifier`](../web/app/Services/RejectionNotifier.php).

**RF-25 — Confirmar em lote.** Confirma todos os itens `enviado` com anexo e habilitados; sem nenhum, avisa.

### 2.7 Cobrança e notificações

**RF-26 — Pendências por pessoa.** Lista, por usuário de setor (visualizadores e admins excluídos), os itens pendentes/rejeitados/vencidos da esfera ativa, separando "falta anexar" de "falta clicar em Enviar".
- CA1 (web): link `wa.me` com texto pronto; não registra auditoria.
- CA2 (app): `remind-whatsapp` via OpenWA; se não entregar ou estiver inativo, devolve link `wa.me`; registra auditoria.
- Código: [`PendingByUserService`](../web/app/Services/PendingByUserService.php), [`ReviewController`](../web/app/Http/Controllers/ReviewController.php).

**RF-27 — Alerta diário de atraso por WhatsApp.** Comando `whatsapp:notify-overdue` às 08:00 (ou manual pelo desenvolvedor).
- CA1: avisa responsáveis por itens `pendente`/`rejeitado`/`prazo_vencido` em prestações vencidas; no máximo 1 aviso por usuário/item/dia (salvo `--force`).
- CA2: envio e falha ficam na auditoria como "Sistema (automático)"; `--dry-run` não registra.
- Código: [`OverdueWhatsappNotifierService`](../web/app/Services/OverdueWhatsappNotifierService.php).

**RF-28 — Notificações internas (sininho).**
- CA1: criadas no envio de prestação (web/app) e de item (web), uma por admin de negócio com notificações ativas.
- CA2: web lê via `/notifications`; app faz *polling* a cada 30 s; tocar marca como lida e abre a prestação.
- CA3: cada admin pode pausar; enquanto pausado, não recebe novas.

### 2.8 Auditoria, relatórios e saídas

**RF-29 — Trilha de auditoria.** Toda ação relevante (criação, envio, avaliação, exclusão de anexo, cobrança, alertas automáticos) grava em `public_accountability_history`.
- CA1: textos até 2000 caracteres; `log()` nunca derruba a ação, mas reporta a falha no log.
- CA2: `user_id = 0` é exibido como "Sistema (automático)".

**RF-30 — Consulta da auditoria.**
- CA1 (web): `/history` uma linha por prestação (total e última ação); `/history/{id}` trilha completa, inclusive de prestações excluídas; 404 se inexistente.
- CA2 (app): últimos 40 registros da esfera ativa.
- CA3: acesso de admin e visualizador; usuário de setor é redirecionado.

**RF-31 — Impressão do histórico de auditoria (web).** `GET /history/{id}/print`, com botão na tela de detalhe.
- CA1: cabeçalho "Relatório de Histórico de Auditoria", nome/logo do órgão, título e `#id` da prestação, esfera, quem imprimiu e quando.
- CA2: registros somente daquela prestação, em ordem **cronológica**.
- CA3: 404 se inexistente; usuário de setor redirecionado.
- Código: `AuditHistoryController::print`, [`audit_history/print.blade.php`](../web/resources/views/audit_history/print.blade.php).

**RF-32 — PDF consolidado (web).** Montado no navegador: capa configurável, índice, anexos PDF e imagens (ZIP aberto com JSZip). Disponível a quem vê a prestação (itens permitidos para o usuário de setor).

**RF-33 — Envio da prestação por e-mail (web, admin).** Destinatários separados por `,`/`;`, cada um validado; anexos até somar 20 MB (os excedentes são listados como ignorados).

**RF-34 — Relatório e assistente documental (web).** Relatório mostra extrações antigas de IA; assistente local responde JSON. Análise por IA desativada (503).

### 2.9 Administração

**RF-35 — Gestão de usuários (web).** Admin cria, edita, exclui usuários com perfil `admin`, `user` ou `viewer` e permissões por item **em cada esfera**.
- CA1: nome 3–100, e-mail único, senha ≥ 6 (opcional na edição), WhatsApp válido se informado.
- CA2: admin principal não é rebaixado nem excluído; ninguém exclui a própria conta.
- CA3: contas de desenvolvedor só aparecem para desenvolvedor; a flag não é definida pelo formulário.
- CA4: editar a si mesmo atualiza a sessão.
- Código: [`UsersController`](../web/app/Http/Controllers/UsersController.php), `UserAccountabilityPermission::syncFromInput`.

**RF-36 — Gestão de usuários (app).** Admin lista e edita (sem criar/excluir), escolhendo perfil (inclusive Visualizador) e permissões por esfera.
- CA1: resposta traz `allowed_items_by_sphere` e `catalogs`; mantém `allowed_items`/`all_items` (Estadual) para apps antigos.
- CA2: aceita `allowed_items` como `{estadual: [...], federal: [...]}` ou lista simples (= Estadual).
- CA3: o app trava a troca de perfil do admin principal.

**RF-37 — Configurações gerais e capa do PDF (web, admin).** Nome do app, órgão, CNPJ (validado e formatado), logo, cores/textos/arte da capa.

**RF-38 — Configurações técnicas e logs (web, desenvolvedor).** SMTP (senha preservada ao salvar em branco), OpenWA (DDI validado, sessão, QR, teste, disparo de alertas), IA; visualizador de logs com filtro e download restrito aos arquivos de log.

**RF-39 — Distribuição do app Android.** `GET /download/android` serve o APK quando existe; a home só mostra o botão nesse caso.

**RF-40 — Consulta offline no app.** Lista e detalhe de prestações ficam disponíveis com a última cópia salva, por usuário e por esfera (`offline-cache/u{id}_{esfera}_…`). Avaliação, criação, cobrança e envio exigem conexão.

---

## 3. Requisitos não funcionais

Metas pensadas para ~30 usuários, um servidor gratuito e um único mantenedor. "Situação" indica o estado atual.

| ID | Categoria | Requisito | Critério de verificação | Situação |
|---|---|---|---|---|
| RNF-01 | Segurança — transporte | Todo acesso fora da rede local (web e app) usa HTTPS | App de produção aponta para URL `https://`; `usesCleartextTraffic=false` | **Não atendido** (SEC-03, MOB-01) |
| RNF-02 | Segurança — credenciais | Senhas com hash (bcrypt); nenhuma senha padrão em contas reais nem pré-preenchida no app de produção | Seletor "Login Rápido" e senha do seeder ausentes do APK release; nenhuma conta com a senha do seeder | Parcial (SEC-01) |
| RNF-03 | Segurança — autorização | Toda gravação é autorizada no servidor (não só escondendo botões); mudança de perfil vale em até 1 requisição | Testes de `readonly` e de perfil; rebaixar admin tira acesso web sem novo login | Parcial: visualizador OK; web lê perfil da sessão (SEC-09) |
| RNF-04 | Segurança — sessão/token | Logout e troca/redefinição de senha revogam tokens do app | Após trocar senha, token antigo recebe 401 | **Não atendido** (SEC-04, SEC-05) |
| RNF-05 | Segurança — segredos | Senha SMTP, API key do OpenWA e chaves de IA criptografadas em repouso | Colunas/arquivo não legíveis em texto puro | **Não atendido** (SEC-08) |
| RNF-06 | Segurança — tentativas | Limite de login e de recuperação de senha | 5/min por e-mail+IP, 20/min por IP | Atendido (sem teste) |
| RNF-07 | Segurança — exposição | Arquivos (anexos, avatares) só para usuários autenticados com permissão; nenhum token em URL persistida | `/api/mobile/avatar/{id}` exige token; preview sem `?token=` | Parcial (SEC-06, SEC-10) |
| RNF-08 | Segurança — erros | Respostas de erro sem detalhes internos | Nenhum `$e->getMessage()` em resposta 500 | Parcial (SEC-11) |
| RNF-09 | Offline | Anexo feito sem rede nunca é perdido nem duplicado; o usuário vê o que está pendente | RF-18 CA1–CA5 | Atendido; fila só anda com o app aberto (MOB-13) |
| RNF-10 | Disponibilidade | Horário comercial, melhor esforço (sem SLA). Indisponibilidade de SMTP/OpenWA não impede as ações principais (envio, avaliação, rejeição) | Testes de "falha no aviso não impede a rejeição" | Atendido |
| RNF-11 | Disponibilidade — tarefas | Cron `schedule:run` ativo para o alerta diário; `/up` responde para monitoração simples | Verificar crontab no servidor | A investigar (TECHNICAL_DEBT §6.2) |
| RNF-12 | Backup | Backup diário do banco e de `storage/app/uploads`, com cópia fora do servidor e teste de restauração ao menos semestral | Procedimento documentado e último teste registrado | **Não documentado** |
| RNF-13 | Retenção — prestações | Prestações e anexos são guardados pelo prazo legal de guarda de documentos de prestação de contas (a definir pelo órgão; referência usual: ≥ 10 anos após a aprovação das contas) | Política escrita (DEC-04) | Indefinido (BUS-07) |
| RNF-14 | Retenção — dados técnicos | Logs da aplicação 14 dias (`LOG_DAILY_DAYS`); códigos de senha expiram em 90 s; tokens do app 7 dias; sessões 120 min | Configuração conferida | Atendido |
| RNF-15 | Integridade | Status e permissões sem duplicidade; exclusão de usuário não deixa registros órfãos ilegíveis | Índice único em `(accountability_id, item_number)`; nomes resolvidos com fallback | Parcial (BUS-09, BUS-10) |
| RNF-16 | Auditoria | Ações de negócio ficam registradas com autor e data, sem possibilidade de edição pela interface; registro sobrevive à exclusão da prestação | RF-29/RF-30 | Atendido |
| RNF-17 | LGPD — base e transparência | Tratamento de dados pessoais com base em execução de políticas públicas/obrigação legal (art. 7º, II e III; art. 23); aviso de privacidade acessível no portal e no app indicando dados coletados, finalidade e compartilhamentos (OpenWA/WhatsApp, Google Maps, geocodificação do aparelho, SMTP Gmail) | Página/aviso publicado | **Não atendido** |
| RNF-18 | LGPD — minimização | Coletar só o necessário: WhatsApp opcional; localização só em fotos da câmera e só no momento da captura (nunca em segundo plano); nenhum dado de IA enviado a provedores externos enquanto a análise estiver desativada | Revisão de permissões do app (`ACCESS_*_LOCATION` só *when in use*; SEC-12) | Atendido para localização; permissões extras pendentes (SEC-12) |
| RNF-19 | LGPD — dados sensíveis em documentos | Documentos anexados podem conter CPF/CNPJ, endereços e fotos de pessoas; acesso limitado por item/perfil, sem indexação pública, e eliminação segundo a política de retenção | RF-16; `storage/` fora da pasta pública | Parcial (verificar TECHNICAL_DEBT §6.6) |
| RNF-20 | LGPD — localização | Coordenadas e endereço ficam **gravados na imagem** (irreversível) e no banco; o usuário é informado antes (texto de permissão do `app.json`) | Texto de permissão; política de retenção cobre as fotos | Parcial (DEC-08) |
| RNF-21 | LGPD — direitos do titular | Admin consegue atender pedido de acesso/correção (perfil) e eliminação de usuário sem perder a trilha de auditoria (anonimizar em vez de apagar) | Procedimento definido | Parcial: exclusão de usuário apaga a conta; na auditoria o autor passa a aparecer como "Usuário #id" (`AuditEntryDTO`), sem anonimização deliberada |
| RNF-22 | Usabilidade | Interface em português; mensagens de erro acionáveis; formatos brasileiros (data `DD/MM/AAAA`, telefone `(DD) NNNNN-NNNN`) | Revisão das telas | Atendido |
| RNF-23 | Compatibilidade | Android (APK) suportado; iOS fora do escopo; app antigo continua funcionando com o servidor novo (campos legados mantidos) | RF-36 CA1/CA2 | Atendido |
| RNF-24 | Manutenibilidade | Toda regra nova em services compartilhados web/API, com teste de Feature ou Unit; `php artisan test` verde antes de publicar | Suíte em `web/tests` | Parcial (ver §5) |
| RNF-25 | Desempenho | Telas principais respondem em < 2 s com o volume atual (~30 usuários, centenas de prestações); upload de 15 MB em rede 4G | Medição manual | Não medido; sem risco aparente |

---

## 4. Inconsistências e decisões em aberto

Cada item precisa de uma decisão do dono do produto. A recomendação considera o contexto de manutenção (mínimo de mudança, menos superfície de erro).

### DEC-01 — Status `concluida` com itens pendentes (BUS-04)

Hoje marcar `concluida` no formulário finaliza a prestação (sai da lista e vai ao Histórico Anual) mesmo com itens pendentes ou rejeitados; usuários deixam de vê-la.

| Opção | Efeito |
|---|---|
| A. Manter, com aviso | Formulário pede confirmação ("N itens ainda não confirmados; a prestação sairá da lista dos usuários") e a auditoria registra quem encerrou |
| B. Bloquear | `concluida` só é aceito se todos os itens habilitados estiverem confirmados |
| C. Remover a opção | Finalização só pela confirmação de todos os itens |

**Recomendação: A.** Encerramento manual é útil (prestação cancelada, convênio extinto, documento entregue fora do sistema), mas precisa ser explícito e auditável. Distinguir no Histórico Anual "encerrada manualmente" de "todos os itens confirmados".

### DEC-02 — Pré-condição de envio web × app (BUS-05)

Web aceita envio parcial (itens com anexo); app exige anexo em todos os itens do usuário.

| Opção | Efeito |
|---|---|
| A. Parcial nos dois | Usuário envia o que tem; o restante continua pendente e a prestação volta a aparecer quando houver anexo novo |
| B. Completo nos dois | Envio só quando todos os itens do usuário têm anexo |
| C. Manter divergente | Nada muda |

**Recomendação: A**, implementada uma única vez no `AccountabilitySubmissionService`. É o comportamento do web, já coberto por teste, e combina com a regra de visibilidade (RF-11 CA4) e com o envio por item. No app, manter um aviso "Faltam anexos nos itens X, Y" antes de confirmar.

### DEC-03 — Duplicar (BUS-06)

Web cria cópia pausada sem prazo; app cria ativa.

| Opção | Efeito |
|---|---|
| A. Padronizar como o web | Expor `POST /api/mobile/accountabilities/{id}/duplicate`; o app abre a cópia pausada para o admin ajustar e reativar |
| B. Padronizar como o app | Web passa a abrir o formulário preenchido |
| C. Remover do app | Duplicação só no web |

**Recomendação: A.** A cópia pausada evita que usuários vejam uma prestação com título "Cópia de …" e sem prazo. Como o app não tem "editar/reativar", A exige também reativar no app — se isso for custo demais, escolher **C**.

### DEC-04 — Retenção de arquivos e prestações excluídas (BUS-07)

Exclusão é lógica e os arquivos ficam no disco para sempre; não há rotina de limpeza nem política escrita. Fotos agora carregam localização.

| Opção | Efeito |
|---|---|
| A. Reter tudo indefinidamente | Simples; disco do Always Free cresce sem controle; conflita com minimização (LGPD) |
| B. Política com prazos | Prestações ativas/finalizadas: guarda pelo prazo legal definido pelo órgão. Excluídas: lixeira de N dias (ex.: 90) e depois comando `artisan` que apaga arquivos e anonimiza, mantendo a trilha de auditoria |
| C. Exclusão física imediata | Perde a possibilidade de desfazer e parte da auditoria |

**Recomendação: B**, com o prazo de guarda definido pelo controle interno do órgão e um comando manual (não agendado) de limpeza das excluídas, rodado pelo desenvolvedor. Incluir o monitoramento do espaço em disco no procedimento de backup (RNF-12).

### DEC-05 — Uso do status `em_analise`

`em_analise` é oferecido no formulário e aparece como selo na lista, mas não altera nenhuma regra (TECHNICAL_DEBT §6.7). O andamento real já é dado pelos status dos itens (`enviado` = em análise).

| Opção | Efeito |
|---|---|
| A. Remover do formulário | Registros existentes passam a ser exibidos como "Aberta" |
| B. Dar significado | Ex.: calculado automaticamente quando todos os itens estão enviados/confirmados |
| C. Manter como rótulo informativo | Nada muda; documentar que é só um selo |

**Recomendação: A** (ou C se o admin usa o selo hoje — confirmar com ele). Para status da prestação, ficaria só "Aberta" e "Encerrada" (DEC-01).

### DEC-06 — Funcionalidades parcialmente implementadas (TECHNICAL_DEBT §5)

| Funcionalidade | Opções | Recomendação |
|---|---|---|
| Análise de documentos por IA (endpoints 503, relatório lê extrações antigas) | Manter desligada / terminar / remover | **Remover** endpoints, código morto e configuração de IA (WEB-02/03/04); manter a leitura das extrações antigas no relatório enquanto existirem. Também reduz envio de CPF/CNPJ a terceiros (LGPD) |
| Planilha de lançamentos (sem fluxo de criação) | Terminar / remover | **Remover** a exibição de totais vazios e o endpoint `spreadsheet`; manter a tabela até decidir sobre a retenção |
| `settings-summary` no app (sem tela) | Criar tela / remover | **Remover** o endpoint e a chamada (MOB-04); configurações ficam no web |
| Cobrança pelo WhatsApp do próprio celular (código pronto, sem botão) | Exibir / remover | **Exibir** o botão: é o caminho que funciona sem OpenWA e resolve o BUS-03 com pouco código |
| Gestão de usuários no app (sem criar/excluir) | Completar / manter | **Manter** como está; cadastro é raro e feito no web |
| Offline só para lista/detalhe/upload | Ampliar / manter | **Manter** |
| Notificações só por *polling* | Push / manter | **Manter** (push exige serviço externo e build com credenciais) |
| iOS | Fazer / fora do escopo | **Fora do escopo** |

### DEC-07 — Visualizador e notificações

Visualizador tem acesso às rotas do sininho, mas nunca recebe notificações.

| Opção | Recomendação |
|---|---|
| A. Esconder o sininho para o visualizador | **Recomendada**: o visualizador consulta; não precisa ser avisado de envios |
| B. Incluir visualizadores em `notifyAdmins` | Só se ele acompanhar a avaliação de perto |

### DEC-08 — Geolocalização das fotos

Só fotos da câmera do app são geolocalizadas e carimbadas; o carimbo é irreversível (o original é sobrescrito).

| Pergunta | Opções | Recomendação |
|---|---|---|
| Exigir localização para todos os itens ou só para fotos de obra (ex.: item "Acervo fotográfico", "Placa")? | Todos / por item | **Por item**, com uma marca "exige foto geolocalizada" no catálogo (RF-06); hoje vale para toda foto da câmera, inclusive fotos de documentos, o que coleta localização sem necessidade (minimização) |
| Aceitar fotos da galeria/web em itens que exigem localização? | Sim / Não | **Sim, sinalizando "sem localização"** no detalhe, para não travar quem fotografou sem sinal |
| Guardar o original sem carimbo? | Sim / Não | **Não** (dobra o espaço); o carimbo é o objetivo da funcionalidade |

### DEC-09 — Edição retroativa de itens do catálogo

Renomear um item do catálogo muda o nome exibido em **todas** as prestações da esfera, inclusive finalizadas e já impressas/enviadas por e-mail.

| Opção | Recomendação |
|---|---|
| A. Aceitar (documentar ao admin) | **Recomendada** no contexto atual; o formulário pode avisar "O novo nome aparecerá também nas prestações já existentes" |
| B. Guardar o nome do item na prestação no momento da criação | Mais correto historicamente, porém mexe em várias telas |

### DEC-10 — Lacunas pequenas que só pedem "sim"

Correções sem alternativa real, listadas para priorização: BUS-01 (`submitItem` sem validações), BUS-02 (upload em prestação pausada/finalizada), BUS-03 (cobrança em loop com OpenWA inativo), SEC-01/02/03 (build de produção), SEC-04/05 (revogar tokens).

---

## 5. Matriz de rastreabilidade

Testes em `web/tests` (Feature = `F/`, Unit = `U/`). O app mobile não tem testes automatizados (MOB-11): requisitos só de interface do app ficam marcados **SEM TESTE** mesmo quando o endpoint é testado.

| RF | Telas / endpoints | Testes existentes | Cobertura |
|---|---|---|---|
| RF-01 Login web | `/login`, `/logout` | `F/AuthFlowTest` (login, senha errada, campos, logout, visitante, rotas de admin); `F/DeveloperAccessTest::test_tentativas_de_login_ficam_no_log` | Parcial — **limite de tentativas (CA4) SEM TESTE** |
| RF-02 Login app | `POST /api/mobile/login`, `/logout`, `/me`; `LoginScreen`, `App.tsx` | `F/MobileApiTest` (login, token, logout revoga, rotas protegidas); `U/MobileTokenServiceTest`, `U/MobileTokenExtractTest` | Servidor OK; app (roteamento por perfil, logout) **SEM TESTE** |
| RF-03 Recuperação de senha | `/forgot-password`, `/reset-password*`; `/api/mobile/forgot-password`, `reset-password*` | `F/AuthFlowTest` (fluxo web completo); `U/PasswordResetServiceTest` | Web OK; **endpoints da API SEM TESTE** |
| RF-04 Perfil | `/profile*`; `POST /api/mobile/profile` | `F/SettingsProfileTest`; `U/ProfileServiceTest`; `F/MobileApiTest::test_atualiza_perfil_e_valida_whatsapp` | OK |
| RF-05 Esfera ativa | `POST /sphere`; cabeçalho `X-Sphere`; `AppHeader` | `F/MobileApiTest::test_esfera_escolhida_no_app_separa_as_prestacoes`; `F/ViewerRoleTest::test_pode_trocar_esfera_e_editar_o_proprio_perfil` | Parcial — **filtragem por esfera nas telas web (lista, fila, pendências, históricos) e redirecionamento do seletor SEM TESTE** |
| RF-06 Catálogo de checklist | `/checklist-items*`; `GET /api/mobile/checklist-items` | `F/MobileApiTest` (leitura via API); `F/ViewerRoleTest` (acesso negado) | **CRUD, bloqueio de remoção em uso e limpeza de permissões SEM TESTE** |
| RF-07 Carga inicial | migrações `2026_12_02_000001/2/4` | `U/Models/AccountabilityItemsTest::test_existem_24_itens…` (só Estadual); `F/MobileApiTest` (24 itens federais) | Parcial — **regra "não sobrescreve se já houver prestação federal" SEM TESTE** |
| RF-08 Criar prestação | `/accountability/create`, `POST /accountability`; `POST /api/mobile/accountabilities`; `NewAccountabilityModal` | `F/AccountabilityWebTest::test_admin_cria_prestacao`, `…exige_ao_menos_um_item…`; `F/MobileApiTest::test_admin_cria_prestacao_pelo_app`, `…esfera_escolhida…` | Parcial — **bloqueio com catálogo vazio SEM TESTE** |
| RF-09 Editar/pausar/excluir | `/accountability/{id}/edit`, `update`, `toggle-pause`, `delete` | `F/AccountabilityWebTest::test_admin_edita_pausa_e_exclui`, `…usuario_comum_nao_cria_edita…` | OK |
| RF-10 Duplicar | `POST /accountability/{id}/duplicate`; `AccountabilityDetailScreen` | `F/AdminReviewTest::test_duplica_prestacao_pausada_com_os_mesmos_itens` | Web OK; **app SEM TESTE** |
| RF-11 Lista em aberto | `/accountability`; `GET /api/mobile/accountabilities` | `U/AccountabilityListingServiceTest` (8 testes); `F/AccountabilityWebTest::test_usuario_so_ve_prestacao_com_itens_liberados`; `F/MobileApiTest::test_usuario_lista_e_abre_suas_prestacoes` | OK |
| RF-12 Status do item | services | `U/AttachmentServiceTest` (volta a pendente); `U/AccountabilityItemsTest` | Parcial — **`prazo_vencido` calculado pelo prazo SEM TESTE** |
| RF-13 Detalhe | `/accountability/{id}`; `GET /api/mobile/accountabilities/{id}`; `show.blade.php`, `AccountabilityDetailScreen`, `AccountabilityItemScreen` | `F/AccountabilityWebTest` (detalhe, pausada, inexistente); `F/MobileApiTest::test_usuario_lista_e_abre…`; `F/ViewerRoleTest::test_ve_prestacoes…`, `test_api_mostra_tudo_como_admin` | Parcial — **403 do app para prestação já enviada/finalizada e exibição do link de localização SEM TESTE** |
| RF-14 Finalização / Histórico anual | `/historico-anual*`; `GET /api/mobile/annual-history` | `U/AccountabilityItemsTest` (finalização); `F/SettingsProfileTest::test_historicos_abrem_para_admin` (abre a tela) | Parcial — **agrupamento por ano e conteúdo do histórico SEM TESTE** |
| RF-15 Enviar anexo | `POST /accountability/{id}/upload/{n}`; `POST /api/mobile/accountabilities/{id}/upload/{n}` | `U/AttachmentServiceTest`; `U/UploadedFilesTest`; `F/AccountabilityWebTest::test_usuario_anexa…`, `test_upload_recusa…`; `F/MobileApiTest::test_upload_mobile_sem_arquivo_ou_sem_permissao`; `F/ViewerRoleTest::test_*_bloqueia_*` | OK |
| RF-16 Visualizar/baixar | `/accountability/attachment/{id}/preview`, `download`; `GET /api/mobile/attachments/{id}/preview` | `U/AttachmentServiceTest::test_find_viewable…`; `F/AccountabilityWebTest::test_usuario_nao_ve_anexo…`; `U/UploadedFilesTest::test_inline_response…` | OK |
| RF-17 Excluir anexo | `POST /accountability/attachment/{id}/delete`; `DELETE /api/mobile/attachments/{id}` | `U/AttachmentServiceTest` (4 testes); `F/MobileApiTest::test_usuario_nao_apaga_anexo_de_outro` | OK |
| RF-18 Upload offline | `uploadQueue.ts`, `useUploadQueue.ts`; `client_upload_id` | `F/MobileApiTest::test_reenvio_da_fila_offline_nao_duplica_anexo`, `…aceito_mesmo_se_item_foi_confirmado_depois`, `…identificador_de_outro_usuario…`, `…identificador_invalido…` | Servidor OK; **fila no app SEM TESTE** |
| RF-19 Foto geolocalizada | `pickImage.ts`; upload com `latitude/longitude/…`; `PhotoStamp` | `F/MobileApiTest::test_foto_com_localizacao_recebe_carimbo_na_imagem`, `…sem_localizacao_nao_e_carimbada`, `…hora_da_captura_no_futuro…` | Parcial — **coordenada inválida (422), endereço e exigência de GPS no app SEM TESTE** |
| RF-20 Enviar prestação (web) | `POST /accountability/{id}/submit` | `F/AccountabilityWebTest::test_usuario_envia_prestacao_completa`, `…sem_anexos_e_recusado`; `U/AccountabilitySubmissionServiceTest` | OK |
| RF-21 Enviar prestação (app) | `POST /api/mobile/accountabilities/{id}/submit` | `F/MobileApiTest::test_fluxo_mobile_anexar_visualizar_e_enviar` | Parcial — **recusa com item sem anexo e WhatsApp aos admins SEM TESTE** |
| RF-22 Enviar item (web) | `POST /accountability/{id}/item/{n}/submit` | `F/AccountabilityWebTest::test_enviar_item_sem_anexo…`, `…envia_item_e_admins_sao_notificados`, `…nao_envia_item_sem_permissao` | Parcial — lacuna BUS-01 sem teste (esperado, é defeito) |
| RF-23 Para avaliar | `/review`; `GET /api/mobile/review-queue` | `F/AdminReviewTest::test_fila_para_avaliar…`, `test_app_confirma_em_lote_e_lista_fila_e_pendencias` | OK |
| RF-24 Confirmar/rejeitar | `POST /accountability/{id}/item/{n}/status`; `POST /api/mobile/accountabilities/{id}/items/{n}/status` | `F/AdminReviewTest` (rejeição avisa, falha no aviso, confirmar sem aviso, item não habilitado, motivos, app); `F/AccountabilityWebTest::test_admin_confirma_e_rejeita…`, `…nao_confirma_item_sem_anexo`, `…usuario_comum_nao_altera_status` | OK |
| RF-25 Confirmar em lote | `POST /accountability/{id}/confirm-sent`; API idem | `F/AdminReviewTest::test_confirma_todos…`, `…sem_enviados_avisa`, `test_app_confirma_em_lote…` | OK |
| RF-26 Pendências e cobrança | `/pendencias`; `GET /api/mobile/pending-by-user`; `POST …/remind-whatsapp` | `F/AdminReviewTest::test_pendencias_por_pessoa`, `test_cobranca_*`; `F/MobileApiTest::test_cobranca_whatsapp_gera_link_quando_api_inativa`; `F/ViewerRoleTest::test_visualizador_nao_aparece…` | Parcial — **envio via OpenWA ativo e registro de auditoria da cobrança SEM TESTE** |
| RF-27 Alerta de atraso | `whatsapp:notify-overdue`; `POST /settings/whatsapp/notify-overdue` | `F/OverdueWhatsappAuditTest` (4 testes); `U/OpenWaChatIdTest` | Parcial — **seleção de destinatários e deduplicação diária SEM TESTE** |
| RF-28 Notificações | `/notifications*`; `/api/mobile/notifications*` | `F/SettingsProfileTest::test_admin_le_e_marca_notificacoes`; `F/MobileApiTest::test_admin_notificacoes_e_resumos`; `U/AccountabilitySubmissionServiceTest::test_notifica_somente_admins…` | OK |
| RF-29 Trilha de auditoria | `AccountabilityHistory::log` | `U/Models/AccountabilityHistoryTest` (4 testes) | OK |
| RF-30 Consulta da auditoria | `/history`, `/history/{id}`; `GET /api/mobile/audit-history` | `F/AuditHistoryTest` (6 testes); `F/MobileApiTest` (filtro por esfera) | OK |
| RF-31 Impressão da auditoria | `GET /history/{id}/print`; `audit_history/print.blade.php` | `F/AuditHistoryTest::test_impressao_mostra_titulo_e_registros_em_ordem_cronologica`, `…inexistente_retorna_404`, `test_usuario_comum_nao_acessa_historico` | OK — acesso do **visualizador à impressão SEM TESTE** |
| RF-32 PDF consolidado | `/accountability/{id}/print-pdf` | `F/AccountabilityWebTest::test_relatorio_e_pdf_abrem_para_admin` (só abre) | Parcial — montagem é JavaScript no navegador, **SEM TESTE** |
| RF-33 Envio por e-mail | `POST /accountability/{id}/send-email` | `F/AccountabilityWebTest::test_envio_por_email_valida_permissao_e_destinatario` | Parcial — **limite de 20 MB SEM TESTE** |
| RF-34 Relatório e assistente | `/report`, `/assistant`, `/analyze*` | `F/AccountabilityWebTest::test_relatorio_e_pdf…`, `test_assistente_local_responde_json`, `test_analise_por_ia_esta_desativada` | OK |
| RF-35 Usuários (web) | `/users*` | `F/UsersAdminTest` (12 testes); `F/DeveloperAccessTest` | Parcial — **permissões por esfera (Federal) e cadastro de visualizador pelo formulário web SEM TESTE** |
| RF-36 Usuários (app) | `GET/POST /api/mobile/users/{id}`; `UserEditScreen` | `F/MobileApiTest::test_admin_gerencia_usuarios_pelo_app`; `F/UsersAdminTest::test_app_nao_troca_perfil_do_administrador_principal` | Servidor OK; **tela do app SEM TESTE** |
| RF-37 Configurações gerais | `/settings`, `/settings/general`, `/settings/pdf-cover*` | `F/SettingsProfileTest` (abas, CNPJ, logo inválida) | Parcial — **capa do PDF SEM TESTE** |
| RF-38 Config. técnicas e logs | `/settings/smtp*`, `/settings/whatsapp*`, `/settings/ollama`, `/logs*` | `F/DeveloperAccessTest`; `F/SettingsProfileTest`; `U/LogViewerServiceTest` | OK |
| RF-39 Download do APK | `/download/android` | `F/AndroidDownloadTest` | OK |
| RF-40 Consulta offline | `screenCache.ts`, `useScreenData.ts` | — | **SEM TESTE** |

Requisitos transversais do perfil Visualizador (RF-13 CA3, RF-15 CA4 e as linhas "Visualizador" da §1.2) são cobertos por `F/ViewerRoleTest` (7 testes), que verifica leitura liberada e todas as gravações bloqueadas na web e na API.

### 5.1 RF sem nenhum teste ou com lacunas relevantes

- **Sem teste:** RF-06 (CRUD do catálogo e bloqueio de remoção), RF-40 (cache offline), parte do app em RF-02, RF-10, RF-18, RF-36 (não há testes no mobile).
- **Lacunas relevantes:** limite de tentativas de login (RF-01), recuperação de senha pela API (RF-03), filtragem por esfera nas telas web (RF-05), "não sobrescrever catálogo federal" (RF-07), catálogo vazio bloqueia criação (RF-08), `prazo_vencido` calculado (RF-12), 403 do app no detalhe (RF-13), histórico anual (RF-14), coordenada inválida (RF-19), recusa do envio incompleto no app (RF-21), deduplicação do alerta diário (RF-27), permissões federais no web (RF-35).
