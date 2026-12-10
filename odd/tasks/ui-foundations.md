# UI foundations (Slice 1) — inventory/products admin

Owner: parent session. Branch: `feat/ui-foundations`. Scope: UI/presentation + read-model
reads only. No schema, no ledger writes, no push/deploy. If a schema or stock-ledger change
is required, STOP and report (belongs to Slice 4).

## Specs

- **S1 — Shared searchable select.** "Build ONE shared searchable+grouped select component
  (group by inventory category), each option showing current stock in the item's base unit.
  Reuse it in every insumo picker above. Follow docs/DESIGN_SYSTEM.md tokens/primitives;
  keyboard-accessible." Insumo pickers get the grouped+stock variant; long category/recipe
  selects become simple searchable (no group/stock); short selects (kind, unit) are left as-is.
  (Scope decided with user, see L2.)
  - Grouped+stock insumo pickers: `recipe-form.tsx` ingredients + output item;
    `product-consumption.tsx` components; `adjustments/form.tsx` item.
  - Simple searchable: `production/create.tsx` recipe-version select; `item-dialog.tsx`
    category select; `product-form-dialog.tsx` category + subcategory selects.
  - Current stock is NOT in these payloads today; read models must expose per-item current
    stock in base unit (SUM of movements) — a read, not a schema/ledger change.
- **S2 — No trailing zeros.** "No trailing zeros on quantities (60.000000 -> 60 g)." Helpers
  already exist in `presentation.ts` (`formatDecimalQuantity`, `editableDecimal`,
  `formatInventoryQuantity`): "Do NOT reinvent them. Find every call site in inventory/products
  pages still rendering raw decimals and route it through the right helper. Add tests to
  presentation.test.mjs for any new edge cases only."
- **S3 — Clickable links.** "Extend ... page-links ... so a consumption/recipe row links to the
  underlying insumo's inventory item page, and the product consumption page links to its recipe
  and back. Use existing Ziggy/route helpers." (`page-links.tsx` is actually pagination; real
  cross-entity links live in the row/detail renderers — see L3.)
- **S4 — Recipe pages show current stock.** "On recipe detail/list, display current stock next
  to the output item and each ingredient. The controller under app/Modules/Inventory likely
  already loads items; extend the read model only if the stock figure is not already available."
- **S5 — Recipe cost "costo conocido" fix.** "BuildRecipeCurrentCost.php ... yields unknown cost
  when an input (e.g. Tapa) has no cost loaded. Make the UI clearly distinguish 'costo conocido'
  from 'costo desconocido (falta cargar costo de X)' instead of showing a misleading number. Do
  not fabricate a cost; surface which input is missing."
- **S6 — Cross-cutting.** Code/artifacts in English; UI copy in Spanish (match existing screens).
  Backend stays source of truth for prices/validation. Conventional Commits, no AI attribution.
  Commit in reviewable slices (~400 lines), tests + docs alongside behavior. Update
  docs/INVENTORY.md when behavior/UI rules change. Close every change with a Risk line.

## Tasks

- T1 (S1) — Build `components/shared/searchable-select.tsx` (grouped+stock + simple variants),
  keyboard-accessible, design tokens. Route: inline. Commit: `feat(inventory): add searchable select primitive`.
- T2 (S1,S4) — Expose per-item current stock (base unit) in Recipe, ProductConsumption,
  Adjustment read models/controllers. Route: inline. Commit: `feat(inventory): expose current stock in item read models`.
