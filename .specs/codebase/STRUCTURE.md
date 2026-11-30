# Structure

```
app/
├── Http/
│   ├── Controllers/Controller.php        # base vazio
│   └── Middleware/HandleInertiaRequests  # shared data pronto
├── Models/User.php                       # padrão Laravel
├── Services/Coverage/                    # util interno (baseline cobertura)
└── Support/Toast.php                     # helper flash/toast
resources/js/
├── Pages/Home.tsx                        # shell vazio (AuthenticatedLayout)
├── Layouts/{Authenticated,Guest}Layout.tsx
├── Components/{AppSidebar,AppHeader,DynamicIcon}.tsx  # shell genérico
├── components/ui/                        # ~20 primitivas shadcn
├── hooks/use-flash-toasts.ts
├── lib/{utils,toast}.ts, types/index.d.ts
routes/web.php                            # só GET / (home)
cypress/e2e/home.cy.js + support/commands.js (register + Mailpit prontos, aguardando auth)
.github/workflows/{quality-gate,opencode}.yml
docker-compose.prod.yml
```
