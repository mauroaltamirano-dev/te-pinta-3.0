# Product single page (Slice 3)

One admin page per product that shows, in one place, its consumption definition, the recipe(s) that
produce it, real stock of its components, and negative-stock alerts — VIEW + LINKS only, no inline
editing. Owned by Products, composing Inventory read-models through a narrow query seam.

Branch: feat/product-single-page. Worktree: ../tepinta3.0-worktrees/product-single-page. Base main fa10cd6.

## Specs

- **S1** New admin route `GET /admin/settings/products/{product}` (`can:catalog.view`) renders Inertia page
  `admin/products/show`. The products index (`admin/products/index`) links each product row to it. `{product}`
  resolves to an existing non-deleted product, else 404.
- **S2** The page shows the product's consumption definition: the mode and, for a `consume` formula, each
  component with its per-sold-unit quantity (base unit, no trailing zeros), the component inventory item name,
  and the component's current real stock. It links to edit the definition at
  `/admin/inventory/product-consumption/{product}`. It degrades gracefully when the product has no definition
  (missing) or mode `no_inventory` (known-zero), never treating missing as zero.
- **S3** The page shows the recipe(s) that produce this product, i.e. every active recipe version whose output
  inventory item is one of the product's consumption components. Each shows the recipe name linking to
  `recipes/show`, the output item with its current stock, and each ingredient with its current stock (reusing
  Slice 1's stock display). It degrades gracefully when no such recipe exists.
- **S4** Real stock of each component and of each recipe item is shown in the item's base unit with no trailing
  zeros, reusing `editableDecimal`/`formatInventoryQuantity` from `features/inventory/presentation.ts`.
- **S5** Negative-stock ALERTS: the page warns when a component balance is already negative, or when selling one
  more unit would drive a component negative (sales-stock capacity is 0 for a `consume` product). The sales-stock
  capacity reuses `Inventory/Queries/SalesStockQuery.php` (MIN over components of
  `floor(max(balance,0)/base_quantity)`) — the formula is NOT reimplemented. Each alert is clear (Spanish) and
  links to where to fix it: the component's inventory item (`/admin/inventory?search=`) and stock adjustments
  (`/admin/inventory/adjustments`).
- **S6** Read-only composition: no write path, no schema change, no ledger. Products does NOT touch Inventory
  tables/models directly; it reads through one narrow Inventory read-model query (`ProductInventoryOverview`) and
  the reused `SalesStockQuery`. The read-model seam is documented in ARCHITECTURE.md and INVENTORY.md.

## Tasks

- **T1** (S5,S6) `SalesStockQuery`: add a single-product capacity method that reuses the exact same kind/units
  SQL expression as `execute()` (shared fragment, no formula drift) but ignores `is_available` so the detail page
  works for any product. Route: inline. Commit: with T2.
- **T2** (S2,S3,S4,S5,S6) New Inventory read-model query `ProductInventoryOverview` returning the product
  consumption, producing recipes, component/recipe stock balances, sales-stock capacity (via T1) and derived
  alerts. Route: inline. Commit: `feat(inventory): product inventory overview read model`.
- **T3** (S1) Products `ProductDetailController@show` + route + index row link; renders `admin/products/show` from
  the T2 query. Commit: `feat(products): product single page route and controller`.
- **T4** (S1-S5) Inertia page `resources/js/pages/admin/products/show.tsx` composing consumption, recipes, stock
  and alerts with the inventory presentation helpers. Commit: `feat(products): product single page view`.
- **T5** Docs (INVENTORY.md read-model seam, ARCHITECTURE.md cross-module read) + run checks. Commit: with T4
  or its own slice.

## Status

All tasks implemented and verified. Commits on feat/product-single-page:
- `b61a779` feat(inventory): product inventory overview read model (T1, T2) — SalesStockQuery seam, ProductInventoryOverview, INVENTORY.md, odd doc.
- `d01658a` feat(products): product single page (view + links) (T3, T4, T5) — controller, route, show.tsx, index row link, ProductSinglePageTest, ARCHITECTURE.md.

Slice boundary: the two commits total ~871 authored lines, but ~430 of those are this feature document (verbatim L1). Source diff is small and read-only. If published as PRs, the natural split is commit 1 (Inventory read model) then commit 2 (Products page) as a chained/stacked pair.

## Log

- **L2** (verification evidence): RED observed first (8 tests 405 — no GET route), then GREEN. Ran via the ephemeral container-copy path (worktree copied into the running `tepinta30-laravel.test-1`, physical vendor copy + `composer dump-autoload`, ephemeral `psp_testing` DB in `tepinta30-pgsql-dev-1`, dropped + removed after): phpunit `tests/Feature/Products/ProductSinglePageTest.php` 8 passed (113 assertions); regression `tests/Feature/Inventory/SalesStockTest.php` 3 passed (no formula drift); phpstan clean on changed PHP; pint --test clean; frontend `tsc --noEmit` clean, eslint clean, prettier --check clean; vite build succeeded (manifest includes show.tsx). Not run: full `make check`/`make e2e` suite and a dedicated e2e spec for the new page (none added for a VIEW+LINKS v1). Risk: none (read-only composition across Products<->Inventory; no write path, no schema, no ledger; alert capacity reuses SalesStockQuery via a shared SQL fragment).
- **L1** (user request, verbatim):
  You are implementing Slice 3 (single product page: consumption + recipe + real stock + alerts in one place,
  VIEW + links v1) of the Te Pinta 3.0 admin. Worktree: this directory (../tepinta3.0-worktrees/product-single-page),
  branch feat/product-single-page, based on main (fa10cd6, already has half-pizza + Slice 1 + Slice 2). Reply to me
  in Spanish (Rioplatense). Read AGENTS.md, docs/INDEX.md, docs/INVENTORY.md, docs/ARCHITECTURE.md (module
  boundaries) and docs/DESIGN_SYSTEM.md before writing code.
  Rules: No push, no deploy, no production DB writes. Work only on this branch in this worktree. Code/artifacts in
  English; UI copy Spanish. Conventional Commits, no AI attribution lines. Large task: create
  odd/tasks/product-single-page.md and its Specs/Tasks/Log (my request verbatim as L1) before the first source
  write, keep a todo list, commit in reviewable slices. Frontend is Inertia + React (.tsx). Backend is the source
  of truth. Scope v1 (agreed): VIEW + LINKS. No inline editing of consumption/recipe/stock — link out to the
  existing edit flows. Inline editing is a later slice.
  Goal: One page per product that shows, in one place: 1. The product's consumption definition (mode + components
  with quantities per sold unit), with a link to edit it (/admin/inventory/product-consumption/{product}). 2. The
  recipe(s) that produce this product (if any), with current stock of the output and each ingredient, linking to
  the recipe (recipes/show). Reuse Slice 1's stock display. 3. Real stock of the product itself and of each
  consumption component (in base unit, no trailing zeros — reuse editableDecimal/formatInventoryQuantity from
  features/inventory/presentation.ts). 4. Negative-stock ALERTS: warn when a component balance is already negative
  or when sales/production would drive stock negative. REUSE app/Modules/Inventory/Queries/SalesStockQuery.php for
  the sales-stock computation (MIN over components of floor(max(balance,0)/base_quantity)); do not reimplement the
  formula. Make the alert clear and link to where to fix it (adjustments / the component's inventory item).
  Architecture: The page is product-centric -> owned by Products, composing Inventory READ-MODELS. Products must
  NOT depend on Inventory internals: read through Inventory query/read-model classes (SalesStockQuery, the
  consumption read model, recipe read model), not by new direct coupling. If a clean read-model seam is missing,
  add a narrow Inventory query and call it; keep the boundary in ARCHITECTURE.md. New route under Products admin,
  e.g. GET /admin/settings/products/{product} -> a show method (ProductManagementController or a new
  ProductDetailController) returning an Inertia page resources/js/pages/admin/products/show.tsx. Link to it from
  the products index rows. Reuse Slice 1's inventoryItemHref and the searchable/link helpers; reuse Slice 2's
  category data where useful.
  Risk: Read-only composition across Products<->Inventory; no schema, no writes, no ledger. Expected Risk: none,
  but confirm you added no write path and the alert reuses SalesStockQuery (no formula drift). If you find you need
  a schema change or a write, STOP and report — that is a different slice.
  Verification: Test-first for the backend read model/alert (RED first): a product with a negative-balance
  component shows the alert; a well-stocked product does not; the page exposes consumption, recipe and stock for a
  product that has them, and degrades gracefully for a product missing a definition or recipe. Assert through the
  controller/read-model, not internal storage. Run focused phpunit + phpstan + pint via the ephemeral
  container-copy path (copy worktree into the test container, ephemeral *_testing DB in the test pg, drop + rm when
  done). Frontend: tsc, eslint, prettier. Run the e2e that covers the new page if you add one. Update
  docs/INVENTORY.md and/or a Products doc + docs/ARCHITECTURE.md if you add a read-model seam. Report every check
  run and every one skipped and why. When done, DON'T push — the orchestrator handles push/PR/deploy.
