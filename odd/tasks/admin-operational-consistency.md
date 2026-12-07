# Admin operational consistency
Branch: feat/admin-operational-consistency · base: deployed source 44c1cbe115a7 · delivery: ask-on-risk.
Verification: isolated PostgreSQL/Playwright, focused PHP as applicable, frontend checks. Forecast: multiple reviewable units, more than 400 authored lines overall.

## Specs

- S1 — “cómo hacemos ahora para que se consuma media pizza la mitad de ingrednientes?” Explain the released configuration against the shared Prepizza setup and verify whether amounts are derived or entered.
- S2 — “la idea es que sea como insumos”; “cada pestaña parece un form distinto, un margin o padding distintos, titulos o subitutlos distintos, botones distintos, cuadros distntos”. Start with the cited Inventory tabs and forms; reuse the existing Insumos page shell, headings, panels, controls and rhythm rather than adding a second design system.
- S3 — “no puedo borrar esta categoría”; “aunque sea un soft delete”. Determine safe catalog-category removal without deleting products, orders or historical references. Do not change live records.
- S4 — “me salen las comandas para reimprimr pero no tengo idea de cual es cada comanda”. Identify print jobs by their operational reference using available facts without changing reprint behavior.
- S5 — “no tengo un botón para editar el pedido rápido”; “si es una mesa, debe salir el numero o nombre de la mesa, no cleinte asociado.” Make the existing permitted edit action discoverable and label table-origin orders with their table; preserve delivered-order guards.
- S6 — “Hice 28 empanadas dulces y el ingrediente o consumo usado fue el Relleno de Criollas dulces (2kg), pero en la actual ventana no me deja producir un consumible aunque al insumo le marque los 5 checkbox”. Verify and explain the finished-stock flow; show a clear usable next step in Production where the existing recipe-first model causes the dead end.

## Tasks

- [x] T1 — S2, S6 — inline, mode solo; normalize the adjustments and production forms with existing UI; explain that a current recipe makes an item available for production. GREEN; local commit 0574ccf; 19 browser checks passed, one mobile-only skip for the desktop sidebar.
- [x] T2 — S2 — inline, mode solo; Recipes and Production lists share the Inventory workspace; local commit 597c33b; 6 browser checks passed.
- [x] T3 — S4, S5 — inline, mode solo; local commits 9ca2b35 (print job references and contents; 11 desktop browser checks) and 7061e3d (direct open-order edit and linked table code; 4 desktop and 4 mobile browser checks).
- [x] T4 — S3 — inline, mode solo; local commit c89ea5e; hide empty inactive categories from tabs while retaining management and reactivation; 10 desktop/mobile browser checks passed. No category or other business object was deleted.
- [x] T5 — S1, S6 — inline, mode solo; verified half setup on the recorded current release; documented two-stage assembly and opening-count distinction. No live changes or test orders.

## Log

L1 — Media pizza y pizza combinada ya están en producción en caja y mesas. Verifiqué el respaldo cifrado, apliqué las tres migraciones y confirmé que el sistema quedó operativo. No cargué pedidos de prueba ni cambié precios del local.

Para empezar, en Configuración → Productos, creá un producto por cada media como Precio por unidad, ingresá su precio fijo y elegí Corresponde a una pizza entera para vincularla. Configurá también su consumo de stock antes de venderla.

Una media sola se cobra al precio fijo que cargues. Si elegís Pizza combinada, se cobra el 50% del precio de cada entera: $8.000 + $9.000 = $17.000 en tu ejemplo. Las medias no aparecen en la tienda online.

