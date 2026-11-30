# Stack

| Layer | Tech | Notas |
|---|---|---|
| Backend | Laravel 13, PHP 8.3+ | Sem routes/api.php ainda |
| Frontend | React 19 + InertiaJS 2.x + TS strict | Sem nenhuma página de negócio |
| UI | Tailwind v4 + shadcn/ui (~20 primitivas em components/ui/) | Não editar primitivas manualmente |
| DB | MariaDB (prod) / SQLite in-memory (testes) | |
| Testes | PHPUnit (feature), Cypress 15 (E2E), Mailpit | |
| Qualidade | composer quality (Pint+PHPMD+PHPStan), npm run quality (ESLint+Prettier) | Gate obrigatório |
| Prod | docker-compose.prod.yml: Caddy + PHP-FPM + queue + scheduler + MariaDB + Mailpit | |

Versão de PHP por projeto: ver nginx conf em /home/gustavo/wdocker/nginx/conf (host).
