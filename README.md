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
php artisan test       # PHPUnit (SQLite in-memory)
composer quality       # Pint + PHPMD + PHPStan
npm run quality        # ESLint + Prettier
npm run build          # Build de produção (Vite)
```

## Produção

O deploy em produção usa `docker-compose.prod.yml` (Caddy + PHP-FPM + MariaDB + Mailpit).

Desenvolvimento: `composer dev` (artisan serve + queue + pail + vite via concurrently).
