# Prospect

Projeto base Laravel 13 + React 19 (InertiaJS) + TypeScript + Tailwind v4 + shadcn/ui.

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan serve      # http://localhost:8000
npm run dev            # Vite hot reload
```

## Testes e Qualidade

```bash
php artisan test       # PHPUnit (PostgreSQL `prospect_test` na stack Jarvis)
composer quality       # Pint + PHPMD + PHPStan
npm run quality        # ESLint + Prettier
npm run build          # Build de produção (Vite)
```

## Produção

O deploy em produção usa `docker-compose.prod.yml` (Caddy + PHP-FPM + PostgreSQL + Mailpit).

Desenvolvimento: `composer dev` (artisan serve + queue + pail + vite via concurrently).

## Scraper de leads (Google Maps)

A prospecção do Prospect usa um container externo do
[`gosom/google-maps-scraper`](https://github.com/gosom/google-maps-scraper) e fala com ele
**apenas pela API REST** configurada em `SCRAPER_BASE_URL` — não há scripts nem código do
scraper dentro deste repositório.

### Subindo o container na wdocker

O scraper roda como serviço da stack wdocker (`gmaps-scraper`, rede `w2o`) e é
exposto pelo nginx em `http://gmaps.localhost`. Ele já está declarado em
`/home/gustavo/wdocker/docker-compose.yml`:

```yaml
gmaps-scraper:
  image: gosom/google-maps-scraper:v1.18.1
  container_name: gmaps-scraper
  command: ["-web", "-data-folder", "/gmapsdata"]
  environment:
    DISABLE_TELEMETRY: "1"
  volumes:
    - gmaps_data:/gmapsdata
    - gmaps_cache:/opt
  networks:
    - w2o
  restart: unless-stopped
```

Para subir/recriar:

```bash
cd /home/gustavo/wdocker
docker compose up -d --no-deps gmaps-scraper
docker exec wdocker-nginx-1 nginx -t && docker exec wdocker-nginx-1 nginx -s reload
```

- A porta interna é sempre `8080` (UI web + API REST + `/api/docs`). O nginx faz o proxy
  para o container e **nenhuma porta é publicada no host** — o container não tem
  autenticação, então o acesso é somente via `http://gmaps.localhost`.
- `gmaps_data` (`/gmapsdata`) guarda os jobs e os CSVs gerados (permanecem até o job ser
  apagado via `DELETE /api/v1/jobs/{id}`). `gmaps_cache` (`/opt`) guarda o cache do
  navegador (Playwright), para o primeiro job não baixar o browser de novo.
- A imagem usa Chromium headless: reserve CPU/RAM para o container; o primeiro job pode
  demorar mais por causa da inicialização do browser.

Verifique se está de pé:

```bash
# do host
curl -s http://gmaps.localhost/api/v1/jobs

# de dentro do container PHP
docker exec wdocker-php85-1 curl -s -H 'Host: gmaps.localhost' http://nginx/api/v1/jobs
```

### Conectando o Prospect ao scraper

Configure no `.env` do Prospect a URL pública do scraper:

```env
SCRAPER_BASE_URL=http://gmaps.localhost
SCRAPER_TIMEOUT=30
```

De dentro dos containers PHP da wdocker, `*.localhost` resolve para `127.0.0.1` (o próprio
container), então ative a opção **opt-in** de conexão. Ela faz o cliente HTTP conectar no
nginx interno mantendo o `Host` público, para o nginx casar o `server_name`:

```env
# Opt-in: URL de conexão usada quando SCRAPER_BASE_URL tem um host que não
# resolve para o nginx de dentro do container PHP (*.localhost -> 127.0.0.1).
SCRAPER_RESOLVE_URL=http://nginx
```

- Sem `SCRAPER_RESOLVE_URL`, o cliente usa apenas `SCRAPER_BASE_URL` (comportamento
  tradicional).
- Em produção (Caddy/TLS), use `SCRAPER_BASE_URL=https://scraper.seudominio.com` e deixe
  `SCRAPER_RESOLVE_URL` vazio — o host público resolve normalmente de onde o PHP roda.

### API REST usada pelo Prospect

| Método | Rota | Função |
|---|---|---|
| `POST` | `/api/v1/jobs` | Cria um job de busca assíncrono e retorna `201 {"id": "..."}` |
| `GET` | `/api/v1/jobs` | Lista os jobs |
| `GET` | `/api/v1/jobs/{id}` | Status do job: `Status` = `pending`, `working`, `ok` ou `failed` |
| `GET` | `/api/v1/jobs/{id}/download` | Baixa o CSV com os resultados |
| `DELETE` | `/api/v1/jobs/{id}` | Apaga o job e os resultados (libera disco) |

