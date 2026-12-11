# Inventory

`Inventory` owns physical facts: what is in stock, what it cost, and how it moved. `Management` owns money ([FINANCE.md](FINANCE.md)); `Products` owns the sellable catalog and prices. Inventory never creates ledger entries; waste is not an expense and historical COGS is not cashflow.

Code: `app/Modules/Inventory/`. All routes are under `/admin/inventory` and require the `administrator` gate; `use-pos` and `operate-cashier` grant nothing here.

| Surface | Route |
| --- | --- |
| Items, categories, presentations, stock, history, valuation | `/admin/inventory` |
| Recipes | `/admin/inventory/recipes` |
| Production | `/admin/inventory/production` |
| Adjustments | `/admin/inventory/adjustments` |
| Product consumption definition | `/admin/inventory/product-consumption/{product}` (linked from `/admin/settings/products`) |
| Packaging y gastos (costing policies) / Costos y ganancias | `/admin/inventory/costing-policies` (`?edit={id}` opens one), `/admin/inventory/costing` |
| Rich purchases (money + stock) | `/admin/management/purchases` (owned by Management) |

## Items, units and categories

- **Categories** (`inventory_categories`) organize items; an item's category is mandatory (`ON DELETE RESTRICT`). Categories infer nothing.
- **Items** (`inventory_items`) have an optional classification `kind` (`raw_material`, `semi_finished`, `finished`, `packaging`, `consumable`, `other`; null for unclassified imports, required by the admin form) and independent capability flags: `tracks_stock`, `recipe_input_enabled`, `production_output_enabled`, `order_consumption_enabled`. Classification never implies a capability.
- **Units** (`inventory_units`) are seven immutable system units: `g`, `kg` (weight, base `g`); `ml`, `L` (volume, base `ml`); `unit`, `half_dozen`, `dozen` (count, base `unit`). Stock is always kept in the item's base unit. Their stored names and count symbols are English ("Gram", "half dozen"); screens label units by code in Spanish (`inventoryUnitName`, `inventoryUnitLabel` in `resources/js/features/inventory/presentation.ts`), so the data is never rewritten.
- An item's measurement (unit family, base unit, precision) becomes immutable once physical history or dependent presentations exist. Recipe references lock it too, enforced by the application and by PostgreSQL (`inventory_recipe_item_guard`): unit family, base unit and stock tracking stay locked by any recipe version, current or retired, because retired history renders in the item's current base unit; decimals stay locked only while a current recipe version uses the item. Inputs exceeding the item's precision are rejected, never rounded.
- Optional `reference_mass_grams_per_unit` on count items helps compare mass (six eggs at 60 g = 360 g) but never changes count stock.
- **Purchase presentations** (`inventory_purchase_presentations`) describe how an item is bought (for example a 25 kg bag) with exact contents in a compatible unit.
- The item list on `/admin/inventory` is filtered on the server by the query params `category` (category id), `kind` and `search` (case- and accent-insensitive name substring, at most 100 characters). Unknown or malformed values are ignored rather than rejected, because the URL is shareable. Filters never change the valuation summary, which always covers every item. Item and category saves redirect back to the filtered URL, so filters survive an edit.

## Stock movements and cost layers

| Table | Role |
| --- | --- |
| `inventory_transactions` | Header: type, source type/ID, effective date, actor, optional `reversal_of_id` |
| `inventory_stock_movements` | Signed, non-zero base-unit quantity per item |
| `inventory_cost_layers` | Signed integer-peso cost linked to a movement; optional `valuation_warning` |

Transaction types: `purchase_receipt`, `adjustment`, `production`, `production_consumption`, `sale_consumption`, `reversal`. Source types: `purchase`, `production`, `order`, `adjustment`, `reversal`.

- Stock is derived as `SUM(movements.quantity)`; there is no editable balance. Negative stock is technically allowed and is shown as unreliable valuation.
- History is immutable (triggers reject `UPDATE`/`DELETE`); a deferred trigger rejects transactions without movements; inserting a movement locks the parent item, serializing direct SQL with stockability and unit changes.
- Cost is integer pesos. A known free receipt has cost `0`; unknown cost is `null` and never becomes zero.

### Valuation

All consumption uses one allocator, `Support/MovingWeightedAverageCostAllocator.php` (perpetual moving weighted average over cost layers).