- T3 (S1) — Wire the 3 insumo pickers to grouped+stock variant. Commit: `feat(inventory): use searchable insumo select in pickers`.
- T4 (S1) — Wire simple searchable to production recipe + item-dialog/product-form category selects. Commit: `feat(inventory): make long category and recipe selects searchable`.
- T5 (S2) — Route raw-decimal call sites through helpers; add only new edge-case tests. Commit: `fix(inventory): drop trailing zeros on rendered quantities`.
- T6 (S3) — Add cross-entity links (consumption/recipe row → item page; consumption ↔ recipe). Commit: `feat(inventory): link products, consumption, recipes and items`.
- T7 (S4) — Render current stock next to output item and each ingredient on recipe detail/list. Commit: `feat(inventory): show current stock on recipe pages`.
- T8 (S5) — UI distinguishes costo conocido vs desconocido, naming the missing input. Commit: `fix(inventory): surface missing input cost in recipe estimate`.
- T9 (S6) — Update docs/INVENTORY.md; run make check + focused tests; report skipped checks. Commit: `docs(inventory): record UI foundations behavior`.

## Log

- L1 (user request, verbatim):

  You are implementing Slice 1 (UI foundations) of the Te Pinta 3.0 inventory/products admin.
  Repo root is your worktree. Reply to me in Spanish (Rioplatense). Read AGENTS.md, docs/INDEX.md,
  docs/INVENTORY.md and docs/DESIGN_SYSTEM.md before writing code.

  ## Rules
  - No push, no deploy, no production DB writes. Work only on this branch in this worktree.
  - Code and artifacts in English; UI copy in Spanish (match existing screens).
  - This is a large task: create odd/tasks/ui-foundations.md (Specs S#, Tasks, Log with my
    request verbatim as L1) before the first source write, and keep a todo list.
  - Conventional Commits, no AI attribution lines. Commit in reviewable slices (~400 lines),
    tests + docs alongside behavior. Update docs/INVENTORY.md when behavior/UI rules change.
  - Frontend is Inertia + React (.tsx). Keep backend as source of truth for prices/validation.

  ## Goal
  Make the inventory/products admin usable. Five concerns:

  1. Searchable, grouped insumo selects with current stock.
     - Today they are native <select> in: resources/js/features/inventory/recipes/recipe-form.tsx,
       resources/js/pages/admin/inventory/product-consumption.tsx,
       resources/js/pages/admin/inventory/production/create.tsx,
       resources/js/features/inventory/adjustments/form.tsx,
       resources/js/features/inventory/components/item-dialog.tsx,
       resources/js/features/products/components/product-form-dialog.tsx.
     - Build ONE shared searchable+grouped select component (group by inventory category),
       each option showing current stock in the item's base unit. Reuse it in every insumo picker
       above. Follow docs/DESIGN_SYSTEM.md tokens/primitives; keyboard-accessible.

  2. No trailing zeros on quantities (60.000000 -> 60 g).
     - Helpers already exist in resources/js/features/inventory/presentation.ts
       (formatDecimalQuantity, editableDecimal, formatInventoryQuantity). Do NOT reinvent them.
       Find every call site in inventory/products pages still rendering raw decimals and route it
       through the right helper. Add tests to presentation.test.mjs for any new edge cases only.

  3. Clickable links between product <-> consumption definition <-> recipe <-> insumo item.
     - Extend resources/js/features/inventory/recipes/page-links.tsx (and equivalents) so a
       consumption/recipe row links to the underlying insumo's inventory item page, and the product
       consumption page links to its recipe and back. Use existing Ziggy/route helpers.

  4. Recipe pages show current stock of the produced item and of each input.
     - On recipe detail/list, display current stock next to the output item and each ingredient.
       The controller under app/Modules/Inventory likely already loads items; extend the read model
       only if the stock figure is not already available.

  5. Recipe cost "costo conocido" fix (folded in from Slice 5).
     - BuildRecipeCurrentCost.php (app/Modules/Inventory/Queries/) yields unknown cost when an input
       (e.g. Tapa) has no cost loaded. Make the UI clearly distinguish "costo conocido" from
       "costo desconocido (falta cargar costo de X)" instead of showing a misleading number.
       Do not fabricate a cost; surface which input is missing.

  ## Risk
  UI/presentation only; no schema or ledger changes expected. Each change: close with a Risk line.
  If you find you must change the consumption/recipe schema or the stock ledger, STOP and report —
  that belongs to Slice 4, not here.

  ## Verification
  - make check for lint/types/unit; add focused tests for presentation + any read-model change.
  - e2e runs as root in a container against tepinta-print-e2e-pg (there is no pgsql host); run the
    affected specs only if you touched flows they cover, and report what you could not run.
  - Report every check you ran and every one you skipped and why.

