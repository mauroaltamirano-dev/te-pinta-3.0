# Design system

> **Current rule (2026-10-16):** the admin is light-only. Restaurant branding replaces the former dark/coral theme. Te Pinta defaults to `#b84f3f`; changing the restaurant accent does not require an asset rebuild.

shadcn/ui is the accessible primitive layer, not the visual identity. Public and admin experiences share token mechanics but differ in composition and density: the public site is mobile-first; admin/POS is tablet/desktop-first and must remain usable on phones.

## Layers

| Layer | Location | Rule |
| --- | --- | --- |
| Tokens and Tailwind theme | `resources/css/app.css` | Single source for color, type, spacing, radius, shadow and state decisions |
| shadcn primitives | `resources/js/components/ui/` | Low-level accessible primitives; no business behavior |
| Shared Te Pinta UI | `resources/js/components/shared/` | Reusable compositions: `admin-sidebar`, `admin-module-navigation`, `admin-page-shell`, `admin-section-navigation`, `admin-empty-state` |
| Feature UI | `resources/js/features/<feature>/components/` | Business components owned by one feature |
| Layouts | `resources/js/layouts/` | `public-layout`, `admin-layout`, `settings-layout` (full-height panel for Productos and General), `auth-layout` |

## Rules

- Consume semantic tokens (`background`, `foreground`, `primary`, `card`, `muted`, `border`, `ring`, `destructive`, `admin-*`, `public-*`), never raw colors in components. Add a token only for a reusable design decision.
- Before adding a component: check `components/ui`, then `components/shared`, then the owning feature. Add a wrapper only when it centralizes a real visual or behavioral policy. Do not duplicate buttons, dialogs, inputs, product cards, money presentation or status badges under new names.
- Preserve visible focus, contrast, keyboard navigation, reduced-motion preferences and touch targets of at least 44 px.
- Responsive behavior is recomposition, not proportional shrinking: tables become rows or cards on phones, without page-level horizontal scroll.
- Prices and totals displayed in React come from backend previews; components format, they never calculate.
- Visible text is Spanish (Argentina); enums, identifiers and code are English.

## Theme and branding contract

`restaurants.accent_color` stores a lowercase six-digit hex color. `Core/Branding/AccentPalette` validates it and derives nine `--brand-*` variables. `BrandingServiceProvider` injects the current `RestaurantContext` palette into the root HTML; shared Inertia `brand` props and `useRestaurantBranding` update the same variables after SPA navigation. Neither cookies, local storage nor the OS can enable dark mode.

Edit **Configuración → General → Color de acento** with `catalog.manage`, the same permission as General settings (active owners and managers). Both route middleware and the Form Request enforce it. The preview is local until saved; backend validation remains authoritative. Accents must contrast at least 3:1 against white for boundaries and 4.5:1 with white action labels. Text and hover shades mix 85% accent with black; pressed text uses 70%; subtle, muted and border shades mix 8%, 15% and 50% accent with white. The database checks shape; invalid direct-SQL colors fall back to the safe default when rendered.

## Tokens

Public palette (`.public-theme`, applied by `PublicLayout`):

| Token | Value | Use |
| --- | --- | --- |
| `public-canvas` | `--brand-accent` (default `#b84f3f`) | Navigation bar, primary actions, active filters, small accents |
| `public-earth` | `#f1f1f1` | Page background (`--background`); cards are white (`--card`) |
| `public-earth-ink` | `--brand-accent-pressed` (default `#81372c`) | Eyebrows, links and hover of primary actions |
| `public-ink` | `#1b1b1b` | Body text; footer and photographic hero backgrounds |

Red is an accent, never a large content surface: earth and white carry content, ink carries the heroes and the footer. White text on canvas reaches 4.97:1; ink on earth 15.25:1; ink on white 17.22:1; muted text (`#575250`) 6.82:1 on earth; earth-ink 7.39:1 on earth. Brand assets live in `public/images/brand/` (wordmark in the header, monogram in the footer); products without a photo show the monogram (`public/icons/te-pinta-logo.svg`) through `ProductImagePlaceholder`. Brand assets live in `public/images/brand/` (wordmark in the header, monogram in the footer).

