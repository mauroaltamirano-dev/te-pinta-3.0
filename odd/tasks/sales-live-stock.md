# Live stock on the Sell catalog
Branch: feat/sales-live-stock · base: deployed operational improvements 9c04cc9 · delivery: ask-on-risk (local only).
Verification: isolated PostgreSQL, desktop/mobile Playwright, application checks. Forecast: one cohesive source candidate, approximately 340–430 authored lines.

## Specs

- S1 — “en el cuadrito de cada producto, salga el stock actual de ese producto, para así saber por ejemplo que tengo 32 empanadas disponibles” — show the sellable whole-unit count per card on Vender, with a distinct estimated maximum for ingredient-based products and explicit unknown/untracked labels.
- S2 — “que se vaya desconectando en teimpo real con el stock real y así con todas las cosas, bebidas, etc” — refresh from the authoritative physical movements without reloading or changing the draft. Use a short visible-tab polling interval; reflect deliveries, production, purchases and adjustments once recorded, without changing or reserving stock.
- S3 — “Autorizo” applies to 9c04cc9 with the previously named authorized sessions, not to publishing this new feature. No change to pricing, stock write policy, schema, or access to inventory costs/history. Only existing Sell staff for the current restaurant may read these counts.

## Tasks

- [x] T0 — S3 — previously authorized release switch, checksum-verified encrypted backup and health checks completed; live image 9c04cc925362.
- [ ] T1 — S1–S3 — inline, mode solo, recorded explorer delegation_unavailable on the preceding work unit in the same session; no alternate pin. Add scoped Inventory read model, staff JSON route, UI polling and tests. Risk item 2: new read surface for commercial stock quantities requires permission, restaurant isolation and independent verification.

## Log

L1 — Autorizo, también quiero que agregues algo visual en el home de Vender https://tuki-notebook.tail2b1906.ts.net/admin para saber el stock actual de empandas por ejemplo, o sea, me gustaría que en el cuadrito de cada producto, salga el stock actual de ese producto, para así saber por ejemplo que tengo 32 empanadas disponibles, y que se vaya desconectando en teimpo real con el stock real y así con todas las cosas, bebidas, etc

L2 — Release 9c04cc925362 live at 19:43:03 UTC, verified encrypted DB/files backup, restored DB locally, exact image pins healthy, public/admin status probes correct, migration ledger unchanged (66). Badge work starts on a separate local branch; direct-count versus formula-capacity are called out to avoid representing shared ingredients as reserved units.

L3 — Before source edits the three HTTP tests reached the route and failed with 404; the browser reached Vender and could not find the “32 disponibles” badge. The initial focused backend rerun afterward passed 3 tests / 16 assertions. Implementation uses existing Sell permissions and a tenant-scoped SQL snapshot; no reservations or order writer changes. The POS card polls every 5 seconds only while visible, retries on visibility, and distinguishes stale data. The authoritative release and the stock candidate remain separate.

L4 — Refactor and checks: source normalization (Pint, ESLint and Prettier) completed. The final focused PHP test passed 3/16, Inventory/Identity/quick-order PHP suite 253/1876, PHPStan passed, Vite and TypeScript passed, changed-file ESLint passed, and the final stock browser checks passed on desktop and mobile (2/2). The six existing desktop Quick Order scenarios passed; an ambiguous delivery draft locator in the new test was corrected before the final standalone desktop + mobile rerun. Full ESLint is baseline-red in the unchanged Catalog index; the two identical react-hooks/preserve-manual-memoization diagnostics were reproduced from git show 9c04cc9. The new scope does not edit that page.