| Coverage | Condition | Value |
| --- | --- | --- |
| zero | Zero stock or non-stock item | 0 |
| fully valued | Positive stock equals cost-covered quantity | Signed cost total (known zero included) |
| partial | Positive stock differs from cost-covered quantity | Unknown |
| unknown | Positive stock with no cost-covered quantity | Unknown |
| negative | Negative stock | Unreliable |

Layers carrying warning quantities (from uncertain production or fallbacks) keep stock out of the confident total. Fallback codes recorded on consumption: `no_cost_history`, `partial_valuation`, `insufficient_stock`, `unreliable_input`. Current valuation (`Queries/InventoryValuationReadModel.php`) is not a point-in-time historical valuation.

## Recipes and production

- A **recipe** has a name and sealed **versions**. Creating a recipe creates its first version atomically; a new formula creates a new version and retires the previous one. Versions are never edited; retired versions stay readable.
- **Correction** (`PUT /admin/inventory/recipes/{recipe}/current-version`, "Corregir receta"): while the current version has no production batch, it can be replaced together with the recipe name. The unused version and its ingredients are deleted and the new formula takes the same version number, so an accidental save leaves no history. PostgreSQL allows deleting only formulas without production batches, and ingredients only together with their version. Once used, a formula changes only through a new version.
- **Retirement** (`POST /admin/inventory/recipes/{recipe}/retire`, "Retirar receta") deactivates the recipe and its current version without deleting anything. A retired recipe accepts no new versions, corrections or production, and its versions stay under "Retiradas". Recipe names are unique (case- and space-insensitive) among active recipes only, so a retired recipe's name can be reused; the retired recipe keeps it as history.
- The recipe list shows active recipes by default ("Activas"); retired ones are under "Retiradas" (`?view=retired`), filtered before pagination.
- An active recipe without any version (legacy data; `store` creates recipe and first version atomically) shows a "Guardar primera versión" form, and can also be retired.
- The recipe form submits only from its button; Enter inside a field does not save. Stored quantities prefill without trailing zeros (`100.000000` → `100`) and keep the dot the backend expects. The same `editableDecimal` prefill now also feeds purchase presentations, item reference mass and product consumption components, so no edit field shows padded decimals.
- **Insumo pickers** across recipes, product consumption and stock adjustments share one searchable select grouped by inventory category (`components/shared/searchable-select.tsx`, wrapped by `features/inventory/components/insumo-select.tsx`); each option shows the item's current stock in its base unit. Long category and recipe selects reuse the same primitive without grouping or stock; short selects (unit, classification) stay native. Per-item current stock is exposed by `InventoryItem::scopeWithStockQuantity` (`SUM(inventory_stock_movements.quantity)`), reused by the inventory list, the pickers and the recipe detail. It is a read, never a stored balance.
- Recipe detail shows the current stock of the output item and of each ingredient, and links each insumo name to the inventory list focused on it (`/admin/inventory?search=`; there is no per-item page). The product consumption page links its components the same way and back to Productos.
- Inputs must be active stock items with `recipe_input_enabled`; the output must have `production_output_enabled`. Expected output is declared explicitly, never summed from ingredients. PostgreSQL prevents recipe cycles and validates unit-family compatibility.
- `Queries/BuildRecipeCurrentCost.php` estimates a version's cost with **current** valuation. Example: 1 kg onion 2,150 + 1 kg beef 14,500 = 16,650 pesos for 2 kg expected → 8,325 pesos/kg. It is not the historical cost of past production. The detail screen labels the estimate **costo conocido** only when every ingredient has a current cost (`status = complete`); otherwise it shows **costo desconocido** and names the inputs still missing a cost (for example `Falta cargar el costo de Tapa`), never a misleading number.
- **Por lote** (default; existing versions keep this mode): record the real yield from one run of the formula. A filling recipe still consumes its inputs once. If a 16,650-peso batch yields 1.85 kg, the historical cost is 9,000 pesos/kg; the different yield does not scale the ingredients.
- **Por unidad producida**: opt in on a recipe version for a counted item with a formula that outputs exactly one unit. Enter a whole finished count, then confirm the displayed ingredient consumption. For 24 empanadas at 70 g and one wrapper each, production consumes 1,680 g and 24 wrappers and adds 24 finished units. The next run can use any other whole count without editing the recipe. For an existing assembly recipe, use **Crear nueva versión** to opt in without altering used versions.
- Both modes transfer the cost of the stock actually consumed; allocation records freeze basis, quantities, cost, method and fallback. A filling valued at 20,000 pesos for 2,500 g and wrappers valued at 1,926 pesos per 12 imply 17,292 pesos for 24 finished units. A current filling recipe estimate does not revalue existing filling or historical production. Currency snapshots persist in whole pesos.
- Batch creation is idempotent by lowercase UUID plus a payload HMAC; equal retries return the original, conflicting reuse is rejected.
- **Reversal** appends a linked transaction with exactly opposite movements, layers and allocations (including null costs) without consulting current prices; a second reversal is rejected.

