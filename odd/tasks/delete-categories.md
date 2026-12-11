# Slice 2c — Delete empty categories

Branch `feat/delete-categories` (worktree `delete-categories`), based on `main` (6247758).
Goal: let staff DELETE a product category (SOFT delete, recoverable) so it disappears everywhere,
but ONLY when it has no products; cascade soft-delete its subcategories. Distinct from the Slice 2b
"Quitar" (deactivate / `is_active=false`) action, which stays unchanged.

Risk: item 1 (deletes data; mitigated — soft delete is recoverable) + item 3 (new destructive route,
additive contract). MEDIUM. No pricing, ledger, or product rows touched. Empty-only guard is the
safety boundary.

## Specs

- **S1** New route `DELETE /admin/settings/categories/{category}` → `CategoryManagementController@destroy`,
  middleware `can:catalog.manage`, name `admin.product-categories.destroy`. Soft-deletes the category.
- **S2** Guard: refuse to delete a category that still has ANY (non-soft-deleted) product
  (`category_id = category`). Return a Spanish validation error on key `category`:
  "No se puede eliminar: la categoría tiene productos. Mové o quitá sus productos primero."
  The guard is the real boundary: the soft delete is an `UPDATE deleted_at`, so the DB FK never fires.
- **S3** DB fact confirmed: `products.category_id → categories` is `on delete restrict`
  (`database/migrations/2026_08_11_000200_create_catalog_tables.php:23`,
  `->foreignId('category_id')->constrained()->restrictOnDelete()`). RESTRICT only blocks a *hard*
  delete; soft delete bypasses it, hence S2 must block in the application before any delete.
- **S4** Cascade: deleting a (necessarily product-empty) category soft-deletes its subcategories
  (`ProductSubcategory`) in the SAME transaction, so nothing dangling remains. Requires `deleted_at`
  on `product_subcategories` (added by migration) + `SoftDeletes` on the model.
- **S5** A soft-deleted category and its subcategories disappear from every default query / the category
  manager listing, and are recoverable (`deleted_at` set). The existing `Category::query()` (no
  `withTrashed`) already excludes them.
- **S6** Frontend (`resources/js/features/products/components/category-manager-dialog.tsx`): add an
  "Eliminar" action per category, visibly DISTINCT from "Quitar"/"Restaurar" (Slice 2b), with a
  `window.confirm` step. On the blocked case show the server message (toast). Do NOT change
  "Quitar"/"Restaurar"/"Ver inactivos" behavior.
- **S7** Verification (test-first, RED first):
  - deleting an empty category soft-deletes it + its subcategories; it vanishes from the default
    listing; `deleted_at` set (recoverable).
  - deleting a category WITH products is rejected (`assertSessionHasErrors('category')`) and leaves
    the category, its subcategories AND the products untouched.
  - assert through the controller/route, not internal storage; assert the rejected case changes nothing.
- **S8** Docs: update `docs/DATABASE.md` (deletion section) for the new category delete + subcategory
  soft-delete semantics.

## Tasks

- **T1** [S4] Migration: add `deleted_at` to `product_subcategories`; add `SoftDeletes` to the model. commit.
- **T2** [S1,S2,S3,S5] `DeleteCategory` action (transaction: soft-delete subcategories + category) +
  controller `destroy` with empty-guard + route. RED tests first. commit (own slice — high-risk item).
- **T3** [S6] Frontend "Eliminar" action + confirm + server-message toast. tsc/eslint/prettier. commit.
- **T4** [S7] Extend category feature tests (update the "cannot delete" test) + e2e if feasible. commit.
- **T5** [S8] Docs update. commit (may fold into T2/T4 slice).

## Log

