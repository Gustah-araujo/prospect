# Integrations

- **Mailpit** — captura de e-mails em dev e prod (registro/verificação/reset); porta 1025 SMTP / 8025 UI
- **Vite** — build/hot reload; `npm run build` para produção
- **Queue worker** — container dedicado em prod (job de e-mail de verificação deve ir para queue)
- **Scheduler** — container dedicado em prod (disponível para uso futuro)
- **GitHub Actions** — quality-gate.yml em PRs para master; opencode.yml (automação /oc)
- **Caddy** — reverse proxy 80/443 com TLS automático em prod
