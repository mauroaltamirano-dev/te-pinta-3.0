# Orders list: Mesas tab, delivery-type filters, default ordering

Slice 7. Branch `feat/orders-list` off main (d10708c). Separate table orders from
counter/pickup/delivery, add server-backed delivery-type filters, and fix the default
list ordering so recent activity is on top.

## Specs

- **S1** Default ordering fix. The admin order list (`GET /admin/orders`) must show recent
  activity first regardless of delivery type. Cause confirmed: the default sort is
  `delivery_date desc`; orders with a null `delivery_date` (table and counter `dine_in`
  orders) sort `NULLS FIRST` in PostgreSQL and bury recent client orders (pickup/delivery)
  that carry a real date. Verbatim problem: "a fresh client order showed far below old
  same-day tables ... OrderManagementController sorts by `delivery_date` by default ... and
  most orders are 'Sin programación' (null/implicit delivery_date), so recent activity is
  not on top." A just-created order must not be buried under old same-day tables.
- **S2** Keep the existing user-selectable sorts working (`delivery_date`, `customer`,
  `total`, `id`); only the default changes. The new default is a `recent` sort backed by
  `created_at desc`, with `id desc` as the stable tiebreak.
- **S3** Mesas (table orders) get their own section: the default view shows
  counter/pickup/delivery and excludes table orders so they do not overlap. Verbatim goal:
  "Put Mesas (table orders) in their OWN tab/section; default view shows
  counter/pickup/delivery so tables don't overlap them."
- **S4** Delivery-type filters, server-backed and URL-shareable, toggleable across the four
  kinds — Mostrador (counter), Retiro (pickup), Envío (delivery), Mesa (table). Verbatim
  goal: "Add toggleable filters by delivery type (Mostrador/Retiro/Envío and Mesa),
  server-backed, URL-shareable, combining with the existing status groups and search."
- **S5** Delivery-kind mapping over real data: `table` = order has a `tableSession`;
  `counter` = `dine_in` without a `tableSession`; `pickup` = `delivery_type = pickup`;
  `delivery` = `delivery_type = delivery`.
- **S6** The delivery-type filter combines with the existing status groups
  (all/in_progress/delivered/cancelled, exact status) and the search box; when `types` is
  absent it defaults to `[counter, pickup, delivery]`.

## Tasks

- **T1** (S1,S2) RED+GREEN: default order returns most-recent-activity first; existing
  selectable sorts still work. Controller query + validation. Done — commit `fe56228`.
- **T2** (S3,S4,S5,S6) RED+GREEN: delivery-type filter returns only the requested kinds,
  defaults to non-table, combines with status + search. Done — commit `fe56228`.
- **T3** (S3,S4) Frontend: delivery-type toggle chips (Mostrador/Retiro/Envío/Mesa),
  URL-shareable, default sort `recent`. Done — commit `d0c10a7`.
- **T4** Docs: update `docs/ORDERS_AND_PRICING.md` "Admin order list". Done — commit `70a19f3`.

## Log

- **L1** (user request verbatim):

  You are implementing Slice 7 (Pedidos list: separate Mesas tab, delivery-type filters, fix ordering)
  of the Te Pinta 3.0 admin. Worktree: this directory (../tepinta3.0-worktrees/orders-list), branch
  feat/orders-list, based on main (d10708c). Reply to me in Spanish (Rioplatense). Read AGENTS.md,
  docs/INDEX.md, docs/ORDERS_AND_PRICING.md and docs/DESIGN_SYSTEM.md before coding.

  ## Rules
  - No push, no deploy, no production DB writes. Create odd/tasks/orders-list.md (Specs + Log with the
    user request verbatim) before the first write; keep a todo list; commit in reviewable slices.
    Code/artifacts English, UI copy Spanish. Conventional Commits, no AI attribution.

  ## Problems (user feedback)
  1. In /admin/orders, table orders (Mesas) bury recent counter/delivery orders: a fresh client order
     showed far below old same-day tables. DIAGNOSIS to confirm: OrderManagementController sorts by
     `delivery_date` by default (match ... default => 'delivery_date'), and most orders are "Sin
     programación" (null/implicit delivery_date), so recent activity is not on top.
  2. Mesas and the other order types (Mostrador/Retiro/Envío) are mixed in the same list and overlap.
  3. No quick filters by delivery type.

  ## Surfaces
  - app/Modules/Orders/Http/Controllers/OrderManagementController.php (list query, sort, filters).
  - resources/js/pages/admin/orders/index.tsx (tabs Todos/En curso/Entregados/Cancelados, cards, search).
  - Order source/type (table vs counter vs pickup vs delivery): confirm how it is modeled (Order model
    + AdminOrderResource) so filters/tabs map to real data.

  ## Goal
  1. Fix the DEFAULT ordering so recent activity is on top regardless of type (e.g. created_at/updated_at
     or business date then id DESC) — a just-created order must not be buried under old same-day tables.
     Keep the existing user-selectable sorts working; only change the default. Confirm the cause first.
  2. Put Mesas (table orders) in their OWN tab/section; default view shows counter/pickup/delivery so
     tables don't overlap them.
  3. Add toggleable filters by delivery type (Mostrador/Retiro/Envío and Mesa), server-backed, URL-
     shareable, combining with the existing status groups and search.

  ## Risk
  Changes the DEFAULT ordering of a shared operational list + adds a server-side filter -> Risk: item 3.
  Medium: no snapshots/economics changes, only listing/sorting/filtering. Pin the new default order and
  the delivery-type filter with tests.

  ## Verification
  - Test-first (RED first): default order returns most-recent-activity first (new counter order ranks
    above an old same-day table); delivery-type filter returns only that type; filters combine with
    status + search. Assert through the controller, not internal storage.
  - Run focused phpunit + phpstan + pint via the ephemeral container-copy path. Frontend tsc/eslint/
    prettier. IMPORTANT: if you change any backend resource/view-model shape, run phpunit (exact-shape
    assertions may need updating). Report every check run and skipped and why. Don't push.

- **L3** Delivered. Commits on `feat/orders-list`: `fe56228` (backend: default `recent`
  ordering + delivery-type filter, RED→GREEN `OrderListFilteringTest`), `d0c10a7`
  (frontend chips + default sort), `70a19f3` (docs). Checks via the ephemeral
  container-copy path (worktree copied into the test container, `orders_list_testing`
  DB in the dev pg, real `vendor` + `composer dump-autoload` so `App\` resolves to the
  copy): `OrderListFilteringTest` 4/4 green; full `tests/Feature/Orders` 272/272 green
  (no exact-shape regression from the added `filters.types`); PHPStan OK and Pint OK on
  the changed PHP; frontend `tsc --noEmit` 0 errors, ESLint clean, Prettier clean on the
  changed TS/TSX. Not run: `make e2e` (no spec covers this flow); no push.

- **L2** Diagnosis confirmed from code: default `$sort = $filters['sort'] ?? 'delivery_date'`,
  `orderBy('delivery_date', 'desc')`. In PostgreSQL `DESC` is `NULLS FIRST`, so `dine_in`
  orders (tables + counter, null `delivery_date`) float above recent dated client orders.
  Decision: new default sort `recent` = `created_at desc`, `id desc` tiebreak. Delivery kind
  is derived (`tableSession` presence distinguishes Mesa from Mostrador), not a new column.
