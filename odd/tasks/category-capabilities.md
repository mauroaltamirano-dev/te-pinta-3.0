# Category capabilities (Slice 2)

Branch `feat/category-capabilities` off main `3855619`. Adds per-category capability flags
(price type, ingredients/description toggles, enabled tags) and a step-by-step product
creation form. Backend stays the source of truth for prices/validation. NO contract changes
in this slice: no new price tier, no new order snapshot `pricing_mode`, no half-recipe
deduction (deep-pizza pricing/consumption is deferred to Slice 4).

## Specs

- **S1** `categories` gains capability columns via an additive, reversible migration:
  `price_type` enum (`simple|empanada|pizza`) NOT NULL default `simple`,
  `ingredients_enabled` boolean, `description_enabled` boolean.
- **S2** Backfill inside the migration (reversible): each existing category's `price_type` is
  derived from the dominant `pricing_family` of its products (`empanada`→`empanada`,
  `unit`→`simple`); an empty category → `simple`. Mixed-family categories are set to their
  dominant family (or `simple`) and **reported** in the migration/command output for later
  manual resolution; **no product changes family**. `ingredients_enabled` /
  `description_enabled` are backfilled to `true` for a category whose products already use
  `public_ingredients` / `description`, preserving exactly what is visible today.
- **S3** `ProductPricingFamily` gains the case `Pizza = 'pizza'` as a form capability/label
  only; `unit` is NOT renamed; no pricing behavior changes. Category `pizza` reuses the
  existing half linking (`pizza_whole_product_id` + `combined_pizza`).
- **S4** New pivot `category_tag(restaurant_id, category_id, tag_id)` with `restaurant_id`
  from the session setting, FKs, unique `(category_id, tag_id)` and an index. Tags stay global
  entities; the pivot only gates which tags are available to a category's products. Inline tag
  creation is preserved.
- **S5** Only the tags a category enables appear on and can be assigned to its products
  (frontend form + backend request validation reject a tag not enabled by the product's
  category).
- **S6** Category create/edit form: checkboxes for enabled tags (creatable inline), an
  ingredients toggle, a description toggle, and a `price_type` selector. Subcategories remain
  always available and creatable inline.
- **S7** Product creation is step by step: pick the category first (inline create if needed),
  then the form shows only the fields/tags that category enables. The "price per unit" form
  stops being pizza-centric: `simple` is the default; `empanada` and `pizza` are opt-in per
  category.
- **S8** Existing products are preserved: current `empanada`/`unit` pricing and existing order
  snapshots are unchanged. A differential test proves existing `empanada`/`unit` products
  price exactly as before.
- **S9** `categories.price_type` governs the form and restricts NEW products; existing
  products keep their stored `pricing_family` even if it mismatches a backfilled `price_type`.
  `products.pricing_family` stays the source of truth for pricing; zero snapshot recomputation.

## Tasks

- **T1** (S1, S2, S9) Migration: add `price_type`, `ingredients_enabled`, `description_enabled`
  to `categories` with backfill + mixed-category report; `Category` model casts/fillable.
  Route: test-first (RED). Commit: `feat(products): add category capability columns`.
- **T2** (S3) Add `ProductPricingFamily::Pizza`; keep `unit`; adjust resources/defaults only.
  Route: test-first. Commit: `feat(products): add pizza pricing family capability`.
- **T3** (S4, S5) `category_tag` pivot migration + `Category`/`Tag` relations + per-category tag
  scoping in Store/UpdateProductRequest. Route: test-first (RED on tag-scope rejection).
  Commit: `feat(products): scope enabled tags per category`.
- **T4** (S6) Category form backend (Store/UpdateCategoryRequest, CreateCategory/UpdateCategory)
  + `category-manager-dialog.tsx`: price type, toggles, enabled-tag checkboxes (inline create),
  subcategories inline. Commit: `feat(products): category capability form`.
- **T5** (S7) Step-by-step product form (`product-form-dialog.tsx`) + Store/UpdateProductRequest
  + ProductData: category first, fields/tags gated by category, non-pizza-centric price.
  Commit: `feat(products): step-by-step product creation`.
