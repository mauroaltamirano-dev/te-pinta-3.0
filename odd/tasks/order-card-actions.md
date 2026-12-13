# Order card CTAs + reprint from detail (Slice 7b)

Admin order card: clearer CTAs (Ver detalles + direct edit pencil) and reprint of the
kitchen ticket (comanda) from the order detail, next to the existing bill reprint.

## Specs

- **S1** — The order card CTA currently labelled "Ver comprobante" must be renamed to
  "Ver detalles" and keep opening the detail modal.
- **S2** — The order card must expose a pencil (edit) CTA that goes straight to editing the
  order (the order edit route `/admin/orders/{order}/edit`), WITHOUT opening the detail modal
  first. User words: "también tener un lapiz como cta para ir a editar el pedido en vez de
  entrar acá". "Ver detalles" stays for the modal.
- **S3** — Inside the "Ver detalles" detail view, staff must be able to reprint the CUENTA
  (bill) and the COMANDA (kitchen ticket) without going to Impresión. User words: "nos de la
  opción de reimprimir la comanda o la cuenta desde el mismo cuadro, no tener que ir hasta
  impresión y demás" and "lo de reimprimir sí dejarlo dentro del ver detalle".
- **S4** — The bill reprint reuses `orders.bill` (POST `/admin/orders/{order}/bill`), which
  already refuses table orders ("Este pedido es de una mesa: imprimí la cuenta desde Mesas.")
  and cancelled orders. The comanda reprint must reuse the existing frozen kitchen print job
  for the order and NOT change how jobs are created or the frozen payload.
- **S5** — The comanda reprint queues a new pending `print_jobs` row with the SAME frozen
  payload as the order's latest `kitchen_ticket` job (via the existing `ReprintPrintJob`
  behaviour: new dedupe key, `reprint_of_id` set, `kind`/`payload`/`order_id` preserved),
  gated by `can:orders.manage`. An order with no kitchen ticket yet is handled gracefully with
  a validation error, not a crash.

## Tasks

- **T1** (S1,S2) — order-card.tsx: rename CTA to "Ver detalles"; add pencil icon edit CTA
  linking straight to the edit route. Route: inline. Commit: slice 1.
- **T2** (S3,S4,S5) — Per-order kitchen reprint: additive backend route
  `orders.reprint-kitchen` (`OrderKitchenReprintController`) + Printing action
  `ReprintOrderKitchenTicket` reusing `ReprintPrintJob`; test-first phpunit. Frontend
  `ReprintOrderKitchenButton` added to the detail views (OrderTicketDialog + OrderDetailContent)
  next to "Imprimir cuenta". Docs: OPERATIONS.md print-station table + ARCHITECTURE.md seam.
  Route: inline (Risk: item 3, new endpoint). Commit: slice 2.

## Log

- **L2** — Evidence: T1 shipped in commit `c962349` (slice 1). T2 shipped in slice 2
  (the commit that holds this entry). Checks: PHPUnit `tests/Feature/Printing` 27/27 and
  `tests/Feature/Orders` 275/275 pass (ephemeral container-copy path against the `testing`
  database on `pgsql-dev`); PHPStan no errors; Pint clean; tsc, ESLint, Prettier and the Vite
  production build all pass. E2E not run: serving this worktree through the Playwright harness
  was not feasible in the ephemeral container-copy setup; card/dialog wiring is covered by tsc
  + build and the reprint behaviour by the new feature tests. No push/PR/deploy.
- **L1** — User request (verbatim): "para los pedidos que hacemos, nos de la opción de
  reimprimir la comanda o la cuenta desde el mismo cuadro, no tener que ir hasta impresión y
  demás. Aparte que en el pedido nos aparece Ver Comprobante como cta para ir a esta vista,
  debería ser algo más como Ver Detalles, y también tener un lapiz como cta para ir a editar el
  pedido en vez de entrar acá, y lo de reimprimir sí dejarlo dentro del ver detalle".