Admin roles are defined on `:root`; Tailwind v4 exposes them as semantic utilities. Shared primitives use `background`, `foreground`, `primary`, `primary-foreground`, `muted`, `border` and `ring`. Admin aliases consume the same source, including portalled dialogs and menus.

| Token | Value | Use |
| --- | --- | --- |
| `admin-canvas` | `#f7f8fa` | Workspace |
| `admin-surface` | `#ffffff` | Sidebar, panels, dialogs and cards |
| `admin-surface-raised` | `#eef1f5` | Nested sections and neutral controls |
| `admin-border` / `admin-control-border` | `#dce1e7` / `#7a8594` | Decorative / interactive boundaries |
| `admin-text-primary` / `-secondary` / `-tertiary` | `#202936` / `#4b5768` / `#596577` | Text hierarchy |
| `admin-accent` / `admin-on-accent` | Restaurant accent / white | Filled action and contrasting label |
| `admin-accent-text` / `admin-accent-hover` | Derived darker shade | Links / hovered filled actions |
| `admin-selection` / `admin-action` | Derived subtle / muted shade | Selected rows and secondary emphasis |
| `success` / `success-subtle` | `#166534` / `#e7f5ec` | Delivered, paid, active |
| `warning` / `warning-subtle` | `#854d0e` / `#fff4db` | Awaiting confirmation, attention |
| `info` / `info-subtle` | `#075985` / `#e8f2fc` | Confirmed, processing |
| `prepared` / `prepared-subtle` | `#5b21b6` / `#f0ecfc` | Prepared |
| `danger` / `danger-subtle` | `#991b1b` / `#fdecec` | Cancelled, error |
| `overlay` / `on-overlay` | `#17212b` / white | Scrims and content over photographs |
| `ticket-paper` / `ticket-ink` / `ticket-muted` / `ticket-rule` | `#fff8ed` / `#2f2925` / `#6f6259` / `#d9cbbd` | Receipt dialog |

Measured WCAG contrast ratios: default white-on-accent **4.97:1**; accent text on white **6.42:1**; status text on its own tinted background: success **6.34**, warning **6.27**, info **6.68**, prepared **7.75**, danger **7.28**. Secondary text on white reaches **7.34:1**; tertiary text on canvas **5.56:1**. Re-measure the actual rendered pair when adding roles or opacity.

`orderStatusLabels` and `orderStatusStyles` in `features/orders/presentation.ts` own the shared vocabulary: pending confirmation is **En espera**, waiting is **Confirmado**. Dashboard reuses these labels instead of maintaining another map. Chart fills, strokes and legend markers use the same semantic role colors.

Money is integer pesos formatted by `formatMoney` in `lib/format.ts` (es-AR, ARS, no decimals, e.g. `$ 16.650`); inventory costs use `formatCost`, which shows **Sin costo conocido** for an unknown cost instead of `$ 0`. Admin features import these instead of building their own `Intl.NumberFormat`.

Admin typography remains Barlow 400/500/600, bundled in `resources/fonts/` (OFL licence in `resources/fonts/OFL.txt`). The root uses `font-orders`; the public shell explicitly keeps `font-sans`. Public editorial headings use `font-serif`, Fraunces 600 (latin), bundled at build time by the `bunny()` font provider in `vite.config.ts` and served from `/build/assets/`, so there is no runtime third-party request and the public gateway allowlist is unchanged. Only weight 600 ships: serif text uses `font-semibold`, never `font-bold` or `font-black`, to avoid synthesized bold.

## Admin compositions

