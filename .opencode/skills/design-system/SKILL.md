# Design System

Visual patterns, layout architecture, and component conventions for this project. Every new page or component must follow these rules.

## Design Direction

**Concept:** Painel Espacial — the chrome recedes and content floats in inset panels with generous corners, hierarchy by elevation, spring motion and pointer-down feedback (based on Apple's fluid-interface principles).

**Tone:** refined, trustworthy, warm; never cold/corporate. **Aesthetic:** light canvas with a subtle indigo wash, white raised surfaces, indigo accent. **Dark mode:** fully supported (`system | light | dark`, persisted on `users.theme`); surfaces lift above the canvas and text stays high-contrast.

**Font:** Instrument Sans throughout (bunny, weights 400/500/600). Mono fallback stack for numbers.

## Color Tokens

All colors are OKLCH CSS custom properties in `resources/css/app.css`; the shadcn semantic variables are re-mapped onto the spatial surfaces. Never hardcode color values.

| Variable | Light | Dark | Purpose |
|---|---|---|---|
| `--background` / `--canvas` | `oklch(0.958 0.008 276)` | `oklch(0.150 0.012 270)` | Page canvas (warm off-white / deep navy) |
| `--card` | `oklch(1 0 0 / .92)` | `oklch(0.200 0.012 270 / .92)` | Floating panels |
| `--popover` | `oklch(1 0 0 / .96)` | `oklch(0.225 0.012 270 / .96)` | Menus, dialogs |
| `--primary` | `oklch(0.511 0.262 276.966)` | `oklch(0.648 0.150 276.966)` | Indigo actions |
| `--accent` | `oklch(0.940 0.040 276.966)` | `oklch(0.270 0.080 276.966)` | Tinted icon chips, highlight |
| `--border` | `oklch(0.885 0.012 272)` | `oklch(0.300 0.020 270)` | Hairlines |
| `--muted-foreground` | `oklch(0.520 0.020 272)` | `oklch(0.680 0.020 270)` | Secondary text |
| `--ring` | primary @ .28 | primary @ .45 | Focus ring |
| `--hero*` | dark navy brand block | lifted navy | Landing hero / featured plan |

### Surfaces & helpers
- `.app-canvas` — brand radial wash over the background (light + dark variants).
- `.glass` — translucent blurred material for floating chrome (sidebar can use solid `--sidebar` instead).
- `shadow-elevation-1/2/3` — ambient shadows per theme.
- `.pressable` — scale feedback on `:active`.
- Status colors: `text-emerald-600` / `text-rose-600` / `text-amber-600` already carry dark-mode overrides; prefer them.

## Typography

| Class | Use |
|---|---|
| `page-title` (2rem/750/−0.03em) | Page titles |
| `text-2xl font-semibold tracking-tight` | Section headings |
| `text-lg font-semibold` | Card titles |
| `text-sm font-medium text-muted-foreground` | Subtitles, labels |
| `text-sm` | Body |
| `text-xs text-muted-foreground` | Meta, captions |
| `text-[10px] uppercase tracking-[0.14em] font-semibold` | Sidebar section labels |

Numbers use `font-mono` + `tabular-nums`.

## Layout Architecture

```
AuthenticatedLayout            # app-canvas wrapper + Toaster(theme)
├── AppSidebar                 # inset rounded panel (250px / 84px), hidden < lg
├── AppHeader                  # floating glass pills (breadcrumb, theme, bell, account)
├── MobileTabBar               # fixed bottom glass tab bar, < lg only
└── <main>                     # px-3/pt-5, pb-28 on mobile
```

- **AppSidebar:** floating `rounded-3xl` panel with `m-3`, pills for items; active item is a solid primary pill. Width animates with `useSpring` (one value shared with the layout). Collapsed state keeps icons + tooltips. `data-cy="sidebar-toggle"`.
- **AppHeader:** breadcrumb pill (`data-cy="app-breadcrumb"`) + `ThemeToggle` (`theme-toggle`), notifications bell, user chip, logout. No opaque top bar.
- **MobileTabBar:** Agentes / Funil / Leads / Contatos / Ajustes; active = primary pill; `data-cy="mobile-tab-<slug>"`.
- **GuestLayout:** centered `rounded-[28px]` card on the canvas with brand row + theme toggle.
- **LandingLayout:** floating glass header (brand, anchors, theme toggle, CTAs) + `.app-canvas`.

## Component Patterns

### shadcn/ui rules
- Primitives live in `components/ui/` and are never edited manually. Spatial styling is centralized in `app.css` overrides keyed by `data-slot` (`card`, `button`, dialog/sheet/popover content, input/textarea): cards `rounded-3xl` + `shadow-elevation-1`, buttons pill, overlays `rounded-2xl` + `shadow-elevation-2`.
- Domain components live in `Components/[Domain]/`.

### Cards / metrics
```tsx
<div className="rounded-3xl border border-border bg-card p-6 shadow-elevation-1">
  <p className="text-sm font-medium text-muted-foreground">Label</p>
  <p className="mt-1 font-mono text-3xl font-semibold tabular-nums">1.284</p>
</div>
```

### Kanban
Columns are `rounded-2xl` cards (`StageColumn`); opportunity cards `rounded-2xl shadow-elevation-1`. Drag stays on dragula (visual `.gu-mirror` feedback restyled); no momentum engine yet.

### Forms
`useForm()` + shadcn primitives; inputs are `rounded-xl` (global override). Errors under the field in `text-destructive`.

### Buttons
Pill by default (global override). Variants unchanged: `default` primary, `outline`/`ghost` secondary, `destructive`, `size="icon"` circular.

## Motion

- Springs: damping 0.8 / response ~0.3 for sheets; sidebar collapse uses `useSpring` (velocity-aware, interruptible). Hook: `hooks/use-spring.ts`.
- Feedback on `:active` (`.pressable`); entrances stagger ~40ms; sheets slide from bottom along the same axis they dismiss.
- Respect `prefers-reduced-motion` (jump instead of animate) and `prefers-reduced-transparency` (drop blur/gradient).

## Theme

- Toggle: `ThemeToggle` (Claro/Escuro/Sistema), posts to `route('theme.update')`, applies instantly and persists on `users.theme`.
- `<html class="dark">` is rendered server-side for explicit preferences (no FOUC); `system` resolves via inline script + `prefers-color-scheme`.
- Shared prop `theme` (typed in `types/index.d.ts`); effective scheme via `hooks/use-effective-theme.ts` (used by sonner).

## Anti-Patterns

- Hardcoding colors/radius/shadows — use tokens.
- Editing `components/ui/*`.
- Building the shell inline — always wrap pages in `AuthenticatedLayout`/`GuestLayout`/`LandingLayout`.
- Opaque header bars, divider-heavy layouts, low-contrast status text in dark mode.
- Animating only on hover/click (feedback belongs on press).
