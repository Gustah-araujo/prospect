# Architecture

## Visão geral

Monolito Laravel + Inertia. Sem API REST separada — tudo via Inertia (props do controller, mutações via useForm()). Não reintroduzir workspaces (`/w/{uuid}/...`).

## Fluxo request

Route → Controller (action) → FormRequest (validação) → Service (regra de negócio) → Model → ApiResource → Inertia page.

## Camadas

- `app/Http/Controllers/` — por domínio, resposta sempre via ApiResource
- `app/Http/Requests/` — StoreXRequest / UpdateXRequest por ação
- `app/Http/Resources/` — ApiResource por model; models aninhados também viram Resource
- `app/Services/` — lógica de negócio (hoje só Coverage util + Toast em Support/)
- `app/Policies/` — autorização por model (crítico para isolamento multi-conta)
- `resources/js/Pages/<Dominio>/` — páginas Inertia por domínio
- `resources/js/Components/<Dominio>/` — componentes de domínio
- `resources/js/hooks/`, `lib/` — compartilhados

## Estado atual

- Única rota: GET `/` (name: home) → Inertia 'Home' (shell vazio)
- Único model: User (padrão Laravel)
- Middleware HandleInertiaRequests pronto (shared data)