- **Page shell.** `AdminPageShell` owns the 80rem maximum width, centered exterior and 24 px vertical rhythm; `AdminLayout` alone owns the gutters (20 px mobile, 24 px from 640 px). Order: optional breadcrumbs, `AdminPageHeader` (one H1), optional `AdminSectionNavigation`, content. Simple forms use `admin-form-content` (48rem). Never add another padded outer container.
- **Section navigation** uses real Inertia links with `aria-current="page"` derived from the URL (query parameters preserved), never local state; on narrow screens it scrolls inside its own container. Module tabs come from the navigation model: `AdminModuleNavigation` (rendered by `AdminLayout` above the page) shows the permitted sections of the active entry when it has two or more — Inventario (Insumos · Recetas · Producción · Ajustes de stock · Costos, with Packaging y gastos inside Costos), Marketing (Producto destacado · Instagram) and Configuración (General · Plano del salón · Usuarios). Gestión renders its own sections because its ledger views share one route: `ManagementSectionNavigation` (from `features/management/navigation.ts`) shows Panorama · Movimientos · Billeteras · Compras · Auditoría on the ledger, Compras and Auditoría pages, ledger links keep the reporting filters, and **Registrar operación** is a header action (`aria-current` while open), not a tab. Breadcrumbs start at **Panel** (`adminBreadcrumbRoot`), omitted for users without `dashboard.view`.
- **`admin-ui`** is an explicit local opt-in that adapts Button/Input/Select/Textarea to 44 px targets and local focus tokens. It is not global; portalled Dialog/Sheet content must opt in separately.
- **Searchable select.** `components/shared/searchable-select.tsx` is the shared combobox (Popover trigger plus a filtered, keyboard-navigable listbox) for long option lists; its portalled content opts into `admin-ui admin-shell`. It renders an optional category grouping and a right-aligned `meta` (used for current stock). `features/inventory/components/insumo-select.tsx` wraps it for inventory items, formatting stock through `formatInventoryQuantity`. Prefer it over a native `<select>` only when the list is long enough to need search; short selects stay native.
- **Composition components format, never compute**, including the searchable select's stock `meta`, which is pre-formatted by the caller.
- **Panels.** Use `Card className="admin-ui admin-panel"` (12 px radius, 16/24 px padding) for grouped surfaces, `admin-panel-table` for edge-to-edge tables. Do not nest panels by default.
- **Inventory operation forms.** Recipes, production history, stock adjustments and production registration use the same page shell and panel rhythm as Insumos. History entries stay articles, and operation forms use bounded widths and ordinary left-aligned actions. The production form links to recipe creation because eligibility comes from a current recipe producing the item, not merely its inventory capabilities.
- **Empty states.** `AdminEmptyState` shows a short heading, explanation and caller-supplied real actions; never hard-coded metrics or fictitious data.
- **Spacing tokens:** 4/8/12/16/20/24/32 px.
- **Navigation.** `features/admin-navigation/model.ts` is the single source of the admin information architecture: 9 entries in 6 groups (Operación: Vender, Pedidos, Clientes · Resumen: Panel · Catálogo: Productos, Marketing · Stock y costos: Inventario · Finanzas: Gestión · Configuración: Configuración). Each entry is visible only with the permission its route requires (Vender needs `orders.manage`; Configuración appears when any of its sections does), and each entry lists the path prefixes it absorbs for active-route matching. `admin-sidebar.tsx` renders it as a 104 px icon rail with tooltips below `2xl` and a 232 px sidebar with group headings and visible labels from `2xl` (1536 px), so every narrower viewport keeps the content width it had with the rail (the orders `xl` composition needs it); phones get a bottom bar (Vender, Pedidos, Panel, Más) whose sheet lists the remaining entries by group.
- **Order detail reuse.** Dashboard and Customers open `features/orders/components/order-detail-sheet.tsx`, which renders the same `OrderDetailContent` as the full page; the orders list opens the compact `OrderTicketDialog`. Do not build another order detail.
- **Quick order** (`pages/admin/home.tsx`): catalog column plus a current-order panel; continue opens a Sheet with the shared order detail fields. Phones get a two-column catalog with 44 px quantity targets and a bottom sheet for the order.
- **Floor editor** (`features/restaurant/`): proportional renderer that keeps logical aspect ratio, pointer drag and resize on desktop, labeled numeric geometry controls on mobile, explicit save with dirty and conflict feedback, and an `editable=false` read-only mode.
- **Table service** (`pages/admin/tables/`, `features/tables/`): phone-first. The board opens on the floor plan (`tables-floor-plan.tsx`): each area drawn with the floor editor's proportions, tables at their stored position, shape, size and rotation, filled with the `success`/`info`/`warning` state tokens (a receipt icon when the bill was requested), each an upright link of at least 44 px; detail (total, state, waiter) appears as the table's drawn width allows (container queries), and a chip row under each area always shows the open tables' waiter and total. Phones show one tab per area with the plan scaled to the width; wider screens show every area. A "Plano"/"Lista" toggle switches to the list of table cards (code, area, status badge, total, waiter); the table page stacks provisional total, bill actions, the round composer (category chips, 44 px quantity targets, "+6" for empanadas, a review dialog before anything reaches the kitchen) and the round history. Vender's tabs (Mostrador, Mesas, Impresión) also render on the POS home.
- **Submission failures.** Every failed admin submission raises one error toast (`lib/submission-failure.ts`, id `submission-failure`, so repeats replace it): `hooks/use-submission-failure-toast.ts` (mounted by `AdminLayout`) covers Inertia non-GET visits — validation errors show their first message, error statuses a message per status (403, 419, 422, 429, other) instead of Inertia's error-page modal, lost connections a message that asks to check whether it was saved before retrying. Error-status and connection events do not name their visit: with only submissions in flight the toast replaces Inertia's handling; with a GET in flight too Inertia keeps its default and the toast is decided when the failed visit finishes. Fetch-based submissions (quick order, floor save, attachments) call `notifySubmissionFailure` themselves and share `serverFailureMessage` (first validation error, the 422 message, otherwise a Spanish message per status); a successful response that is not JSON is an error, never a saved record. Inline errors stay where pages already show them; page navigations and polling keep Inertia's default handling.
- **Brand mark.** `components/brand-logo.tsx` applies restaurant colors to the monochrome `public/icons/te-pinta-mark.svg` mask (sidebar and auth). The favicon uses the default-accent `te-pinta-logo.svg`; PWA and Apple touch PNG assets remain static.
- The split-auth brand panel intentionally remains `bg-zinc-900` in both color schemes; its logo and restaurant name use fixed white text for readable contrast.

