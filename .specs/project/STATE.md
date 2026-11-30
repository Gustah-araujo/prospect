# State

## Decisions

- **D1 — Modelo de usuário (2026-11-30):** SaaS multi-conta; cada usuário vê apenas seus dados. Isolamento via user_id nas tabelas + Policies. Sem times na Fase 1.
- **D2 — Escopo da Fase 1 (2026-11-30):** Auth + Contatos (CRUD) + Funil Kanban com estágios fixos e drag-and-drop. Sem notas/dashboard/estágios custom.
- **D3 — Estágios do funil (2026-11-30):** Fixos no código (Novo, Contatado, Proposta, Ganho, Perdido); Ganho/Perdido são terminais. Customização fica para fase futura.
- **D4 — Registro (2026-11-30):** Registro aberto com verificação de e-mail (comandos Cypress de register + Mailpit já existem aguardando).

## Blockers

(nenhum)

## Lessons

- Mapeamento brownfield (2026-11-30): código é boilerplate limpo — só existe `GET /` (Home vazia), User padrão e infra de qualidade. Comandos Cypress `register`/Mailpit prontos aguardando rotas de auth.
- **Execução da Fase 1 (2026-11-30)**: PHP/Composer/npm no container `wdocker-php85-1`; **Cypress só no host** (container não tem browser) com `CYPRESS_BASE_URL=http://prospect.localhost` (app servido via nginx wdocker, não artisan serve). **`npm run build` é obrigatório antes de rodar E2E** após mudar frontend (nginx serve o bundle, não o dev server). Queue worker `php artisan queue:work` precisa estar rodando para os e-mails (Mailpit localhost:8025).
- TD5 resolvido em T4: notifications nativas de auth NÃO são queueable — `App\Notifications\VerifyEmail`/`ResetPassword` estendem as nativas + `ShouldQueue`; overrides nos métodos de envio do model User.
- Código morto: `Components/DynamicIcon.tsx` importa `@/lib/icon-catalog` inexistente (nada o importa hoje; resolver em T17 se for usado).

## Todos

- [x] Aprovar spec da Fase 1 (`.specs/features/fase-1/spec.md`)
- [x] Design da Fase 1 (`.specs/features/fase-1/design.md`) — aprovado (dragula confirmado pelo usuário)
- [x] Tasks da Fase 1 (`.specs/features/fase-1/tasks.md`) — 18 tasks, aguardando aprovação
- [ ] Executar Phase 1 (T1–T3)

## Deferred Ideas

- Estágios customizáveis, campos custom, integração WhatsApp — ver ROADMAP Future Considerations.

## Preferences

- (nenhuma registrada)
