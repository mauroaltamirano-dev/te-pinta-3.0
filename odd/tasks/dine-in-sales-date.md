# Dine-in sales business date

Dine-in (table + counter) orders have a NULL `delivery_date`, so every period-bounded sales/accounting report that filters membership with `whereBetween('orders.delivery_date', ...)` silently drops them (NULL never enters a BETWEEN). Fix: derive a per-order SALES "business date" and use it at every period-membership site. No migration, no data mutation. HIGH RISK (shared financial reporting contract + wrong numbers are hard to catch).

## Specs

- **S1** Derive a per-order SALES business date (DATE, in `ORDERS_TIMEZONE`): `delivery_date` when set; else, for a table order, its `table_sessions.opened_at` date; else (counter dine-in without session) the order's `created_at` date. SQL: `COALESCE(orders.delivery_date, date(table_sessions.opened_at AT business tz), date(orders.created_at AT business tz))`.
- **S2** Centralize the definition in ONE shared SQL expression / helper so every site uses the same rule; do not scatter COALESCE inconsistently. Extend `SalesEvolutionBuckets` and/or a new small shared query helper.
- **S3** Apply the business date at EVERY sales period-membership site, replacing raw `delivery_date` usage (LEFT JOIN `table_sessions` on `orders` where needed; keep it a LEFT join so non-table orders are unaffected):
  - `app/Modules/Dashboard/Queries/BuildProductSalesReport.php` (2 whereBetween)
  - `app/Modules/Dashboard/Queries/BuildProductSalesEvolution.php` (columnExpression + 3 whereBetween)
  - `app/Modules/Dashboard/Queries/BuildOperationalDashboard.php` (period whereBetween ~117 and ~152, and the MIN/MAX range ~126-127)
  - `app/Modules/Dashboard/Queries/SnapshotProductUnits.php` (2 whereBetween)
  - `app/Modules/Dashboard/Queries/BuildSalesEvolution.php` (whereBetween)
  - `app/Modules/Dashboard/Queries/SalesEvolutionBuckets.php` (the shared bucketing column expression)
  - `app/Modules/Accounting/Support/ResolveAccountingRange.php` (MIN/MAX range)
- **S4** Scope boundary — do NOT change the operational "today" SCHEDULE cards that legitimately use `delivery_date` for what is scheduled today: `BuildOperationalDashboard`'s `urgent_orders` / `today_orders` / `today_status_distribution` and the `->where('delivery_date', $today)` lines (~137/193). Those are about the delivery schedule, not sales attribution. Only the SALES/revenue and the period-range derivation move to the business date. If unsure whether a given query is "sales attribution" vs "schedule", ASK in the report rather than guess.
- **S5** Update `docs/FINANCE.md`: Dashboard KPIs (period membership now uses a derived sales business date, not raw `delivery_date`) and the Contabilidad notes.
- **S6** Verification (test-first, thorough): a delivered TABLE order with null `delivery_date` now appears in the period sales report and evolution at its `table_sessions.opened_at` business date; a COUNTER dine-in without session counts at its `created_at` business date; a scheduled delivery/pickup order is UNCHANGED (same bucket as before); the period range (MIN/MAX) includes dine-in dates; no order is double-counted; cancelled/soft-deleted still excluded. Add a differential assertion that existing scheduled-order totals are byte-identical to before. Assert through the read-models/controllers, not internal storage. Re-pin (do not weaken) existing dashboard/accounting tests whose exact shapes/counts change.

## Risk

`Risk: item 3 (shared reporting contract Dashboard + Contabilidad others consume) + item 6 (financial; a wrong number is hard to catch)`. No schema, no data mutation. Treat as HIGH: comprehensive tests, independent verification, scheduled-order numbers must stay identical.

## Tasks

Shipped as one cohesive high-risk financial unit (Risk line names item 3 + 6, so native review can take it alone) plus its tracking doc:

