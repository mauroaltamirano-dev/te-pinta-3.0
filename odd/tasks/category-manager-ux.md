# Category manager UX polish + hide-inactive (Slice 2b)

Branch `feat/category-manager-ux` off main `fa10cd6` (Slice 1 + Slice 2 in production). UI/UX
polish over the Slice 2 category manager dialog
(`resources/js/features/products/components/category-manager-dialog.tsx`). Client-side only over
the existing `is_active` flag: no schema, no pricing, no ledger, no backend contract changes.

## Specs

- **S1** Replace the loose inline "Agregar categoría" / "Agregar subcategoría" text actions with
  compact "+" buttons (accent background, following `docs/DESIGN_SYSTEM.md` `admin-accent` /
  `admin-on-accent`). The add form is not permanently rendered: it opens on demand via a
  popover/inline expander and closes after a successful create.
- **S2** Each created category is COLLAPSIBLE (accordion): collapsed by default with a clear
  toggle, so a long list stays readable. Its edit form, capabilities, subcategories and tags live
  inside the category's expander.
- **S3** Hide-inactive pattern (reusable): by default DO NOT show inactive categories or inactive
  subcategories. A "Ver inactivos" toggle reveals them. The per-row action to deactivate is
  labelled "Quitar" (hide), not delete: it sets `is_active=false` through the existing
  `PUT /admin/settings/categories/{id}` and `PUT /admin/settings/subcategories/{id}` endpoints
  (the existing flag; no new schema). A hidden item can be restored ("Restaurar") from the "Ver
  inactivos" view.
- **S4** Apply the hide-inactive + "Quitar"/"Restaurar" pattern consistently to categories and
  subcategories. Factor a small reusable piece for the toggle + active-filtering; do not
  over-engineer.
- **S5** Tags keep their behavior. `tags` has no `is_active` column (`Tag` fillable is
  `['name','slug']`), so hide-inactive does NOT apply to tags without a schema change, which this
  slice forbids. Real tag delete already exists in the separate `tag-manager-dialog.tsx`
  ("Gestionar etiquetas", `DELETE /admin/settings/tags/{id}`), clearly separate from "Quitar".
  In this dialog tags remain per-category enable toggles + inline creator; delete stays only in
  the tag manager.
- **S6** Accessibility preserved: the category section keeps `aria-label="Categoría {name}"`
  (role region), visible focus, keyboard operability and >=44px touch targets per the design
  system. Visible copy is Spanish (Argentina); code/artifacts English.

## Tasks

- **T1** [S1,S2,S4] Reusable hide-inactive toggle + active filter helper; rewrite dialog:
  collapsible categories, compact "+" add (inline expander), "Ver inactivos" toggle. Route: inline.
  Commit: `feat(products): collapsible category manager with on-demand add forms`.
- **T2** [S3,S4,S5,S6] "Quitar"/"Restaurar" per category and subcategory via existing PUT; hide
  inactive by default at both levels; keep tag behavior. Route: inline. (Folded into T1 commit as
  one cohesive component change.)
- **T3** [S1-S6] Update + extend `tests/e2e/category-subcategories.spec.ts`: inactive hidden by
  default, "Ver inactivos" reveals, "Quitar" hides a row, collapse/expand works, restore works.
  Update DESIGN_SYSTEM note if needed. Route: inline. Commit: `test(products): cover category
  manager hide-inactive and accordion UX`.

## Log