A sellable item held in finished stock can have its own production recipe. For example, a filling recipe outputs kilograms of filling; a separate assembly recipe uses that filling (and wrappers when tracked) to output finished empanadas in units. The sale consumes the finished empanada, not the filling again. The production selector lists current recipes rather than stock items; enabling production output makes an item eligible to be selected as a recipe output, not a production entry on its own.

## Adjustments

`/admin/inventory/adjustments` previews and records physical changes, then allows exact reversal.

| Type | Input | Effect |
| --- | --- | --- |
| `count_correction` | Observed non-negative count | Delta = count − locked system stock (a second concurrent count of the same value becomes a rejected no-change) |
| `waste`, `damage`, `expiry` | Positive quantity | Physical loss (not a financial expense) |
| `manual_adjustment` | Signed quantity | Explicit stock change |

- Preview is transient; confirmation locks the item and recomputes stock, delta and cost on the server.
- Negative deltas are costed by the shared allocator. Positive deltas accept an optional explicit total cost; otherwise only reliable, fully covered current stock supplies an estimate, else cost is unknown.
- To reconcile stock already made, count finished units and the remaining ingredients separately, and submit only the observed balances. A count is not a production run or a revaluation. For an increase, explicit cost covers only the units the adjustment adds; it cannot change the cost of unchanged stock or past sales.
- Creation is idempotent (lowercase UUID + request HMAC). Reversal creates a separate linked adjustment with the exact opposite movement and layer; reversal of a reversal and duplicate reversals are rejected.
- Default form dates use the business date (`ORDERS_TIMEZONE`), not UTC.

## Purchases (stock side)

Rich purchases are created in Management (`/admin/management/purchases/create`) and coordinate one ledger entry with optional physical receipts.

- Each line uses an input unit or an item presentation; quantity is an exact decimal string; price is integer pesos per line total or per entered unit.
- Stock-tracked lines create a `purchase_receipt` transaction with exact base-unit movements and known cost layers; non-stock lines create no inventory transaction. Shipping is recorded separately and never capitalized into item cost.
- Lines snapshot item and category names, stockability, entered quantity, conversion factors, presentation contents, base quantity and money; catalog edits never change them.
- A purchase reversal compensates money and, per stock line, exactly one opposite movement and original-linked layer. Generic inventory or financial reversal of a purchase is refused by PostgreSQL.