- **T6** (S8) Differential test proving existing empanada/unit products price/render identically;
  update docs (DATABASE.md, ORDERS_AND_PRICING.md, INDEX if needed). Commit:
  `test(products): differential pricing + docs for category capabilities`.

## Log

- **L1** (user, original request, verbatim):

  > You are implementing Slice 2 (category capability flags + step-by-step product creation) of the
  > Te Pinta 3.0 admin. Worktree: this directory (../tepinta3.0-worktrees/category-capabilities),
  > branch feat/category-capabilities, based on main (3855619). Reply to me in Spanish (Rioplatense).
  > Read AGENTS.md, docs/INDEX.md, docs/ORDERS_AND_PRICING.md, docs/DATABASE.md, docs/INVENTORY.md and
  > docs/DESIGN_SYSTEM.md before writing code.
  >
  > ## Rules
  > - No push, no deploy, no production DB writes. Work only on this branch in this worktree.
  > - Code/artifacts in English; UI copy Spanish. Conventional Commits, no AI attribution lines.
  > - Large task: create odd/tasks/category-capabilities.md (Specs S#, Tasks, Log with my request
  >   verbatim as L1) before the first source write, keep a todo list, commit in reviewable slices
  >   (~400 lines) with tests + docs alongside behavior.
  > - Frontend is Inertia + React (.tsx). Backend stays source of truth for prices/validation.
  >
  > ## IMPORTANT — high-risk gate (schema)
  > This slice changes the `categories` schema and touches the pricing family contract -> HIGH RISK
  > (migration + contract others consume). Do this FIRST and STOP for my approval before any migration:
  > 1. Explore the current model: app/Modules/Products/Models/Category.php,
  >    ProductSubcategory.php, Product.php; app/Modules/Products/Enums/ProductPricingFamily.php
  >    (today: empanada, unit); the tags implementation (TagManagementController.php and its model/
  >    migration); StoreProductRequest/UpdateProductRequest; CreateProduct/UpdateProduct;
  >    the product creation form (resources/js/features/products/components/product-form-dialog.tsx);
  >    and the pizza-centric "price per unit" form.
  > 2. Propose a data model for category capabilities and report it to me (do NOT migrate yet):
  >    - which tags a category enables (and tags creatable inline),
  >    - ingredients toggle, description toggle,
  >    - price type per category: `simple` (unit price, DEFAULT), `empanada` (unit/half/dozen),
  >      `pizza` (half + whole, where the half shows and deducts half the ingredients — reuses the
  >      half-pizza consumption model already on main).
  >    Say whether these go as columns on `categories`, a pivot for enabled tags, and how the new
  >    `pizza` ProductPricingFamily relates to the category price type. Flag any backfill for existing
  >    categories/products and any impact on ORDERS_AND_PRICING (fixed dozen engine, snapshots).
  >    Then WAIT for my go-ahead.
  >
  > ## Goal (after schema approval)
  > - Category create/edit form: checkboxes for enabled tags (creatable inline), ingredients toggle,
  >   description toggle, price type (simple default / empanada / pizza). Subcategories always
  >   available and creatable inline.
  > - Only the tags a category enables appear on its products.
  > - Product creation becomes step by step: pick category first (inline create if needed), then the
  >   form shows only the fields/tags that category enables. The current "price per unit" form must
  >   stop being pizza-centric: `simple` is the default; empanada and pizza are opt-in per category.
  > - Preserve existing products: don't break current empanada/unit pricing or existing snapshots.
  >
  > ## Risk
  > Schema + pricing contract -> Risk: item 1 (migration) and item 3 (contract). Treat as high:
  > reversible migration, backfill plan, and tests proving existing products/orders still price and
  > render as before. No ledger changes here (finished-unit stock is Slice 4).
  >
  > ## Verification
  > - Test-first for backend rules (RED first): category capability persistence, tag-per-category
  >   scoping, price-type behavior, and a differential test that existing empanada/unit products price
  >   exactly as before. Run focused phpunit + phpstan + pint via the ephemeral container-copy path
  >   (copy worktree into the test container, ephemeral *_testing DB in the test pg, drop + rm when
  >   done). Frontend: tsc, eslint, prettier.
  > - Report every check run and every one skipped and why. make e2e only if you touch a flow a spec
  >   covers.