- T1 (S1–S4,S6) Shared helper + all 7 period-membership/bucketing sites + `SalesEvolutionBuckets` + feature tests (`tests/Feature/Dashboard/DineInSalesBusinessDateTest.php`, 6 tests). Evidence: commit `0997fc1`.
- T2 (S5) Docs `docs/FINANCE.md` (Dashboard KPIs + Contabilidad). Evidence: commit `0997fc1`.
- T3 (tracking) This feature document. Evidence: commit `ba450fe`.
- Existing dashboard/accounting tests needed **no re-pin**: scheduled-order numbers are byte-identical (COALESCE returns `delivery_date` when set) and the read-model query count stays 7 (a LEFT JOIN adds no query); confirmed by the full suite passing unchanged.
- Not done (correctly out of scope): the `today`-evolution per-period bars for dine-in orders (see L3), and the operational schedule cards (S4).
- Deferred to the orchestrator/user: push, PR, deploy.

_Earlier planned slicing (superseded; the sites are too coupled to land green separately): T1 helper; T2 evolution sites; T3 report/summary/range sites; T4 docs._

## Log

- **L1** (user request, verbatim):

> You are fixing a financial-reporting bug in Te Pinta 3.0: dine-in (table/counter) sales are missing from Dashboard and Contabilidad. Worktree: this directory (../tepinta3.0-worktrees/dine-in-sales-date), branch fix/dine-in-sales-date, based on main (ad2eee2). Reply to me in Spanish (Rioplatense). Read AGENTS.md, docs/INDEX.md, docs/FINANCE.md (Dashboard KPIs + reporting), docs/ORDERS_AND_PRICING.md and docs/ARCHITECTURE.md before coding.
>
> ## Rules
> - No push, no deploy, no production DB writes. Create odd/tasks/dine-in-sales-date.md (Specs + Log with the user report verbatim) before the first write; keep a todo list. Code/artifacts English, UI copy Spanish. Conventional Commits, no AI attribution. HIGH RISK (financial): test-first, be thorough.
>
> ## Confirmed bug (production evidence)
> Sales/accounting reports filter period membership with `whereBetween('orders.delivery_date', ...)`. `delivery_date` is a SCHEDULING field and is NULL for dine-in orders (table + counter, "Sin programación"), so those orders are EXCLUDED from every period-bounded sales report (NULL never enters a BETWEEN). In the last 3 days alone, 14 delivered table orders were dropped; 44 dine-in orders total have null delivery_date with a table_session.
>
> ## Decision taken (user)
> Derive a per-order SALES "business date" (no migration, no data mutation): delivery_date when set; else for a table order its table_sessions.opened_at date; else (counter dine-in without session) the order's created_at date. All in the business timezone (ORDERS_TIMEZONE), as a DATE.
>
> ## Goal
> 1. Add ONE shared SQL expression / helper for the order sales business date: COALESCE(orders.delivery_date, date(table_sessions.opened_at AT business tz), date(orders.created_at AT business tz)). Centralize it (extend SalesEvolutionBuckets and/or a new small shared query helper) so every site uses the same definition — do not scatter COALESCE inconsistently.
> 2. Apply it at EVERY sales period-membership site (replace the raw delivery_date usage):
>    - app/Modules/Dashboard/Queries/BuildProductSalesReport.php (2 whereBetween)
>    - app/Modules/Dashboard/Queries/BuildProductSalesEvolution.php (columnExpression + 3 whereBetween)
>    - app/Modules/Dashboard/Queries/BuildOperationalDashboard.php (period whereBetween line ~117 and ~152, and the MIN/MAX range lines ~126-127)
>    - app/Modules/Dashboard/Queries/SnapshotProductUnits.php (2 whereBetween)
>    - app/Modules/Dashboard/Queries/BuildSalesEvolution.php (whereBetween)
>    - app/Modules/Dashboard/Queries/SalesEvolutionBuckets.php (the shared bucketing column expression)
>    - app/Modules/Accounting/Support/ResolveAccountingRange.php (MIN/MAX range)
>    This requires LEFT JOIN table_sessions on orders where needed; keep it a left join so non-table orders are unaffected.
> 3. IMPORTANT scope boundary — do NOT change the operational "today" SCHEDULE cards that legitimately use delivery_date for what is scheduled today: BuildOperationalDashboard's urgent_orders / today_orders / today_status_distribution / the `->where('delivery_date', $today)` lines ~137/193. Those are about the delivery schedule, not sales attribution. If unsure whether a given query is "sales attribution" vs "schedule", ASK in your report rather than guess. Only the SALES/revenue and the period-range derivation move to the business date.
> 4. Update docs/FINANCE.md (Dashboard KPIs: period membership now uses a derived sales business date, not raw delivery_date) and the Contabilidad notes.
>
> ## Risk
> Changes the period membership of shared financial reports (Dashboard + Contabilidad) -> Risk: item 3 (shared reporting contract others consume) + item 6 (financial; a wrong number is hard to catch). No schema, no data mutation. Treat as HIGH: comprehensive tests, and keep scheduled-order numbers identical.
>
> ## Verification (test-first, thorough)
> - RED→GREEN: a delivered TABLE order with null delivery_date now appears in the period sales report and evolution at its table opened_at business date; a COUNTER dine-in without session counts at its created_at business date; a scheduled delivery/pickup order is UNCHANGED (same bucket as before); the period range (MIN/MAX) includes dine-in dates; no order is double-counted; cancelled/soft-deleted still excluded. Add a differential assertion that existing scheduled-order totals are byte-identical to before. Assert through the read-models/controllers, not internal storage.
> - Update the existing dashboard/accounting tests whose exact shapes/counts change (expect OperationalDashboardTest query-count and some totals to move — re-pin them deliberately, do not weaken).
> - Run focused phpunit + phpstan + pint via the ephemeral container-copy path. Frontend tsc/eslint/prettier if you touch any. Report every check run and skipped and why. Don't push — the orchestrator handles push/PR/deploy.