Money side: [FINANCE.md](FINANCE.md#rich-purchases).

## Order consumption

Each product has a consumption definition (`inventory_product_consumption_definitions`, versions and components):

| State | Meaning | Effect on delivery |
| --- | --- | --- |
| missing (no definition) | Not configured; not a known zero | **Delivery is blocked** with a configuration error |
| `no_inventory` | Explicitly no tracked physical consumption | Known-zero semantic record, no stock movement |
| `consume` | Sealed current formula of positive components | Stock movements and historical COGS |

When it happens: on the first transition of an order to `delivered`, `OrderDelivered` runs `Actions/ConsumeDeliveredOrder.php` synchronously inside the order transaction; any failure rolls back the status change and the payment listener effects.

- Component quantities are per **one sold unit**; the form shows a live example for a dozen ("Una docena descuenta 12 × 60 g = 720 g"), computed exactly from the entered decimal for display only.
- Commercial units come from persisted `order_items.units_count` or combined-dozen composition quantities, never from pricing tiers. Recipes are not expanded: a produced filling is consumed directly because its ingredients were consumed at production.
- **Half pizzas** (`products.pizza_whole_product_id`) derive their consumption from the whole pizza: whenever the whole's formula is saved by a person (`ProductConsumptionConfigured` event, same transaction), `SyncDerivedProductConsumption` writes a new ordinary version on each linked half with every quantity multiplied by `0.5`, and records the link in `inventory_derived_consumptions` (product, source product, source version, factor). The same derivation also runs when a **product is saved** as (or re-linked to) a half pointing to a whole that already has a current formula: `Products\Events\ProductSaved` (emitted inside the product-save transaction) is handled by `Inventory\Listeners\DeriveHalfConsumptionOnProductSave`, which runs `SyncDerivedProductConsumption` for that whole. So a half created or linked after the whole was configured is derived on its own save, without re-saving the whole or running the backfill command. Saving a non-half product derives nothing. Order consumption, triggers and history are unchanged: a half still has its own definition. A half with a definition that is not in that table is **manual** and is never overwritten (use it for boxes or other non-proportional consumables); saving a derived half by hand removes its link and makes it manual. If half of a quantity does not fit the item's precision (for example 25 g of an item with precision 0) the save of the whole's formula fails with a message naming the item, and nothing is saved. Backfill for halves that predate this: `php artisan inventory:sync-half-pizza-consumption --actor=<user id> [--dry-run]`, idempotent, all-or-nothing, never run automatically by a deploy.
- Components must be active stock items with `order_consumption_enabled`. A `consume` formula changes only by creating a new version; the mode chosen at creation is immutable.
- Locks: order, then sorted products and definitions, then sorted items. Cost is allocated per item with the shared allocator and split across components conserving the total. Coverage is `complete`, `unreliable`, `unknown` or `partial`; snapshots keep product, item and unit names, formula IDs, quantities, basis and fallback.
- After any consumption evidence (including `no_inventory`), economic edits of the order are rejected by the application and by PostgreSQL.
- `delivered → cancelled` emits `OrderDeliveryCancelled`, which writes exact opposite movements and original-linked layers (never current valuation). Duplicate cancellation is idempotent; redelivery after reversal is rejected.
- Known limitation: cancelling an order of food already served returns stock it may not physically recover. Preparation cancellation, refund, waste and real returns are not distinguished yet. A planned rework makes consumption non-blocking (roadmap O-07).

## Physical availability in Sell

`GET /admin/inventory/sales-stock` is private, not cacheable, and available only with Sell permissions (`orders.view` and `orders.manage`). It returns only product IDs, availability kind and whole units for currently sellable products in the current restaurant; there are no item IDs, costs, or movement details.

A current formula consuming exactly one counted component per sale shows a direct available count. Other formulas show the minimum whole-unit capacity allowed by their components (using their base-unit quantities); shared ingredients are not reserved or allocated across product cards. Negative stock shows zero available; missing or invalid formulas and explicit no-stock configurations are not interpreted as zero. The Sell catalog refreshes every five seconds while visible and after returning to the tab. It preserves the draft, marks failed refreshes without erasing the last count, and never changes delivery, pricing, or stock-write rules.

`SalesStockQuery` also exposes `executeForProduct(int $productId)`, which returns the same `{kind, units}` capacity using the **same** MIN-over-components formula, but for a single product and regardless of its availability or category state, so the product single page can show capacity even for a hidden product. The restaurant-wide feed and the single-product lookup share one SQL fragment (`COMPONENTS_AND_CAPACITY`) so the formula never drifts.

## Product single page (read model)

The product-centric single page lives in Products (`GET /admin/settings/products/{product}`, `catalog.view`, page `admin/products/show`, linked from each products index row) but reads only physical facts, through one narrow Inventory read model: `Inventory\Queries\ProductInventoryOverview`. Products never touches Inventory tables or models directly. The read model composes, read-only (no writes, no schema):

- the product's consumption definition (configured / mode / `consume` components with their per-sold-unit base quantity, component item and its current base-unit stock);
- the active recipe version(s) whose output item is one of those consumption components (recipe name, output item and ingredients, each with current stock) — the recipe(s) that produce the product;
- the sales-stock capacity via `SalesStockQuery::executeForProduct` (reused, not reimplemented);
- negative-stock alerts: a `negative` alert per component whose balance is already below zero, and, gated on the reused capacity being `0`, an `insufficient` alert per component that cannot cover one sold unit (a sale would drive it negative). Alerts name the item and the page links to the component's inventory item and to stock adjustments.

Stock figures are raw base-unit NUMERIC strings; the page formats them with `editableDecimal`/`formatInventoryQuantity` (no trailing zeros). The page only views and links out; editing consumption, recipes and stock stays in the existing Inventory flows.

## Current product costing

`/admin/inventory/costing` estimates what a product would cost **today**. It is not historical COGS, profit, cashflow or an order snapshot, and it writes nothing (no movements, consumption, transactions or ledger entries).

| Component | Source |
| --- | --- |
| Physical formula | Active `consume` version of the product's consumption definition |
| Direct cost | Current balance and weighted cost layers of each component; recipe estimate for a semi-finished component without reliable valuation (below) |
| Packaging | Costing policy presentation (`none` or explicit item components) per commercial quantity 1–120, valued at current cost |
| Overhead | Policy basis points, 0–10000 |
| Selling price | Live `OrderPricingEngine` cooked quote, pickup, no add-ons or discount |

```text
overhead            = round_half_up((direct + packaging) × basis_points / 10000)
estimated total     = direct + packaging + overhead
estimated margin    = selling price − estimated total
margin percentage   = round_half_up(margin × 10000 / selling price)   (basis points; unavailable at price 0)
```

- Policies (`inventory_costing_policies`, presentations, packaging components) are explicit and assigned per product (`inventory_product_costing_policies`); none is inferred from category. An inactive assigned policy shows but yields no total.
- Empanada products estimate unit, half-dozen (six units at the stored unit price) and dozen; the selling price is the quoted line before the order-level ARS 100 rounding. Unit products show one unit (or a requested quantity 1–120). Mixed-basket costing is not implemented.
- **Recipe fallback.** A direct component of kind `semi_finished` whose valuation is unknown, zero stock (never produced), partial, negative or warning-bearing is costed from its active recipe (`BuildRecipeCurrentCost`): recipe total × component quantity ÷ expected output, rounded once with the rest of the aggregate, and marked `cost_source = recipe` ("estimado por receta"). It applies only when exactly one active recipe outputs the item and every ingredient has a current cost; otherwise the component stays unknown. Recipes are expanded one level only. Purchased items and packaging have no fallback. A fully valued semi-finished stock is always preferred; insufficient stock of a fully valued item is still unreliable. Example: 1,000 g onion at 2,150 pesos yields 500 g filling; 55 g per empanada → 236.5 → 237 pesos.
- The read runs in a `REPEATABLE READ READ ONLY` transaction, so the recipe estimate is called without row locks (`buildMany(..., lockItems: false)`); PostgreSQL rejects `FOR SHARE` there.
- Missing configuration, missing packaging presentation, unknown, partial, negative or warning-bearing valuation without a recipe fallback, or insufficient combined stock make the estimate Incomplete or Unreliable; total and margin are then unavailable. The UI never treats missing as zero.
- **Screen.** "Costos y ganancias" shows one row per sale (Unidad / Media docena / Docena, or Unidad for unit products) with Precio, Costo (estimated total), Ganancia and %; a missing cost reads "Falta", never zero. Below come the "estimado por receta" note, the next steps as links, and a collapsed breakdown (ingredients, packaging, gastos generales). Phones get one card per sale. The UI avoids "política", "cobertura", "valoración" and "COGS"; policies are called "Packaging y gastos".
- **Packaging editor.** Asks "¿Qué caja o envoltorio lleva la unidad / la media docena / la docena?" with *No lleva*, *Lleva caja o envoltorio* (items, quantity, unit) or *Todavía no lo sé* (no presentation row: unconfigured, never zero). Other unit counts (1–120) are added explicitly. Overhead is typed and shown as a percentage with up to two decimals ("12,5" → 1250 basis points). The data model is unchanged: the editor still saves presentations by commercial quantity.
- `next_steps` (`Queries/ProductCostingNextSteps.php`) turns each blocker into one deduplicated Spanish action with a link: buy a purchased or packaging item, produce a semi-finished item, create or disambiguate its recipe, buy the missing ingredients of an incomplete recipe, correct negative stock, configure consumption, packaging or price.
