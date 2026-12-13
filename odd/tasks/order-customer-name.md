# Order customer name on counter/salón orders (Slice 8)

Branch: `feat/order-customer-name` (base `d10708c`). Admin Orders module.
Goal: let a counter/salón order carry an OPTIONAL customer (free name snapshot and/or an
assigned existing client), default table orders to their table identity ("Mesa N") in the
list/detail, and keep a neutral label for counter/salón orders without a name. No pricing/ledger
changes. The data model (`customer_id`, `customer_name_snapshot`) already exists.

## Specs

- **S1** User intent (verbatim): "poder asignar un nombre al cliente aunque sea en mostrador o
  salón, si es una mesa, que el cliente en este caso sea el numero de la mesa, por ejemplo Mesa 5,
  no sin cliente asociado, a no ser que aclaremos algún cliente o nombre (nos dé la opción de crear
  o asignar un cliente opcionalmente, sino por defecto es el numero o nombre de la mesa, o un nombre
  de cliente que pongamos, o crear o asignar un cliente)".
- **S2** Counter/salón order creation ("Completar pedido" flow) offers an OPTIONAL customer field:
  - free customer name → stored in `customer_name_snapshot`, no customer profile created
    (decision below);
  - search & assign an existing client → `customer_id` linked (snapshot = that client's name);
  - leaving it empty keeps today's behavior exactly (no customer, immediate counter order).
- **S3** Validation: name optional, `max:160`; `customer_id` must be an existing, non-deleted
  client; an invalid `customer_id` is rejected and stores nothing.
- **S4** Display, orders list and detail, when an order has no explicit customer:
  - a table order shows its table identity ("Mesa <code>", e.g. "Mesa M1") instead of
    "sin cliente asociado" (derived presentationally from the linked dining table, not a stored
    customer);
  - a counter/salón order without a name shows a neutral label ("Mostrador"), never
    "sin cliente asociado".
  - When a name or client IS set, that is shown (name/client wins over the table label).
- **S5** Snapshots stay intact: `customer_name_snapshot` is a snapshot; historical orders are never
  recomputed from the current client. No pricing/economics touched. No migration (fields exist, the
  `orders_context_valid` check already permits customer data on `pos`/`dine_in`).

## Decision

- **D1** (owner confirmed) Counter free name = **snapshot only**; assigning an existing client links
  `customer_id`. Preserves the documented POS rule "no profile is created" and avoids polluting the
  Customers table with walk-ins. `ResolveOrderCustomer` is unchanged (dine_in + `customer_id` →
  link; dine_in without id → null, snapshot preserved).

## Tasks

- **T1** [S2,S3] Backend feature tests pinning counter customer behavior (free name snapshot,
  assigned client, empty unchanged, invalid id rejected) + resource shape. Route: inline. Commit 1.
  DONE: `tests/Feature/Orders/CounterOrderTest.php` (6 pass). Backend already supported it; no backend
  code change. Commit a0b0000 (see Log).
- **T2** [S2] Frontend: show the optional customer field for counter orders and keep its data on
  submit (`admin-order-details-fields.tsx`, `use-admin-order-draft.ts`). Route: inline. Commit 2.
- **T3** [S4] Frontend display: `formatOrderCustomer` precedence (name → "Mesa <code>" → neutral)
  and card/detail/dialog alignment. Route: inline. Commit 2.
- **T4** [S4] Orders e2e extension + docs update (ORDERS_AND_PRICING.md). Route: inline. Commit 3.
  DONE: rewrote `tests/e2e/counter-order.spec.ts` (anonymous counter stays neutral; optional free
  name is kept), updated `tests/e2e/order-context.spec.ts` labels to "Mostrador", updated
  ORDERS_AND_PRICING.md (POS dine_in row, Admin order list precedence). Playwright run deferred (see
  L4).

## Verification

- phpunit `tests/Feature/Orders` (ephemeral container-copy against the isolated `testing` DB):
  271 passed, 2162 assertions, incl. the 6 CounterOrderTest cases.
- PHPStan: no errors. Pint: PASS. tsc `--noEmit`: clean. ESLint + Prettier: clean on all touched
  TS/TSX. Vite production build: success (fresh manifest + 175 assets).
- e2e (`tests/e2e/counter-order.spec.ts`, `order-context.spec.ts`): updated for the new behavior,
  NOT executed here (Playwright needs the worktree served with its own seeded DB and browsers; the
  running container serves the main checkout). See L4.
- Risk: item 3 (order creation + orders list/detail). Backend code unchanged (contract already
  present, now pinned by tests); behavior change is frontend + presentational. No pricing/ledger
  touched, no migration.

## Log

- **L1** Original request: see S1 (verbatim). Context: Order already has nullable `customer_id` and
  `customer_name_snapshot`, exposed by `AdminOrderResource` as `customer {id,name}` / `customer_name`.
  Risk: item 3 (order creation/validation + orders list/detail consumed elsewhere). No push/deploy/
  prod DB writes.
- **L2** Decision D1 taken via owner choice ("Solo snapshot").
- **L4** The Playwright e2e specs were updated for correctness but not executed in this ephemeral
  container-copy environment: the full browser suite needs the worktree served with its own seeded
  test database and installed browsers, and the running dev container serves the main checkout, not
  this worktree. Reported as updated-not-run; backend phpunit and all frontend static checks were run.
- **L3** T1 evidence: the 3 new CounterOrderTest cases passed immediately (GREEN, no RED possible) —
  `StoreAdminOrderRequest`/`ValidatesOrderCheckout` already accept a nullable `customer.name` and a
  validated `customer_id` for `dine_in`, `ResolveOrderCustomer` links an assigned client and keeps a
  free name as snapshot only, and `orders_context_valid` permits customer data on `pos`/`dine_in`.
  The user-visible gap is frontend-only (field hidden + submit forces anonymous).
