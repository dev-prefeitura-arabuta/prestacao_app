# Perfis e Permissões

## 1. Perfis

| Perfil | Como é definido | Propósito |
|---|---|---|
| **Usuário** | `users.role = 'user'` | Servidor/setor responsável por anexar documentos de certos itens |
| **Administrador** | `role = 'admin'`, `is_developer = false` | Gestor das prestações: cria, avalia, cobra, gerencia usuários |
| **Administrador principal** | Admin com `is_primary_admin = true` (o mais antigo não desenvolvedor) | Igual ao admin, mas não pode ser rebaixado nem excluído |
| **Desenvolvedor** | `role = 'admin'` + `is_developer = true` (só via `php artisan app:developer`) | Configurações técnicas (SMTP, WhatsApp, IA) e logs; **não** participa do negócio |

Permissões de usuário comum são **por número de item** (tabela `user_accountability_permissions`), valendo para todas as prestações. Admins têm todos os 24 itens implicitamente ([`Actor::allowedItems`](../web/app/Support/Actor.php)).

## 2. Como a permissão é verificada

| Canal | Identidade | Onde o perfil é lido |
|---|---|---|
| Web | Sessão (`user_id`, `user_role`, `is_developer`, gravados no login) | `EnsureAdmin`, `EnsureDeveloper`, `EnsureNotDeveloper`, checagens `session('user_role')` dentro dos controllers, `Actor::fromSession()` |
| API mobile | Token → `User` carregado do banco a **cada requisição** | `MobileTokenAuth` (`:admin`), `MobileBusinessAccess`, `Actor::fromUser()` |

Consequência: na web, mudança de perfil (promover/rebaixar, virar desenvolvedor) só vale depois de novo login, exceto quando o próprio usuário se edita em `/users/{id}/update` (a sessão é atualizada). Na API vale na hora.

## 3. Matriz de permissões — Web

| Funcionalidade | Usuário | Admin | Desenvolvedor |
|---|---|---|---|
| Listar prestações ativas | Só as suas (ver regras) | Todas, inclusive pausadas | ✗ (vai para Logs) |
| Ver detalhe / relatório / PDF consolidado | Itens permitidos | Todos | ✗ |
| Criar, editar, pausar, excluir, duplicar prestação | ✗ | ✓ | ✗ |
| Anexar | Itens permitidos e não confirmados | ✓ | ✗ |
| Excluir anexo | Próprios, item não confirmado | ✓ | ✗ |
| Baixar/visualizar anexo | Itens permitidos | ✓ | ✗ |
| Enviar prestação / enviar item | ✓ | ✗ (prestação) / ✓ (item, sem efeito prático) | ✗ |
| Confirmar/rejeitar item, confirmar em lote | ✗ | ✓ | ✗ |
| Enviar prestação por e-mail | ✗ | ✓ | ✗ |
| Assistente documental | Itens permitidos | ✓ | ✗ |
| Notificações (sininho) | ✗ | ✓ | ✗ |
| Para avaliar, Pendências, Histórico anual, Auditoria | ✗ | ✓ | ✗ |
| Usuários e permissões | ✗ | ✓ (não vê desenvolvedores) | ✓ (vê todos) |
| Configurações gerais e capa do PDF | ✗ | ✓ | ✓ |
| SMTP, WhatsApp, IA | ✗ | ✗ | ✓ |
| Logs do sistema | ✗ | ✗ | ✓ |
| Meu perfil | ✓ | ✓ | ✓ |

## 4. Matriz de permissões — App mobile

| Funcionalidade | Usuário | Admin | Desenvolvedor |
|---|---|---|---|
| Meu perfil (dados, foto, senha) | ✓ | ✓ | ✓ |
| Prestações, detalhe, anexar, excluir anexo, visualizar | ✓ (mesmas regras do web, com detalhe mais restrito) | ✓ | ✗ (403 `mobile.business`) |
| Confirmar envio | ✓ | ✗ | ✗ |
| Criar prestação / duplicar | ✗ | ✓ | ✗ |
| Avaliar itens, confirmar enviados | ✗ | ✓ | ✗ |
| Cobrar via WhatsApp | ✗ | ✓ | ✗ |
| Para avaliar, Pendências, Histórico anual, Auditoria | ✗ | ✓ | ✗ |
| Listar e editar usuários e permissões | ✗ | ✓ (sem criar/excluir) | ✗ |
| Notificações | ✗ | ✓ | ✗ |
| Configurações técnicas e logs | ✗ | ✗ | Só pelo painel web (atalho no app) |

## 5. Diferenças de permissão entre plataformas

| Tema | Web | Mobile |
|---|---|---|
| Criar e excluir usuário | ✓ | ✗ |
| Editar, pausar, excluir prestação | ✓ | ✗ |
| Relatório, PDF, envio por e-mail, assistente | ✓ | ✗ |
| Configurações gerais | ✓ | ✗ (`settings-summary` existe, sem tela) |
| Atualização de perfil após mudança de role | Só no próximo login | Imediata |
| Foto de perfil de outro usuário | Exige login (`/profile/avatar/{id}`) | Pública (`/api/mobile/avatar/{id}`) |
| Detalhe de prestação já enviada (usuário) | Abre, com itens enviados ocultos | 403 |

## 6. Pontos de atenção

- Várias rotas web de admin dependem de checagem **dentro do método** (`create`, `store`, `edit`, `update`, `togglePause`, `delete`, `sendEmail`, `duplicate`) em vez de middleware; hoje estão todas cobertas, mas é fácil esquecer em rotas novas.
- `NotificationController@markRead` e `@markAllRead` não verificam o perfil (só afetam notificações do próprio `user_id`, então o impacto é nulo).
- O controle "usuário só exclui o próprio anexo" existe no service e vale para web e mobile.
- Ver lista completa de riscos em [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).