Payload do `POST /api/v1/jobs` (campos obrigatórios: `keywords`, `lang`, `depth`, `max_time`;
`lat`/`lon` são strings):

```json
{
  "name": "prospect:run-id",
  "keywords": ["oficinas mecânicas em Blumenau, SC"],
  "lat": "-26.9195567",
  "lon": "-49.0658025",
  "lang": "pt",
  "zoom": 15,
  "radius": 10000,
  "depth": 5,
  "email": true,
  "fast_mode": false,
  "extra_reviews": false,
  "max_time": 600,
  "proxies": []
}
```

- `email: true` visita os sites dos negócios para extrair e-mails (mais lento);
  `fast_mode: true` é mais rápido mas não abre o navegador e não traz e-mails/reviews.
- O CSV tem ~34 colunas (`title`, `phone`, `emails`, `website`, `category`, `address`,
  `review_rating`, `review_count`, `place_id`, `link`, entre outras).
- O container não geocodifica cidades: o Prospect usa o Nominatim (OpenStreetMap, com
  cache em `CACHE_STORE`) antes de criar o job.
- Para grandes volumes/repetições, envie `proxies` no payload para evitar rate limit do
  Google.

### Uso pelo Prospect

```bash
php artisan leads:prospect "oficinas mecânicas" \
  --city="Blumenau, SC" \
  --user=seu@email.com \
  --depth=5 \
  --max-time=600
```

O comando cria um `ProspectRun` e invoca o `ProspectAgent` na fila. O agente:
geocodifica a cidade (`GeocodeCity`) → cria o job (`StartScraperJob`) → consulta o status
(`CheckScraperJob`); se ainda estiver rodando, agenda uma nova verificação para 5 minutos
depois (`ScheduleScraperCheck`); quando `Status = ok`, baixa o CSV, cadastra contatos +
leads "Não enriquecido" sem duplicar (dedupe por `place_id`/e-mail/telefone) e apaga o job
(`ImportScraperLeads`). Requer **queue worker** rodando (`php artisan queue:work`) para os
turnos e as verificações adiadas. A tool `UpdateLead` permite atualizar leads já
cadastrados pelo agente.

## WhatsApp (Evolution API)