- L2 (scope decision): Of the six native selects, only three are real insumo pickers
  (recipe-form ingredients+output, product-consumption components, adjustments item). User chose:
  insumo pickers get grouped+stock; long category/recipe selects become simple searchable
  (no group/stock); short selects (kind, unit) left untouched.
- L3 (discovery): `recipes/page-links.tsx` is the pagination component, not a cross-entity link
  helper. Concern 3 links must be added where recipe/consumption rows and details render.
- L4 (discovery): Per-item current stock is absent from the recipe/consumption/adjustment item
  payloads today (`current_stock` appears only in the adjustment preview). S1/S4 require exposing
  it from read models as SUM(inventory_stock_movements.quantity) in the item's base unit.
- L5 (discovery): `BuildRecipeCurrentCost::buildMany` returns `status`
  (complete|unreliable|partial|unknown), per-ingredient `fallback` codes and `inventory_item_id`
  but no item name; S5 needs the missing input's display name surfaced to the UI. Resolved in
  the UI by mapping `current_cost.ingredients[].recipe_ingredient_id` to the version's ingredient
  names, so no backend change was needed for S5.
- L6 (scope boundary, S3): there is no per-item inventory detail route (only `items.update`), so
  item links target the filtered inventory list (`/admin/inventory?search=`). A direct
  recipe↔product-consumption link needs a product–recipe relationship absent from current read
  models; adding it would exceed the stock-only read-model allowance and approach Slice 4, so it
  was left out. The item-page links connect the chain product → consumption → item ← recipe output.
- L7 (verification environment): this worktree has no `vendor/` or `node_modules/`, and the Sail
  container mounts the main clone, so `make check` could not run in place. Frontend verified via
  host Node 24 (`node --test`), and `tsc`/`eslint`/`prettier` through a symlink to the main clone's
  `node_modules` plus its generated Wayfinder `routes`/`actions`.
- L8 (PHP verification, done): ran the focused PHP suite via an ephemeral copy of the worktree
  inside the `tepinta30-laravel.test-1` container (copied source + `vendor` + `.env` + real
  `public/build` manifest), against an ephemeral `uifnd_testing` database on the test Postgres
  `tepinta-print-e2e-pg`; dropped the DB and copy afterward (Playwright's `testing_playwright`
  untouched). Results: InventoryAdminHttpTest + RecipeLifecycleTest 27/27 (incl. the index test
  covering the InventoryStockBalanceQuery SQL-identical refactor), OrderConsumptionRecoveryTest
  18/18 (consumption picker scope), phpstan level 7 on the five changed app files = no errors.
  Discovery: `COALESCE(SUM(quantity), 0)` over zero movements serializes as `'0'` (integer
  literal), not `'0.000000'`; the recipe-detail test asserts `'0'` for the zero-stock output item
  and the UI formats it as "0 g". Pre-existing branch lint debt (quick-order-catalog.tsx) is not
  mine and was left untouched.
  Focused PHP tests added: InventoryAdminHttpTest, RecipeLifecycleTest.

## Commit evidence

- T1 `efa157a` feat: searchable grouped select primitive
- T2 `a8af54c` feat: expose current stock in recipe/consumption/adjustment pickers
- T3 `2197649` feat: use searchable grouped insumo select with stock in pickers
- T4 `62aadd7` feat: make long recipe and category selects searchable
- T5 `9876494` fix: drop trailing zeros on decimal form prefills
- T6 `85588d5` feat: link recipe and consumption rows to the insumo item page
- T7 `24da25f` feat: show current stock of output item and ingredients on recipe detail
- T8 `c039ef8` fix: distinguish known from unknown recipe cost and name the missing input
- T9 docs(inventory): this slice (INVENTORY.md + DESIGN_SYSTEM.md)
