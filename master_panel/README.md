# Master Panel — Central de Licenças & Portais Municipais

Projeto **100% isolado** para os criadores do sistema gerenciarem licenças, domínios/subdomínios e provisionamento de portais municipais (tanto em **SaaS** quanto em **servidores próprios dos clientes / On-Premise**).

## Como rodar localmente
```powershell
cd master_panel
php -S 127.0.0.1:8100 -t public
```
Acesse: **http://127.0.0.1:8100/login**
- **E-mail inicial:** `master@sistema.local`
- **Senha inicial:** `Master@2026`

## Variáveis de ambiente (`master_panel/.env`)
Copie `.env.example` para `.env` e ajuste:
- `DB_HOST`, `DB_PORT`, `DB_DATABASE=master_licenses`, `DB_USERNAME`, `DB_PASSWORD`
- `LICENSE_API_SECRET`: chave secreta compartilhada com os portais municipais
- `PORTAL_WEB_PATH`: caminho local do projeto `web/` (opcional, usado apenas para provisionamento automático de migrations em modo SaaS no mesmo servidor)
- `PHP_BINARY`: caminho do executável PHP (padrão `php` ou `C:\xampp\php\php.exe`)

## Endpoints da API (autenticados via header `X-License-Secret`)
- `GET /api/health` — status do servidor de licenças
- `GET /api/tenants/resolve?host=<dominio_ou_subdominio>` — resolve tenant SaaS pelo `Host` e valida licença
- `POST /api/licenses/validate` — valida licença de servidor remoto/on-premise (`license_key`, `host`)