## Public compositions

- `PublicLayout` applies the public theme to navigation, content and footer and shows a single floating cart button (with count) on Home, menu and product detail when the cart is not empty, never on `/cart`; it respects the mobile safe area.
- The header is the red navigation bar (Inicio, Menú); the footer is ink with brand, ordering facts and links to the menu and cart.
- The menu is a carta: a compact ink hero with a decorative illustration (`public/images/brand/bg-empanada.png`, hidden from assistive technology), a full-width sticky white category bar (subcategory row underneath when the chosen category has them), then one section per category (serif H2) with subcategory groups (H3). Cards are white: category eyebrow, serif name linking to the detail, the dozen price first, then "+ Docena" as the primary action and "+ Media docena" / "Unidad" as secondary actions.
- Product detail and cart use the same light surfaces; their primary action is red and secondary actions are outlined.
- `FeaturedProductCard` (in `features/marketing/`) applies the public theme locally because the admin Marketing preview reuses it. It receives only the public-safe view model and uses the existing `Button`, `formatPesos` and `CartProvider`. Without an eligible recommendation, Home shows a photographic link to the menu, never a placeholder offer.

## Verification

Browser specs capture desktop and mobile screenshots into `storage/app/` (not versioned). `tests/e2e/admin-visual-primitives.spec.ts` covers the shared admin primitives. `tests/e2e/light-theme.spec.ts` checks legacy dark preferences, rendered status contrast, local preview, persistence across reload/public navigation and backend error feedback on desktop/mobile. PHP branding tests cover palette derivation, validation, current-restaurant isolation and root/Inertia variables.
