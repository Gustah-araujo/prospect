# Fase 2 Context

**Gathered:** 2026-12-01
**Spec:** `.specs/features/fase-2/spec.md`
**Status:** Approved (2026-12-01) — in design

---

## Feature Boundary

A Fase 2 entrega: (1) **modelagem do ciclo do lead** na Oportunidade + vista "Leads" própria com override manual; (2) **Configurações do Agente** (serviço, nichos, tom) como fonte única da identidade do usuário; (3) **onboarding conversacional com LLM real**, pulável no primeiro acesso — navegação livre com sistema read-only + alerta persistente sobre os kanbans até a config completa (via onboarding ou preenchimento manual) — e refazível via Configurações. Nenhum agente roda (Fase 3); nenhuma integração WhatsApp (Fase 3).

---

## Implementation Decisions

### IA no onboarding

- **LLM real na Fase 2** — o onboarding já é um agente de verdade: perguntas dinâmicas reagindo às respostas e cenários de simulação gerados dinamicamente. Racional: de-risca a integração de IA (provider, custo, latência) antes da orquestração WhatsApp.
- **Chave da plataforma** (sem BYO) — o Prospect assume o custo no MVP; usuário não cadastra nada. Guardrails de uso/custo ficam para a design.
- Provider/modelo específico: **decisão de design** (a spec é provider-agnóstica).

### Ciclo do lead

- **Vista "Leads" separada** — o funil 5 colunas segue intocado (D3); leads vivem na vista própria por estado do ciclo até serem qualificados.
- **Kanban por estado** — colunas Não enriquecido / Enriquecido / Qualificado / Reprovado, espelhando a linguagem kanban do produto; transições manuais por arrastar.
- **Qualificado = promoção** — arrastar para "Qualificado" promove: card sai da vista e entra no funil em "Novo" com badge.
- **Reprovado fica na vista Leads** — descarte do agente ≠ negócio perdido; não vira "Perdido" do funil.
- **Override manual completo na Fase 2** — sem agentes rodando, o usuário qualifica/reprova à mão; na Fase 3 vira override humano.
- **Potencial** — flag via ação no card do funnel (pós-qualificação) + notificação in-app (D7); conversa continua fora da plataforma.

### Entrada do lead

- **Checkbox "enviar para os agentes"** no formulário de contato — meio-termo entre automático total e ação explícita; decidido sobre a linha original do roadmap ("entra automaticamente ao cadastrar contato").
- Editar contato pode gerar lead depois (se não houver lead ativo); desmarcar não destrói lead existente.

### Onboarding

- **Pulável** (revisto em 2026-12-01): o chat abre no login de quem não tem config completa, mas o usuário pode "explorar o sistema primeiro" — ver as telas e entender o que o sistema faz sem fazer onboarding na hora.
- **Alerta persistente sobre os kanbans** (Funil e Leads) enquanto a config do agente estiver incompleta — fixo, não dispensável, com CTA duplo (fazer onboarding / preencher Configurações).
- **Sistema read-only enquanto config incompleta** (revisto em 2026-12-01): navegação livre em todas as telas, mas toda escrita sobre dados de negócio (criar/editar/excluir contatos, oportunidades e leads, drags, Potencial) desabilitada no UI e rejeitada no servidor (403); Configurações permanece editável como caminho de desbloqueio manual.
- A captura é garantida pelo **alerta + gate read-only**, não por bloqueio de navegação.
- **Config completa via onboarding OU preenchimento manual** em Configurações — ambos desligam o alerta e reabilitam as escritas.
- **Entrevista** (profissão/serviço/diferenciais/limites) + **simulação de conversas** (agente faz personas de lead; respostas do usuário = exemplos de estilo few-shot para a Fase 3).
- **Escreve nas Configurações** (fonte única da verdade); refazer onboarding é a entrada de atualização conversacional, edição manual fica nas Configurações.

### Testes (infra de suporte)

- **Rota testing-only para mockar o onboarding**: `POST /_testing/agent-config` preenche/completa a config do agente do usuário logado sem passar pelo chat — usada nos setups de teste (E2E e feature, inclusive suite Fase 1); bloqueada (404) fora de ambiente de teste.

---

## Defaults flagged (assumidos na spec — confirmar na revisão)

- Checkbox "enviar para os agentes" **marcado por padrão** no cadastro
- **Título do lead = nome do contato** quando criado via checkbox
- **1 lead ativo (pré-promoção) por contato** — sem duplicata; após promovido/reprovado, o contato pode gerar novo lead
- **Qualificado e Reprovado são terminais** (irreversíveis), seguindo o padrão Ganho/Perdido da Fase 1
- Onboarding interrompido **retoma de onde parou** (transcript persistido)

---

## Agent's Discretion

- Escolha de provider/modelo LLM e guardrails de custo (rate limits exatos)
- Formato visual do chat (bolhas, input, indicador de digitação/streaming)
- Número de cenários de simulação por onboarding
- Modelagem exata do estado do ciclo no banco (D6 fica para a design)
- Definição exata de "config completa" (campos obrigatórios) e mecanismo do alerta (flag/timestamp vs. campos preenchidos)
- Mecanismo de enforcement do read-only (middleware vs. Policy vs. gate no service) e pontos de desabilitação no UI
- Estrutura interna das notificações (tabela, marcação de lidas)

---

## Specific References

- Vista Leads deve espelhar a linguagem do funil: drag-and-drop com update otimista + rollback, empty states por coluna, terminais irreversíveis.
- Consistência total com os padrões Fase 1: UUIDs, ApiResource, FormRequests, Policies 404-escopadas, smoke por rota/página, `data-cy` na criação.

---

## Deferred Ideas

- Lista filtrável de leads para alto volume (kanban escolhido agora)
- Presets prontos de tom de conversa (tom é aprendido no onboarding)
- "Treinar tom" avulso, sem refazer o onboarding inteiro
- Histórico versionado da config do agente (mencionado como opcional em ONB-03)