- **L3** (evidence) T1 shipped in commit `888cc43` (feat(products): add category capability
  columns): migration `2026_12_10_000000_add_category_capabilities`, `CategoryPriceType` enum,
  `CategoryCapabilityBackfill`, `Category` casts, and the `ProductPricingFamily::Pizza` case
  (folds T2's enum work). Tests: `tests/Feature/Products/CategoryCapabilityDatabaseTest.php`
  (5 tests, 18 assertions, green). Pint + PHPStan clean. T2 now only covers resource/form
  wiring, which lives in T4/T5.

- **L4** (decision) T3: `category_tag.tag_id` FK is `on delete cascade` (an enablement is
  configuration, not history, so deleting a tag drops its enablements); `category_id` is cascade
  too. Tag scoping is an intentional contract change: two existing `ProductManagementTest` cases
  that assigned a tag without enabling it on the category were updated to enable it first (no
  coverage weakened). The two `ViteManifestNotFoundException` failures seen mid-task were purely
  environmental (worktree had no `public/build`); resolved by running `npm run build` once.

- **L5** (evidence) T4: category capability form. Backend — `CategoryData`, Store/Update
  category requests (price_type, toggles, enabled_tags optional with simple/true/false defaults),
  `CreateCategory`/`UpdateCategory` sync `enabledTags`, index controller serializes capabilities
  + `enabled_tag_ids`. Frontend — `category-manager-dialog.tsx` gains a price-type selector, the
  ingredients/description toggles, enabled-tag checkboxes and inline tag creation; `types.ts`
  widened. Tests: `CategoryCapabilityFormTest` (4 tests, 19 assertions, green). pint + phpstan +
  tsc + prettier clean; my changed JS lints clean. Two pre-existing React-Compiler lint errors in
  `pages/admin/products/index.tsx:52,57` predate this branch (confirmed by linting HEAD) and are
  out of scope. A one-line `pricing_family` type widening in `product-form-dialog.tsx` was needed
  for the build; the full step-by-step form is T5.

- **L6** (evidence) T5: step-by-step product form (frontend only; backend pricing unchanged).
  Delegation to a worker was attempted but failed (provider quota), so implemented inline.
  `utils.ts` adds `pricingFamilyForCategory` (simple->unit, empanada->empanada, pizza->unit).
  `product-form-dialog.tsx`: family is derived from the selected category (manual "Tipo de
  precio" selector removed); the half-pizza linking shows for pizza-type categories or an existing
  link; description/long-description gated on `description_enabled`, ingredients on
  `ingredients_enabled`; tags limited to the category's `enabled_tag_ids`; new products reveal the
  rest only after a category is chosen, with an optional `onManageCategories` button. Default
  family is `unit` (simple), never empanada. tsc + eslint (changed files) + prettier + build
  clean; PHP Products suite green (694 assertions).

- **L7** (evidence) T6: differential/regression test
  `tests/Feature/Orders/CategoryCapabilityPricingRegressionTest.php` proves an empanada product in
  a `simple`-price-type category and a unit product in an `empanada`-price-type category quote
  exactly as before (category `price_type` never re-prices). Docs updated: DATABASE.md (§Category
  capabilities) and ORDERS_AND_PRICING.md (pricing-families note). Final suite: Products + fixed/
  combined dozen pricing + regression green (899 assertions). pint + phpstan clean. Known: two
  pre-existing React-Compiler lint errors in `pages/admin/products/index.tsx:52,57` remain
  out of scope.

- **L8** (evidence) e2e `tests/e2e/category-subcategories.spec.ts` (covers the category manager
  dialog and the product editor, both touched here): 10/10 green across desktop + mobile
  (`testing_playwright` DB, port 8099). Ephemeral test DBs dropped afterwards. All ODD tasks done.

- **L2** (user, go-ahead): approved the proposed data model with one scope cut — deep pizza is
  deferred to Slice 4. Slice 2 introduces NO contract changes (no `half` tier, no new
  `pricing_mode`, no half-recipe deduction). Decisions: (1) `pricing_family` stays per product;
  `price_type` governs the form and restricts NEW products only; (2) half consumption reuses the
  existing separate half-recipe model; (3) category `pizza` reuses the existing
  `pizza_whole_product_id` + `combined_pizza` linking, leaving the `order_items` check untouched.
