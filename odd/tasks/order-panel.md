# Slice 6b — Vender right order panel UX + combined-pizza field redesign

Branch `feat/order-panel` off `main` (d10708c). UI/presentation only: right "Tu selección" panel and the combined-pizza field. No pricing, no `combined_pizza` contract, no half-pizza model, no schema. UI copy Spanish; code English.

## Specs

- **S1** — Scope is the RIGHT PANEL + the combined-pizza field only. Do NOT touch the left grid (`quick-order-catalog.tsx`, Slice 6a).
- **S2** — Surfaces: `quick-order-draft-panel.tsx` (right "Tu selección" panel), `pizza-combination-field.tsx` (the two "Elegir un sabor" selects + "Agregar pizza combinada"), `price-summary.tsx` (price breakdown in the panel).
- **S3** — Clean up the right order panel UX: clearer hierarchy, better spacing; line items / price breakdown / notes / "Continuar" laid out so it reads well and is easy to use on the POS.
- **S4** — Redesign the combined-pizza field: picking the two halves ("Primera media" / "Segunda media") must be clear and quick — use the searchable select pattern already in the repo (`components/shared/searchable-select.tsx`, Slice 1) instead of the cramped native selects. Make the "se cobra el 50% del precio entero de cada sabor" rule obvious.
- **S5** — The two halves map to the existing `combined_pizza` order logic — only improve the UI/UX; do NOT change pricing, the `combined_pizza` contract, or the half-pizza model (backend, already in production).
- **S6** — Keep everything else working: adding products, notes, discount/payment entry points, "Continuar".
- **S7 (Risk)** — UI/presentation only. Expected `Risk: none`. If pricing or the `combined_pizza` contract must change, STOP and report.
- **S8 (Verification)** — tsc, eslint, prettier. If an e2e covers the Vender/combined-pizza flow, run/extend it (adding a combined pizza still produces the same order line). phpunit only if backend is touched (it should not be). Report every check run and skipped and why. No push.

## Tasks

- **T1** [S4] Redesign `pizza-combination-field.tsx` to use `SearchableSelect` for both halves + an obvious 50% rule. Route: inline. Commit: `feat(orders): ...`
- **T2** [S3] Clean up `quick-order-draft-panel.tsx` + `price-summary.tsx` (compact) layout/hierarchy/spacing. Route: inline. Commit: `feat(orders): ...`
- **T3** [S8] Update `tests/e2e/pizza-combinations.spec.ts` to the new searchable-select interaction, same order-line assertion; run tsc/eslint/prettier. Commit folded with T1/T2 as appropriate.

## Evidence

- T1 — commit `0ec00ec` (`pizza-combination-field.tsx`, `tests/e2e/pizza-combinations.spec.ts`).
- T2 — commit `8d9016d` (`quick-order-draft-panel.tsx`, `price-summary.tsx`).
- Checks: `tsc --noEmit` and `eslint` clean on the four changed files (repo-wide tsc/eslint pre-failures are only missing Wayfinder-generated `@/routes` / `@/actions` modules, gitignored and built at dev/build time — unrelated to this change). `prettier --check resources/` passes.
- e2e (`pizza-combinations.spec.ts`): extended to the searchable-select interaction, same order-line assertions; NOT run — requires full integration env (no `vendor`/composer install, no Postgres `testing_playwright`, no built assets, no Playwright browsers). phpunit: not run (no backend touched).

## Log

- **L1** (user request, verbatim):

  You are implementing Slice 6b (Vender right order panel UX + combined-pizza field redesign) of the Te Pinta 3.0 admin. Worktree: this directory (../tepinta3.0-worktrees/order-panel), branch feat/order-panel, based on main (d10708c). Reply to me in Spanish (Rioplatense). Read AGENTS.md, docs/INDEX.md, docs/ORDERS_AND_PRICING.md and docs/DESIGN_SYSTEM.md before coding.

  ## Rules
  - No push, no deploy, no production DB writes. Create odd/tasks/order-panel.md (Specs + Log with the user request verbatim) before the first write; keep a todo list; commit in reviewable slices. Code/artifacts English, UI copy Spanish. Conventional Commits, no AI attribution.
  - Scope is the RIGHT PANEL + the combined-pizza field only. Do NOT touch the left grid (quick-order-catalog.tsx — that was Slice 6a).

  ## Problem (user feedback)
  "mejorar la ui del panel derecho, mejorar lo de pizzas combinadas, está muy mal esa parte de UI". The "Pedido actual / Tu selección" panel and especially the "Pizza combinada · Primera media · Segunda media" block look cramped and awkward.

  ## Surfaces
  - resources/js/features/orders/components/quick-order-draft-panel.tsx (the right "Tu selección" panel).
  - resources/js/features/orders/components/pizza-combination-field.tsx (the two "Elegir un sabor" selects + "Agregar pizza combinada").
  - resources/js/features/orders/components/price-summary.tsx (price breakdown shown in the panel).

  ## Goal
  1. Clean up the right order panel UX: clearer hierarchy, better spacing, the line items / price breakdown / notes / "Continuar" laid out so it reads well and is easy to use on the POS.
  2. Redesign the combined-pizza field: picking the two halves ("Primera media" / "Segunda media") must be clear and quick — use the searchable select pattern already in the repo (components/shared/searchable-select.tsx, from Slice 1) instead of the cramped native selects, and make the "se cobra el 50% del precio entero de cada sabor" rule obvious. The two halves map to the existing combined_pizza order logic — only improve the UI/UX; do NOT change pricing, the combined_pizza contract, or the half-pizza model (those are backend, already in production).
  3. Keep everything else working: adding products, notes, discount/payment entry points, "Continuar".

  ## Risk
  UI/presentation of the order panel + combined-pizza field. No pricing logic, no order contract, no schema. Expected Risk: none. If you find you must change pricing or the combined_pizza contract, STOP and report.

  ## Verification
  - tsc, eslint, prettier. If an e2e covers the Vender/combined-pizza flow, run/extend it (adding a combined pizza still produces the same order line). phpunit only if you touch backend (you shouldn't). IMPORTANT: if you somehow touch a backend shape, run phpunit. Report every check run and skipped and why. Don't push — the orchestrator handles push/PR/deploy.
