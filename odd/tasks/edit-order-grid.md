# Slice 6d — Category-grouped grid in the order EDIT screen

Branch `feat/edit-order-grid` (base main 76bfe72). Bring the Slice 6a Vender treatment
(group by category, category sort_order, density, subcategory/type filter) to the order
EDIT/CREATE full-form product grid, factoring a shared grouping/presentation helper so the
two grids do not diverge. UI/presentation only; no pricing, order contract or schema change.

## Specs

- S1. User feedback (verbatim): "a la hora de editar un producto [pedido] salen todos los
  productos sueltos, no hay filtros ni categorías ni nada". The order EDIT grid
  (`resources/js/pages/admin/orders/edit.tsx` ->
  `resources/js/features/orders/components/admin-product-selector.tsx`) is a flat list,
  UNLIKE the Vender grid which Slice 6a already grouped by category.
- S2. Group products BY CATEGORY (headers, ordered by `category.sort_order`), with density
  and the subcategory/type filter, so editing an order is as scannable as Vender. Mirror the
  6a treatment from `resources/js/features/orders/components/quick-order-catalog.tsx`.
- S3. REUSE 6a's grouping logic — FACTOR a shared grouping/presentation helper so the two
  grids don't diverge; do not copy-paste.
- S4. Keep the edit grid's existing behavior intact: Cantidad display, +Unidad/+6/+12,
  remove, and the combined-pizza field (`AssortedDozenField` + `PizzaCombinationField`).
- S5. If a shared refactor touches `quick-order-catalog.tsx` (used by Vender/6a), keep its
  behavior identical and say so. Note: `admin-product-selector.tsx` is shared by
  `orders/create.tsx` and `orders/edit.tsx`; both get the grouping.
- S6. Risk: none expected (UI/presentation + wiring to the existing edit draft; no pricing,
  no order contract, no schema). Code/artifacts English, UI copy Spanish.

## Tasks

- T1 (S3) · inline · factor shared grouping hook + presentation components.
- T2 (S2,S4,S5) · inline · rewrite `admin-product-selector.tsx` to grouped grid with tabs
  and subcategory filter, preserving existing card behavior.
- T3 (S3,S5) · inline · refactor `quick-order-catalog.tsx` onto the shared helper, behavior
  identical.
- T4 (S6) · inline · tsc, eslint, prettier; confirm Vender + create + edit render (e2e where
  it covers them). Report checks run/skipped.

## Log

- L2 (verification evidence): new `resources/js/features/orders/use-product-category-grid.ts`
  (grouping/filter/tab-state hook) and `.../components/category-filter.tsx`
  (`CategoryFilterTabs`, `SubcategoryFilterPills`, `CategoryGroupHeading`) factored from 6a;
  `admin-product-selector.tsx` rewritten onto them (grouped grid, preserved card aria-labels
  and "Cantidad: N" text, combined-pizza field kept at top); `quick-order-catalog.tsx`
  refactored onto the same hook/components, markup identical (behavior unchanged). Checks:
  `prettier --check` on all 4 files PASS; `tsc --noEmit` PASS (full frontend, after copying
  gitignored Wayfinder `routes`/`actions`/`wayfinder` modules from sibling checkout since the
  worktree has no `vendor/`); `eslint .` PASS. NOT RUN here: `npm run build` and Playwright
  e2e (`orders.spec.ts` create/edit, `admin-quick-order.spec.ts` Vender) — both need
  `php artisan` with `vendor/` (absent) plus a Laravel runtime env (`.env`, blocked by policy)
  and the `testing_playwright` Postgres DB; orchestrator/CI runs them on push/PR. The existing
  specs depend on the preserved button aria-labels and "Cantidad: N" text, kept intact.
  Risk: none (UI/presentation + wiring only; no pricing, order contract or schema).
- L3 (full stack verification, ran after all): installed `vendor/` (composer
  `--ignore-platform-req=ext-gd`, host PHP lacks gd) and generated Wayfinder; `npm run build`
  production bundle PASS (orders + use-admin-order-draft chunks built, all 3 screens). e2e run
  against the dev Postgres (172.26.0.5) with an ephemeral `testing_playwright` DB (project's
  TestingDatabaseGuard protects dev data): `admin-quick-order.spec.ts` (Vender) + `orders.spec.ts`
  create/edit — all functional tests PASS. Edit-flow subset (chromium): 12 passed, 1 skipped
  (mobile-only), including `orders.spec.ts:233` (selector hides +6/+12 for unit products),
  `:16` (assorted dozen / combined field), `:702` (edit from ticket, backend repricing, keeps
  Order ID), `:798` (cancel edit), `:829` (delivered order edit). The only failure,
  `orders.spec.ts:278` "grilla y lista ... scroll de resultados", is the ORDERS LIST layout
  (`pages/admin/orders/index.tsx` + `order-collection.tsx`), byte-identical to base 76bfe72
  (`git diff 76bfe72 HEAD` on those files is empty) — not touched by this slice; the ~46px
  geometry delta (939.5 vs <=893) is environmental (host outside the canonical Sail viewport),
  pre-existing and unrelated. CI runs the full e2e on the PR.
- L1 (user request, verbatim):
  """
  You are implementing Slice 6d (category-grouped grid in the order EDIT screen) of the Te Pinta 3.0
  admin. Worktree: this directory (../tepinta3.0-worktrees/edit-order-grid), branch feat/edit-order-grid,
  based on main (76bfe72). Reply to me in Spanish (Rioplatense). Read AGENTS.md, docs/INDEX.md,
  docs/ORDERS_AND_PRICING.md and docs/DESIGN_SYSTEM.md before coding.

  ## Rules
  - No push, no deploy, no production DB writes. Create odd/tasks/edit-order-grid.md (Specs + Log with
    the user request verbatim) before the first write; keep a todo list. Code/artifacts English, UI
    copy Spanish. Conventional Commits, no AI attribution.

  ## Problem (user feedback)
  "a la hora de editar un producto [pedido] salen todos los productos sueltos, no hay filtros ni
  categorías ni nada". The order EDIT grid (resources/js/pages/admin/orders/edit.tsx ->
  resources/js/features/orders/components/admin-product-selector.tsx) is a flat list, UNLIKE the Vender
  grid which Slice 6a already grouped by category.

  ## Goal
  Bring the Slice 6a treatment to the edit-order product grid: group products BY CATEGORY (headers,
  category sort_order), density, and the subcategory/type filter, so editing an order is as scannable
  as Vender. The category.sort_order view-model field already exists (added in 6a). REUSE 6a's grouping
  logic from resources/js/features/orders/components/quick-order-catalog.tsx — ideally FACTOR a shared
  grouping/presentation helper so the two grids don't diverge; do not copy-paste. Keep the edit grid's
  existing behavior (Cantidad, +Unidad/+6/+12, remove, the combined-pizza field) intact.

  ## Risk
  UI/presentation + wiring to the existing edit draft. No pricing, no order contract, no schema.
  Expected Risk: none. If a shared refactor touches quick-order-catalog.tsx (used by Vender/6a),
  keep behavior identical and say so.

  ## Verification
  - tsc, eslint, prettier. If an e2e covers the order edit flow, run/extend it. phpunit only if you
    touch backend (you shouldn't). IMPORTANT: if you refactor a shared frontend piece used by other
    screens, confirm those screens still render (tsc + any e2e). Report every check run and skipped and
    why. Don't push — the orchestrator handles push/PR/deploy.
  """
