# Roadmap

**Current Milestone:** Fase 1 — MVP Fundacional
**Status:** Planning

---

## Fase 1 — MVP Fundacional

**Goal:** Um freelancer se cadastra, cadastra seus contatos e acompanha suas oportunidades em um funil Kanban até fechar.
**Target:** Critério — registrar conta → criar contato → mover oportunidade até "Ganho" funcionando ponta a ponta, com quality gates verdes.

### Features

**Autenticação** - PLANNED

- Registro com nome, e-mail e senha + verificação de e-mail (Mailpit em dev/prod)
- Login/logout; rotas do app protegidas por auth
- Reset de senha

**Contatos** - PLANNED

- CRUD de contatos (nome obrigatório; e-mail, telefone, empresa, notas opcionais)
- Listagem com busca; isolamento total por usuário

**Funil de Oportunidades** - PLANNED

- Kanban com estágios fixos: Novo → Contatado → Proposta → Ganho / Perdido
- Criar oportunidade vinculada a um contato, com valor opcional (BRL)
- Mover card entre estágios (drag-and-drop, persistência otimista)
- Marcar como Ganho/Perdido; excluir

---

## Fase 2 — Produtividade

**Goal:** Reduzir fricção do uso diário e dar visão do estado do negócio.

### Features

**Notas e Timeline** - PLANNED

- Anotações por contato/oportunidade com histórico

**Dashboard** - PLANNED

- Contadores: leads novos, propostas abertas, ganhos no mês

**Importação** - PLANNED

- Importar contatos de CSV

---

## Fase 3 — Crescimento

**Goal:** Sustentar o produto como SaaS.

### Features

**Times e convites** - PLANNED
**Cobrança/assinaturas** - PLANNED
**Relatórios de funil** - PLANNED

---

## Future Considerations

- Estágios customizáveis por conta
- Integração de e-mail/WhatsApp (rastrear conversas)
- Campos customizáveis no contato
- Exportação/API pública
- App mobile (PWA)