- **L1** (user request, verbatim):
  > You are implementing Slice 2c (delete empty categories) of the Te Pinta 3.0 admin. Worktree: this
  > directory (../tepinta3.0-worktrees/delete-categories), branch feat/delete-categories, based on main
  > (6247758, has Slices 1/2/2b/3 + half-pizza in production). Reply to me in Spanish (Rioplatense).
  > Read AGENTS.md, docs/INDEX.md, docs/DATABASE.md and the Products docs before coding.
  >
  > Rules: No push, no deploy, no production DB writes. Work only on this branch in this worktree.
  > Code/artifacts in English; UI copy Spanish. Conventional Commits, no AI attribution lines.
  > Create odd/tasks/delete-categories.md (Specs + Log with my request verbatim) before the first
  > write; keep a todo list; commit in reviewable slices.
  >
  > Context: Today categories can only be deactivated ("Quitar"/is_active=false, Slice 2b). The user
  > wants to actually DELETE a category so it disappears everywhere. Category uses SoftDeletes already.
  > Decision: delete = SOFT delete (recoverable, FK-safe), and ONLY categories with NO products can be
  > deleted; a category with products is blocked with a clear message. Deleting a category soft-deletes
  > its subcategories too.
  >
  > Goal: (1) DELETE route → destroy (can:catalog.manage), soft-deleting the category. (2) Guard:
  > refuse to delete a category with ANY product; Spanish validation error; confirm the products.category_id
  > FK is ON DELETE RESTRICT in migrations. (3) Cascade: soft-delete subcategories in the same
  > transaction. (4) Frontend: add "Eliminar" action distinct from "Quitar", with confirm; show server
  > message on blocked case; don't change existing behavior.
  >
  > Risk: item 1 (soft delete recoverable) + item 3 (new route, additive). MEDIUM. Empty-only guard is
  > the safety boundary — test it hard.
  >
  > Verification: test-first (RED first) for the three cases; focused phpunit + phpstan + pint via the
  > ephemeral container-copy path; frontend tsc/eslint/prettier; extend category e2e; update docs; report
  > every check run and skipped and why; don't push.

- **L2** FK verified: `products.category_id` is `restrictOnDelete()` (catalog_tables migration:23);
  `product_subcategories.category_id` is `on delete restrict` (product_subcategories migration:22).
  Soft delete is an UPDATE, so RESTRICT does not fire — application guard is the only barrier.
- **L3** `ProductSubcategory` has no `deleted_at` today (model lacks `SoftDeletes`); T1 adds it so the
  cascade is a true recoverable soft delete.
- **L4** Guard counts live products via `$category->products()->exists()` (Product `SoftDeletes` scope
  excludes trashed), i.e. an already soft-deleted product does not block deletion.
- **L5** (verification evidence, via the ephemeral container-copy path: worktree copied into
  `tepinta30-laravel.test-1`, physical vendor + node_modules, `composer dump-autoload`, ephemeral
  `delcat_testing` DB owned by a throwaway `delcat` role in `tepinta30-pgsql-dev-1`; DB + role + scratch
  dropped after):
  - RED first: with the `destroy` route commented out, the 3 new tests fail with
    `Route [admin.product-categories.destroy] not defined` (RouteNotFoundException).
  - GREEN: `ProductManagementTest` (25, incl. the renamed empty-only test) + the 4 subcategory suites
    (`ProductSubcategoryManagement/Catalog/Database/Assignment`) = **52 passed (332 assertions)**; no
    regression from adding `SoftDeletes` to `ProductSubcategory`.
  - phpstan `composer types:check`: No errors. pint `--test` on 6 changed PHP files: PASS.
  - Frontend: `tsc --noEmit` exit 0; eslint clean (one `padding-line-between-statements` auto-fixed on
    the dialog); prettier `--check` clean (dialog reformatted by `--write`).
  - NOT run: the e2e scenario added to `tests/e2e/category-subcategories.spec.ts` (shared single-DB
    browser harness; needs the dedicated Playwright DB/port) and the full `make check`/`make e2e`.
  Risk: item 1 (deletes data) mitigated by recoverable soft delete + empty-only guard; item 3 (new
  additive route). No pricing/ledger/product rows touched.
- **L6** Fix during verification: the empty-delete test's `assertInertia` closure received a
  `Collection`, not `array`; dropped the `array` type hint so the fluent assertion passes.
- **L7** Committed in two reviewable slices on `feat/delete-categories` (no push): `2eb2384`
  feat(products): soft-delete empty categories with subcategory cascade (migration, model, action,
  controller, route, feature tests, docs, this logbook); `7254918` feat(products): add Eliminar action
  to the category manager (dialog + e2e). 347 authored lines total.
- **L8** RDD (on): native assess returned risk=high, reviewDue=true (agent escalation item 1). Ran
  `gentle_review_run` over the committed range (base `6247758…`, committed-only). After a
  `managed_assets_outdated` stop (resolved with `gentle-ai sync --agent pi`), the run reached START
  (lineage `review-be5ae6fb2aa72c81`) and forecast 4 reviewer runs (review-risk/resilience/readability/
  reliability), then BLOCKED: `pi-host-relay-transport-failure` — no model is configured for the
  `review-risk` routing key (and siblings) in `~/.gentle-shell/gentle-ai/models.json`. This is a
  user-owned configuration blocker; the native outside-view review could not execute. Functional
  verification (RED→GREEN phpunit, phpstan, pint, tsc, eslint, prettier) all passed; delivery
  (push/PR) left to the orchestrator.
