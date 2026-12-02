# State

## Decisions

- **D1 — Modelo de usuário (2026-11-30):** SaaS multi-conta; cada usuário vê apenas seus dados. Isolamento via user_id nas tabelas + Policies. Sem times na Fase 1.
- **D2 — Escopo da Fase 1 (2026-11-30):** Auth + Contatos (CRUD) + Funil Kanban com estágios fixos e drag-and-drop. Sem notas/dashboard/estágios custom.
- **D3 — Estágios do funil (2026-11-30):** Fixos no código (Novo, Contatado, Proposta, Ganho, Perdido); Ganho/Perdido são terminais. Customização fica para fase futura.
- **D4 — Registro (2026-11-30):** Registro aberto com verificação de e-mail (comandos Cypress de register + Mailpit já existem aguardando).
- **D5 — MVP redefinido (2026-12-01):** Funil Kanban sozinho não é MVP. MVP = Fase 1 (fundacional, COMPLETE) + Fase 2 (pré-requisitos dos agentes: ciclo do lead, configurações de tom/serviço, onboarding conversacional) + Fase 3 (orquestração WhatsApp via Cloud API da Meta: agente de qualificação + agente de prospecção). Produtividade (notas/dashboard/import) virou Fase 4, pós-MVP. Fase 2 vem antes da Fase 3.
- **D6 — Ciclo do lead (2026-12-01):** Lead = Oportunidade evoluída, não entidade nova. Estágio/flags adicionais: "Não enriquecido", enriquecido, qualificado, reprovado/descartado, "Potencial" (escalado ao humano). Modeling exato na design da Fase 2.
- **D7 — Escala para humano (2026-12-01):** Quando o agente classifica "Potencial": notificação ao usuário + conversa continua fora da plataforma (WhatsApp do usuário). Inbox de chat in-platform fica para Future Considerations.
- **D8 — Regras da API Meta (2026-12-01, confirmado na doc oficial):** Templates aprovados são o único tipo de mensagem enviável fora da customer service window; a janela abre com a resposta do lead (24h citadas pelo usuário — duração exata a confirmar na design da Fase 3). Opt-in, messaging limits e políticas aplicáveis.
- **D9 — Ciclo do lead na UI (2026-12-01):** Vista "Leads" separada do funil (5 colunas de venda intactas). Kanban por estado: Não enriquecido / Enriquecido / Qualificado / Reprovado. Qualificar = promoção ao funil ("Novo" + badge, terminal); reprovar fica na vista (descarte ≠ Perdido, terminal). Override manual completo na Fase 2 (sem agentes) e humano depois. Entrada via checkbox "enviar para os agentes" no cadastro do contato. Defaults assumidos na spec (confirmar na revisão): checkbox marcado por padrão, título do lead = nome do contato, 1 lead ativo por contato.
- **D10 — IA na Fase 2 (2026-12-01, rev. na spec):** Onboarding conversacional usa LLM real desde a Fase 2 (de-risk da integração antes da Fase 3), com chave da plataforma — sem BYO no MVP. Onboarding **pulável** (o chat abre no login de quem não tem config completa, mas o usuário pode explorar o sistema antes — porém em modo read-only (escritas de negócio bloqueadas); falha do LLM → banner "onboarding pendente", nunca lockout), refazível via Configurações (não-bloqueante). **Alerta fixo e não dispensável sobre os kanbans (Funil e Leads) enquanto a config do agente estiver incompleta**, completável via onboarding OU preenchimento manual das Configurações; **sistema read-only enquanto config incompleta** (escritas de negócio desabilitadas no UI e rejeitadas 403 no servidor; Configurações editável como desbloqueio manual). Entrevista + simulação de conversas; respostas viram exemplos de estilo (few-shot) que alimentam as Configurações do Agente — fonte única da identidade. Provider específico: design. Testes sempre determinísticos (fakes PHPUnit + intercept E2E) + rota testing-only que preenche a config do agente do usuário logado (setups de teste, bloqueada fora de env de teste); custo de LLM zero em suite.
- **D11 — Provider LLM da Fase 2 (2026-12-01):** Primeiro provedor: `claude-haiku-5-5` via assinatura opencode-go — mesmo padrão do projeto fin (`laravel/ai` com provider nomeado `opencode`, `driver: 'anthropic'`, `url`/`key`/`model` das env `OPENCODE_*`; endpoint `https://opencode.ai/inference/anthropic/v1`). `.env` local com `OPENCODE_API_KEY=dummy` até o usuário providenciar a chave real após a implementação final. Failover p/ providers diretos (Anthropic/OpenAI, mesmo preço) = 1 linha de config. Gemini descartado (7× mais caro hoje; dobra em 01/01/2027; cap Tier 1 US$ 250/mês do Google).


(nenhum)

## Lessons

