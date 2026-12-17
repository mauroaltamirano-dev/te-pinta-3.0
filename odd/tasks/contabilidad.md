# Contabilidad (accounting reports + operational close)

New unified "Contabilidad" section that consolidates sales, purchases, costs and profit per
product — today scattered across Gestión (Management ledger) and Inventario (costing) — plus an
operational close. Read-only reporting first (9a); per-product deep reports (9b); operational close
(9c, high risk) later.

## Specs

- **S1** New top-level "Contabilidad" section/page in the admin, separate from Gestión and
  Inventario, that gathers the accounting numbers in one place ("Podemos trasladar todo eso a una
  nueva page que sea Contabilidad y tener todo allí en vez de repartido en Gestión e Inventario").
- **S2** Ventas por producto: a complete per-product sales listing and which products sell more/less
  ("ver los productos que se vendieron... un listado completo de ventas de cada producto",
  "saber qué se vende, qué no, qué sale más, qué sale menos"). Source: order snapshots (Dashboard's
  snapshot model). Reuse the snapshot unit logic; do not recompute from current catalog.
- **S3** Compras por producto: per-item purchase listing with times, quantity, unit and weight
  ("listado de compras de un mismo producto, veces cantidad, unidad, peso, etc"). Source:
  Management `purchase_lines` (item_name, quantity, base_quantity, base_unit_code, price). Which
  items we buy more of ("qué nos compran más", "en qué gastamos").
- **S4** Costos y ganancias por producto ("los costos, ganancias... qué nos cuesta más, qué nos
  cuesta menos"). Profit = sales (snapshots) − COGS (order consumption / costing). Must be labelled
  as a DERIVED ANALYTICAL report, not formal accounting: FINANCE.md states historical COGS and
  costing estimates are "not financial facts", and "profitability or accounting reports" are "Not
  implemented" today.
- **S5** Días fuertes/débiles y patrones ("qué días son fuertes, débiles, patrones"). Time-series
  over the period; reuse/extend the Dashboard `evolution` bucketing.
- **S6** Clear separation of truth: ventas (order snapshots) vs caja/ingresos (Management ledger)
  are different and can legitimately differ (FINANCE.md: "Dashboard sales are order-based, not
  ledger-based"); the page must label each so they are never conflated.
- **S7 (9c, high risk)** Cierre operario: a PERIOD CUT that keeps all history. Freeze through a
  date and start a new accounting period with opening balances carried forward; totals "arrancan de
  cero" from the cut, but nothing is deleted (the ledger is immutable; reuse `opening` transactions
  and period opening/closing sums). Decided semantics: period cut that keeps history (not a wipe,
  not an archive-and-hide).

## Tasks

- **T9a** S1-S6 — read-only Contabilidad reporting page composing existing read-models (Orders
  snapshots, Management purchase_lines, Inventory costing). New section + read-models/queries + UI.
  Route: 9a. **Done** (see L5).
  - Commits (`feat/accounting-reports`): `f4b26b0` dashboard sales read model + shared
    SnapshotProductUnits/BuildSalesEvolution (S2); `e8bf601` Management purchase report (S3);
    `3c2a0af` Inventory historical COGS report (S4); `04bd70c` Accounting composition + route +
    controller test (S1/S4/S5/S6); `65b96ae` Contabilidad page + nav + docs (S1/S5/S6).
  - S7/cierre operario NOT in this slice (T9c).
- **T9b** S2-S4 — per-product drill-down (one product: its sales history, its purchase history,
  its cost/profit over time), reachable from 9a and ideally linked from the single product page
  (Slice 3). Route: 9b (after 9a). **Done** (see L6).
  - Commits (`feat/accounting-product-drilldown`): `1cf61dc` share sales-evolution bucketing +
    per-product series (S2/S5); `b5b3c2a` scope purchase/COGS read models per product (S3/S4);
    `5155bb8` Accounting per-product composition + controller + route + test (S2-S4); `2d5e6e7`
    drill-down page + cross-links (9a rows + product single page).
  - S7/cierre operario NOT in this slice (T9c).
- **T9c** S7 — operational close (period cut). High risk (financial, touches the ledger period
  model). Design-first with explicit user approval before code. Route: 9c (after 9a/9b).

## Log

- **L6** T9b delivered read-only. New route `GET /admin/accounting/products/{product}`
  (`finance.view`, Inertia `admin/accounting/product`). `Accounting\Queries\BuildProductAccountingReport`
  composes, per period and per product: sales over time (units + revenue, via new
  `Dashboard\Queries\BuildProductSalesEvolution` reusing the extracted `SalesEvolutionBuckets`
  bucketing — no duplicated unit/revenue formula), the purchases of the product's
  consumption-component items (product→items mapping via `Inventory\Queries\ProductInventoryOverview`;
  `BuildProductPurchaseReport` gained optional item-id scoping), and historical COGS + derived profit
  (`BuildProductCogsReport` gained optional product scoping). Ventas (snapshots) stay labelled distinct
  from caja (ledger, not per product); COGS stays labelled derived analytical, not a financial fact;
  the item mapping is named explicitly on the page. Linked from each 9a row and from the product
  single page (gated on `finance.view`). Risk: none (read-only cross-module composition; no writes,
  schema or ledger). Verification (ephemeral throwaway postgres, no project secret touched): new
  `ProductAccountingPageTest` (3 tests) green; regression green — `tests/Feature/Accounting`,
  `tests/Feature/Dashboard` (incl. `OperationalDashboardTest` fixed query counts + exact shapes after
  the bucketing extraction), `ProductSinglePageTest`, `ProductPurchaseReportTest`, `ProductCogsReportTest`
  (29 passed / 357 assertions); phpstan OK; pint OK; tsc OK; eslint OK; prettier OK; `vite build` OK;
  node `admin-navigation` + `management-navigation` OK. Pre-existing unrelated failure (not introduced
  here): node `presentation-sources` "money formatted by lib/format.ts only" flags
  `features/products/components/dozen-price.tsx` (commit `005499f`), which this slice does not touch.
  Not pushed — push/PR/deploy left to the user.

- **L5** T9a delivered read-only (5 reviewable commits above). Verification (all green) via an
  ephemeral throwaway postgres container (no project secret touched): phpunit 18 passed / 217
  assertions — the 4 new read-model/controller tests plus `OperationalDashboardTest` regression
  (fixed query count 7 and exact dashboard shapes unchanged after the shared-logic extraction);
  phpstan OK; pint OK; tsc OK; eslint OK; prettier OK; `vite build` OK; node nav tests
  (`admin-navigation`, `management-navigation`) pass. Risk: none (read-only cross-module
  composition; no writes, schema or ledger). Not pushed — push/PR/deploy left to the user.
- **L1** User request (verbatim): "Luego deberíamos añadir un cierre operario, para así poder un día
  cortar todas las operaciones hasta el momento y arrancar de cero con la contabilidad, quiero que
  revisemos bien todo lo que es contabilidad porque vamos a necesitarlo ymucho, ver los productos
  que se vendiero, qué días se vendió más o menos, un listado completo de ventas de cada productos,
  listado de compras de un mismo producto, veces cantidad, unidad, peso, etc. Podemos trasladar todo
  eso a una nueva page que sea Contabildiad y tener todo allí en vez de repartido en Gestión e
  INventario, pero necsitamso llevar los números, los costos, ganancias y también contables de los
  productos que vendemos para saber que se vende, que no, que sale más, que sale menos, que nos
  cuesta más, que nos cuesta menos, en qué gastamos o qué nos compran más, qué días son fuertes,
  débiles, patrones, etc etc"
- **L2** Decisions: (1) phase it — read-only reporting first (9a), operational close later (9c);
  (2) cierre operario = period cut that KEEPS history (opening carry-forward on the immutable
  ledger), not a data wipe and not archive-and-hide.
- **L4** T9a decisions (user-confirmed + orchestrator): (a) gate `can:finance.view` (accountant/manager/owner already have it; no role-model change); (b) new top-level nav group "Contabilidad" → `/admin/accounting`; (c) seam = new `Accounting` module hosts the controller/page and a composition read-model; the per-data queries live in their OWNING modules (Dashboard sales, Management purchases, Inventory COGS) and are called read-only by Accounting (one-directional read-model dependency, like Products→Inventory `ProductInventoryOverview`); (d) COGS source = historical frozen `order_inventory_consumption_components.allocated_cost` per `product_id` (header `effective_date`), excluding reversed consumptions — NOT the "today" costing estimate; (e) S2 revenue: direct `order_items.line_total` per `product_id`; combined-dozen parent `line_total` split across its composition parts by integer ratio of part quantity (remainder to last, via `DecimalMath::allocateIntegerByRatios`), labelled; (f) S6: ventas (snapshots, sum of line_totals) vs caja/ingresos (Management ledger `BuildManagementFinancialSummary.period_income`) shown as distinct labelled numbers. All strictly read-only; no writes/schema/ledger.
- **L3** Map (orchestrator, read-only): exists today — Management ledger + `purchase_lines` per item;
  Dashboard `BuildOperationalDashboard` (top_products, evolution, sales vs collected);
  Inventory `BuildProductUnitEconomics` + costing/COGS. Gap: no unified profitability/accounting
  report (FINANCE.md "Not implemented"). Analytics module is a thin seam (`AnalyticsReader` contract).