Ya terminó el agente, cómo hacemos ahora para que se consuma media pizza la mitad de ingrednientes? Luego, hay que arreglar la Ui-Ux porque es distinta en todas partes de Gestión, la idea es que sea como insumos, pero el resto de pestaña es un horro y fea no sigue los parámetros de diseños[Image #1] [Image #2] [Image #3] [Image #4] , incluso ajuste de inventario es un desastre, el form est´´a así nomás, no como tenemos en otras partes, o sea, no estamos siguiendo la estructura visual en toda la web como si fueran componentes, cada pestaña parece un form distinto, un margin o padding distintos, titulos o subitutlos distintos, botones distintos, cuadros distntos, arreglemos eso por favor! Después, no puedo borrar esta categoría [Image #5] , hay muchas cosas que no puedo eliminar, estorban, molestan, aunque sea un soft delete. Después en [Image #6]  impresión, me salen las comandas para reimprimr pero no tengo idea de cual es cada comanda, en pedidos [Image #7]  no tengo un botón para editar el pedido rápido, tengo que entrar a ver comprobante y recie´´n ahí, debe ser más intuitivo o al menos cambiar el texto o icon. Luego, sale Salón sin cliente asociado, la idea si es una mesa, debe salir el numero o nombre de la mesa, no cleinte asociado.

Luego en [Image #8]  producción, yo hice lo siguiente, allí tengo por ejemlpo Relleno de Criollas Dulces, cargado con su respectivo recetario (cebolla, roast beef, etc) y sale aproximadamente 2kg de relleno, pero ese relleno ya no quiero que se descuente cuando vendo una empanada dulce, así que creé el insumo Empanada Criolla Dulce, y lo configuro como stock físico en la Criolla Dulce de ventas, pero ahora en producción quiero agregar una producción de un consumible que sería la empanada, o sea, Hice 28 empanadas dulces y el ingrediente o consumo usado fue el Relleno de Criollas dulces (2kg), pero en la actual ventana no me deja producir un consumible aunque al insumo le marque los 5 checkbox

L2 — Repo main has unrelated changes; isolated local worktree from recorded release 44c1cbe115a7. No production mutations. Required ODD explorer launch refused before creating an agent: Unknown model `gpt-6.1-luna` for spawn_agent. `delegation_unavailable`; mode solo. No writer was launched.

L3 — T1 RED: missing named adjustment workspace and guidance for adding a production recipe (2 browser failures). GREEN: build then adjustment recovery, shared primitives and recipe production suites: 19 passed (7 Dec), one device-specific skip. Formatting, ESLint, TypeScript and diff check passed. No stock, backend contract or permission change. T2 source is unstaged and not in this work unit. CodeGraph CLI is absent in the isolated worktree; existing source index mapped the unchanged baseline, with targeted direct inspection in this worktree.

L4 — T1 committed locally at 0574ccf. Native committed-range assessment: medium, review not due (under_budget); no START or native approval. T2 RED confirmed the recipe listing did not use the named shared workspace (no region). Print-job identification RED: existing recent job was not labeled by TP order number.

L5 — Print stations: added the order reference and first three frozen kitchen lines; reprint/queue and payload behavior unchanged. RED reproduced on the old station; 11 Chromium printing checks passed, mobile skipped by existing station contract. Commit 9ca2b35; cumulative native assessment medium/under_budget, no START or approval. T2 initially regressed the semantic article used by retired-recipe history; restored it before the final build and the Chromium retirement regression passed. Order RED: no direct link and no dining-table code on cards. Catalog RED: the empty inactive category still rendered in tabs.

L6 — The exact final build passed all six Inventory list/recipe-recovery/production browser checks on Chromium and mobile Chromium. The article semantics, existing reversion flow, status tabs and route behavior were retained.

L7 — Final verification: Vite, TypeScript, ESLint, Prettier, Pint, PHPStan and diff check passed. 54 browser executions passed across the focused works (19 forms/primitives, 6 history, 11 printing, 10 catalog and 8 orders). Device-specific cases were intentionally skipped by existing test contracts; the desktop Orders test that initially timed out under concurrent suites passed on the serial 60s recheck, including closed-order guard. Isolated feature PHP suite: 603/606, 4,421 assertions; all 3 errors were GD missing on the workstation (ProductManagementTest::test_product_input_is_validated_on_the_server, ::test_product_image_over_its_limit_keeps_its_size_validation_error, ::test_product_image_is_stored_replaced_and_removed_through_laravel_storage). The same three named tests failed identically in a clean archive of baseline 44c1cbe. No broader browser suite, push, PR or deployment.

L8 — All five source commits have medium/under_budget cumulative native assessments, so no native START or approval was created; review mode remains on. Risk: none from the named high-risk criteria (UI and only additive, admin-list read context; no persistence, pricing, auth policy or permission changes). The clean branch is based on the recorded deployment, not the dirty main checkout.