A orquestração de conversas do Prospect usa um container externo da
[Evolution API](https://github.com/evolution-api/evolution-api) (Baileys) e fala com ela
**apenas pela API REST** configurada em `EVOLUTION_API_URL` — não há código da
Evolution dentro deste repositório. Diferentemente da Cloud API da Meta, a Evolution
usa uma conta comum (Baileys): não há template pré-aprovado nem janela de 24h, e o
envio em massa pode aumentar o risco de bloqueio (mitigado com o delay humanizado de
envio).

### Subindo o container na stack Jarvis

A Evolution roda como serviço da stack Jarvis (`~/jarvis/docker-compose.yml`), na rede
`backend`, e é exposta pelo nginx em `http://evolution.localhost`. Ela depende do
PostgreSQL e do Redis da própria stack. Já está declarada em
`/home/gustavo/jarvis/docker-compose.yml`:

```yaml
postgres:
  image: postgres:16-alpine
  container_name: postgres
  environment:
    POSTGRES_DB: ${POSTGRES_DATABASE}
    POSTGRES_USER: ${POSTGRES_USERNAME}
    POSTGRES_PASSWORD: ${POSTGRES_PASSWORD}
  volumes:
    - postgres_data:/var/lib/postgresql/data
  networks:
    - backend
  restart: unless-stopped

redis:
  image: redis:7-alpine
  container_name: redis
  command: redis-server --appendonly yes
  volumes:
    - redis_data:/data
  networks:
    - backend
  restart: unless-stopped

evolution-api:
  image: evoapicloud/evolution-api:v2.3.8
  container_name: evolution-api
  env_file:
    - ./evolution/.env
  volumes:
    - evolution_instances:/evolution/instances
  expose:
    - "8080"
  depends_on:
    postgres:
      condition: service_healthy
    redis:
      condition: service_healthy
  networks:
    - backend
  restart: unless-stopped
```

Para subir/recriar:

```bash
cd /home/gustavo/jarvis
docker compose up -d postgres redis evolution-api
docker exec nginx nginx -t && docker exec nginx nginx -s reload
```

- A Evolution sobe na porta `8080` (sem publish no host; o nginx faz o proxy em
  `http://evolution.localhost`, `/home/gustavo/jarvis/docker/nginx/services/evolution.conf`).
  A API key global fica em `/home/gustavo/jarvis/evolution/.env`
  (`AUTHENTICATION_API_KEY`) e precisa ser a mesma configurada em `EVOLUTION_API_KEY`
  no `.env` do Prospect.
- `evolution_instances` (`/evolution/instances`) guarda as instâncias/QR codes criados;
  `postgres_data` guarda mensagens, contatos e chats (a Evolution persiste por
  padrão — veja as chaves `DATABASE_SAVE_*` no `.env` dela).
- O `SERVER_URL` do `.env` da Evolution é `http://evolution.localhost`, ou seja, os
  webhooks gerados por ela apontam para o nginx.

Verifique se está de pé:

```bash
# do host
curl -s http://evolution.localhost/

# de dentro do container PHP
docker exec php-fpm-8.4 curl -s -H 'Host: evolution.localhost' http://nginx/
```

### Conectando o Prospect à Evolution

Configure no `.env` do Prospect a URL pública da Evolution:

```env
EVOLUTION_API_URL=http://evolution.localhost
EVOLUTION_API_KEY=sua-api-key
EVOLUTION_TIMEOUT=30
```

De dentro dos containers PHP da stack Jarvis, `*.localhost` resolve para `127.0.0.1` (o
próprio container), então ative a opção **opt-in** de conexão. Ela faz o cliente HTTP
conectar no nginx interno mantendo o `Host` público, para o nginx casar o
`server_name`:

```env
# Opt-in: URL de conexão usada quando EVOLUTION_API_URL tem um host que não
# resolve para o nginx de dentro do container PHP (*.localhost -> 127.0.0.1).
EVOLUTION_RESOLVE_URL=http://nginx
```

- Sem `EVOLUTION_RESOLVE_URL`, o cliente usa apenas `EVOLUTION_API_URL` (comportamento
  tradicional).
- Em produção, use `EVOLUTION_API_URL=https://evolution.seudominio.com` e deixe
  `EVOLUTION_RESOLVE_URL` vazio — o host público resolve normalmente de onde o PHP roda.

### Webhook de entrada

A Evolution chama `POST /webhooks/evolution` nas mensagens recebidas (evento
`MESSAGES_UPSERT`). O token compartilhado vai no header `X-Webhook-Token` e a rota é
fail-closed: sem token válido, responde 404. Configure no `.env`:

```env
WHATSAPP_WEBHOOK_URL=http://nginx/webhooks/evolution
WHATSAPP_WEBHOOK_TOKEN=algum-token
```

- Na stack Jarvis, o `WHATSAPP_WEBHOOK_URL` usa `http://nginx/webhooks/evolution` (alias
  DNS do serviço nginx) porque `*.localhost` não resolve de dentro do container da
  Evolution (RFC 6761). O `server_name` do `prospect.conf` inclui `nginx`; em
  produção, usa-se o domínio real.
- O webhook é configurado automaticamente ao conectar um número e pode ser
  reconfigurado em lote com `php artisan whatsapp:configure-webhook`.

### API REST usada pelo Prospect

| Método | Rota | Função |
|---|---|---|
| `POST` | `/instance/create` | Cria a instância do usuário (Baileys) e devolve o QR code |
| `GET` | `/instance/connect/{instance}` | Gera/devolve o QR code de conexão |
| `GET` | `/instance/connectionState/{instance}` | Estado: `open`, `connecting`, `close` |
| `GET` | `/instance/fetchInstances` | Lista instâncias (número conectado) |
| `DELETE` | `/instance/logout/{instance}` | Desconecta a instância |
| `DELETE` | `/instance/delete/{instance}` | Remove a instância |
| `POST` | `/message/sendText/{instance}` | Envia texto para um número |
| `POST` | `/webhook/set/{instance}` | Configura URL/eventos/headers do webhook |
| `GET` | `/webhook/find/{instance}` | Mostra o webhook configurado |

Todas as chamadas enviam o header `apikey` (a `AUTHENTICATION_API_KEY` da Evolution).

### Uso pelo Prospect

O número do usuário é conectado na tela de Configurações (cria a instância, exibe o QR
code e acompanha o estado de conexão). O agente de conversa envia a abordagem inicial e
as respostas via `EvolutionClient::sendText`; as respostas do lead chegam pelo webhook
e disparam novos turnos em background. Requer **queue worker** rodando
(`php artisan queue:work`) para os turnos e as entregas.