- **L2** Decided business-date SQL: `COALESCE(orders.delivery_date, (table_sessions.opened_at AT TIME ZONE 'UTC' AT TIME ZONE <ORDERS_TIMEZONE>)::date, (orders.created_at AT TIME ZONE 'UTC' AT TIME ZONE <ORDERS_TIMEZONE>)::date)`. Timestamps are `timestamp without time zone` stored in UTC (app tz UTC, DATABASE.md), so convert UTC→business tz before `::date`. `table_sessions.order_id` is unique → LEFT JOIN cannot multiply rows (no double counting). Timezone is validated against `timezone_identifiers_list()` and inlined (no bindings) so it never perturbs binding order in `selectRaw`/`groupByRaw`.
- **L4** phpstan (level 7) enforces `literal-string` on `selectRaw`/`groupByRaw`/`whereRaw`/`DB::raw`, so the timezone cannot be inlined. It is passed as a bound `?` parameter (two per `expression()`, from `bindings()`). Because a bound parameter in both SELECT and GROUP BY becomes two *distinct* placeholders, Postgres rejected `GROUP BY (expr)` as not matching `SELECT (expr)` (grouping error); fixed by grouping on the output alias `GROUP BY bucket` (date buckets) / real columns, never the parametered expression. Laravel keeps each clause's bindings in its own ordered bucket, so select/where/group bindings stay correct regardless of build order.
- **L5** Verification: full `php artisan test` suite 9520 assertions, 0 failures; phpstan OK; pint clean. Independent gentle-ai-verify (baseline ad2eee2) returned PASS on all 7 correctness points (timezone conversion, no double count via unique `table_sessions.order_id`, binding order + GROUP BY alias, column qualification, schedule-card scope boundary untouched, scheduled orders byte-identical, cancelled/soft-deleted excluded). Addressed its two concerns: updated `docs/FINANCE.md:114` Dashboard KPIs paragraph (was still asserting raw `delivery_date`), and added `test_scheduled_delivery_date_wins_over_session_and_range_bounds_are_inclusive` (COALESCE priority + inclusive bounds). Ran via an ephemeral container-copy runner (self-contained `tp_test@dine_in_testing` DB on pgsql-dev; worktree + main `vendor`/`node_modules`); the `.env`-absent phpdotenv warnings are runner artifacts, not code.
- **L3** Open scope note for the report: the `today`-period sales-evolution chart buckets by `delivery_period` (schedule sub-grouping), not a date. Dine-in orders have a null `delivery_period`, so a dine-in order whose business date is today still has no period slot and will not appear in the per-period bars of the `today` evolution chart, though it DOES count in every KPI and in the day/month evolution of other periods. Keeping `today` bucketing on `delivery_period` is required to keep scheduled bars identical; raised here per S4 rather than guessed.