- Mapeamento brownfield (2026-11-30): código é boilerplate limpo — só existe `GET /` (Home vazia), User padrão e infra de qualidade. Comandos Cypress `register`/Mailpit prontos aguardando rotas de auth.
- **Execução da Fase 1 (2026-11-30)**: PHP/Composer/npm no container `wdocker-php85-1`; **Cypress só no host** (container não tem browser) com `CYPRESS_BASE_URL=http://prospect.localhost` (app servido via nginx wdocker, não artisan serve). **`npm run build` é obrigatório antes de rodar E2E** após mudar frontend (nginx serve o bundle, não o dev server). Queue worker `php artisan queue:work` precisa estar rodando para os e-mails (Mailpit localhost:8025).
- TD5 resolvido em T4: notifications nativas de auth NÃO são queueable — `App\Notifications\VerifyEmail`/`ResetPassword` estendem as nativas + `ShouldQueue`; overrides nos métodos de envio do model User.
- Código morto: `Components/DynamicIcon.tsx` importa `@/lib/icon-catalog` inexistente (nada o importa hoje; resolver em T17 se for usado).
- **Fase 1 executada (2026-11-30 → 2026-12-01)**: 18 tasks, 14 commits, sub-agentes coder com TDD e gates entre etapas. Aprendizados: session interruption NÃO mata subagentes em background — antes de re-despachar, confirmar `git status` + arquivos alvo no momento atual (ocorreu colisão de 2 agentes T16, resolvida com abort duplo + validação da árvore). Bugs reais pegos no processo: regex do Mailpit nunca casava com `/email/verify`; crash React `removeChild` na reconciliação pós-drag (dragula move o node antes do setState); `global` indefinido no bundle por causa do dragula (polyfill no vite.config); overflow-x do board esticava o header (min-w-0).
- **Execução Fase 2 (2026-12-01)**: model default dos sub-agentes coder/explorer (`opencode-go/mimo-v2.5`) indisponível nesta sessão — despachar com override `model: opencode-go/glm-5.3` (usado nas 11 tasks concluídas). T12 cancelado pelo usuário ANTES de escrever (árvore limpa). Guard defensivo do T10 (`transition` com `lead_status` null → 422 'Somente leads podem ser movidos no ciclo.') sem teste — cobrir no T12. Sessão pausada; retomada via `.specs/HANDOFF.md`.
- **Fechamento Fase 2 (2026-12-02)**: (1) queue worker é efêmero — morre quando o container cai/reinicia; conferir antes de qualquer E2E (cada spec de registro queima ~30s no `waitForVerificationLink` com worker morto); subir com `docker exec -d wdocker-php85-1 php artisan queue:listen --tries=1 --sleep=1`. (2) `Notification::fake([...])` com allow-list NÃO funciona no Laravel 13.8 (array silenciosamente ignorado, tudo é faked) → `tests/Support/PartialNotificationFake.php` fakes só a classe alvo e deixa o database channel real. (3) Flake sonner×sino: toasts cobrem o canto top-right por ~4s — em E2E, esperar `[data-sonner-toast]` desmontar antes de clicar elementos no mesmo canto (não `cy.wait(n)`). (4) Composer intercepta flags de script: `composer coverage-check --update` NÃO repassa `--update` → chamar `php artisan coverage:check --update` direto. (5) Paralelismo [P] T13×T14 seguro com regra de ouro: sub-agente só faz stage dos próprios arquivos (T13 viu WIP do T14 na árvore e não o sequestrou).

## Todos

- [x] Spec, Design, Tasks e Execução da Fase 1 — **DONE** (2026-12-01)
- [x] Spec da Fase 2 — DONE (2026-12-01): `.specs/features/fase-2/spec.md` + `context.md`; 11 requirements (LEAD-01..04, CONF-01..03, ONB-01..03, NOTIF-01); decisões D9–D10; defaults confirmados por aprovação
- [x] Design da Fase 2 — DONE (2026-12-01): `.specs/features/fase-2/design.md` — laravel/ai (SDK first-party), provider claude-haiku-5-5 via opencode-go (padrão fin, D11), ciclo do lead como colunas nullable em opportunities, gate read-only via middleware + shared prop, notificações database sync, ScriptedOnboardingAgent p/ E2E, testing routes /testing/*
- [x] Tasks da Fase 2 — DONE (2026-12-01): 15 tasks em 4 fases com granularidade/diagrama/co-locação validados; merge-forwards explícitos (L2→T11, O2/O3→T8)
- [x] Execução da Fase 2 — **DONE (2026-12-02)**: T1–T15 completos (commits `962bec7` → `fde1279` + fechamento); 136 feature tests / 981 assertions, 44/44 E2E, gates verdes; coverage ratchet 17.05% → 88.51%; requirements 11/11 → Verified na spec; ROADMAP Fase 2 → COMPLETE
- [ ] Pós-implementação (D11): trocar `OPENCODE_API_KEY=dummy` pela chave real da assinatura opencode-go no `.env` local — usuário providencia
- [ ] Limpeza menor: TODO(funnel) nos comentários de LoginController/EmailVerificationController; módulo morto `DynamicIcon.tsx` (`@/lib/icon-catalog` inexistente — usar ou remover)
- [ ] Considerar `XDEBUG_MODE=coverage` no script composer `test-coverage` (exigido manualmente no container)

## Deferred Ideas

- Inbox de chat in-platform, estágios customizáveis, campos custom — ver ROADMAP Future Considerations.
- Mensagens de e-mail nativas (verificação/reset) em pt-BR via `toMailUsing` (hoje saem em inglês do framework).

## Preferences

- (nenhuma registrada)