- **L1** (original request, verbatim):

  You are implementing Slice 2b (category manager UX polish + hide-inactive pattern) of the Te Pinta
  3.0 admin. Worktree: this directory (../tepinta3.0-worktrees/category-manager-ux), branch
  feat/category-manager-ux, based on main (fa10cd6, has Slice 1 + Slice 2 already in production).
  Reply to me in Spanish (Rioplatense). Read AGENTS.md, docs/INDEX.md, docs/DESIGN_SYSTEM.md and the
  Products docs before writing code.

  ## Rules
  - No push, no deploy, no production DB writes. Work only on this branch in this worktree.
  - Code/artifacts in English; UI copy Spanish. Conventional Commits, no AI attribution lines.
  - Frontend is Inertia + React (.tsx). This is UI/UX polish over Slice 2 (category capabilities).
  - Create odd/tasks/category-manager-ux.md (Specs + Log with my request verbatim) before the first
    write; keep a todo list; commit in reviewable slices.

  ## Problem (user feedback on the shipped Slice 2 dialog)
  The category manager dialog (resources/js/features/products/components/category-manager-dialog.tsx)
  works but the UI is cramped and raw: the create forms sit loose and inline, the "Agregar categoría"
  and "Agregar subcategoría" text buttons eat space, and created categories are all expanded at once,
  so everything is compacted and overlapping.

  ## Goal
  1. Replace the loose inline "Agregar categoría / Agregar subcategoría" text actions with compact
     "+" buttons (accent background), following docs/DESIGN_SYSTEM.md. The add form opens on demand
     (popover/inline expander), not permanently rendered.
  2. Make each created category COLLAPSIBLE (accordion): collapsed by default or with a clear toggle,
     so a long list stays readable. Subcategories/tags live inside each category's expander.
  3. Hide-inactive pattern (reusable): by default DO NOT show inactive categories/subcategories/tags;
     add a "Ver inactivos" toggle to reveal them. The per-row action to deactivate is labelled
     "Quitar" (hide) rather than delete — it sets is_active=false (the existing flag; no new schema),
     so an item nobody can/wants to delete simply disappears from the default view and can be restored
     from "Ver inactivos". Keep real delete only where it already exists (e.g. tags), clearly separate
     from "Quitar".
  4. Apply the same hide-inactive + "Quitar" pattern consistently to categories, subcategories and
     tags in this dialog. If it is cheap to factor a small reusable piece, do it; don't over-engineer.

  ## Risk
  UI/UX + client-side filtering over the existing is_active flag. No schema, no pricing, no ledger.
  Expected Risk: none. If you find you need a backend/schema change (e.g. is_active is not already
  honored server-side for a surface), STOP and report before adding it.

  ## Verification
  - tsc, eslint, prettier. If there is an e2e covering the category dialog
    (category-subcategories.spec.ts), run it and extend it for: inactive hidden by default, "Ver
    inactivos" reveals them, "Quitar" hides a row, collapse/expand works. phpunit only if you touch
    backend (you likely won't).
  - Report every check run and skipped and why. Don't push — the orchestrator handles push/PR/deploy.

- **L3** Verification (worktree `category-manager-ux`): `tsc --noEmit` passes with 0 errors
  (after copying the gitignored Wayfinder-generated `@/routes`, `@/actions`, `@/wayfinder`
  helpers from the main clone, same base commit; they are not committed). `eslint` and
  `prettier --check` pass on all changed files. The e2e spec was extended but could NOT be
  run in this worktree: the only installed PHP PDO driver is `pgsql` (no sqlite/mysql), and
  this worktree's `.env` has no pgsql password (`fe_sendauth: no password supplied`) and is
  access-restricted by policy, so the pgsql-only Playwright harness cannot reach a database.
  No backend touched, so phpunit does not apply. e2e to be run by CI / the maintainer's
  pgsql-configured environment. Incidental fix: the inline tag creator posted to the
  non-existent `/admin/product-tags`; repointed to the real `/admin/settings/tags`.

- **L2** Investigation: `is_active` is honored server-side for categories and subcategories
  (`UpdateCategoryRequest`/`UpdateProductSubcategoryRequest` require `is_active`; public catalog and
  tabs filter by it). Tags have NO `is_active` column and the brief forbids schema changes, so
  hide-inactive is applied to categories + subcategories only; tags keep their delete (in the
  separate tag manager). No backend/schema change needed — no STOP required.
