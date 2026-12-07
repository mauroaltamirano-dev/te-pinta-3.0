import { execFileSync } from 'node:child_process';
import type { Page } from '@playwright/test';
import { expect, test } from './support/test';

function tinker(code: string): string {
    return execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        env: {
            ...process.env,
            APP_ENV: 'testing',
            DB_DATABASE:
                process.env.PLAYWRIGHT_DB_DATABASE ?? 'testing_playwright',
            DB_URL: '',
        },
        stdio: 'pipe',
    })
        .toString()
        .trim();
}

function createCounterOrder(): void {
    tinker(String.raw`
        $actor = App\Modules\Identity\Models\User::where('email', 'playwright-admin@example.test')->firstOrFail();
        $product = App\Modules\Products\Models\Product::where('slug', 'playwright-unit-beverage')->firstOrFail();
        $data = new App\Modules\Orders\Data\OrderCheckoutData(
            items: [['product_id' => $product->id, 'quantity' => 3]], addons: [],
            condition: App\Modules\Orders\Enums\OrderCondition::Cooked,
            deliveryType: App\Modules\Orders\Enums\DeliveryType::DineIn,
            deliveryPeriod: null, deliveryDate: null, deliveryTime: null,
            deliveryAddress: null, notes: 'Sin hielo', customerId: null, customerName: null,
            customerPhone: null, customerPhoneNormalized: null, customerAddress: null,
            paymentStatus: App\Modules\Orders\Enums\PaymentStatus::Unpaid,
        );
        app(App\Modules\Orders\Actions\CreateOrder::class)->execute($data, App\Modules\Orders\Enums\OrderSource::Pos, $actor->id);
    `);
}

/** Table M1: 6 salteñas in one round and 6 in another, then the bill. */
function billTwoRoundsOfSaltenas(): void {
    tinker(String.raw`
        $actor = App\Modules\Identity\Models\User::where('email', 'playwright-admin@example.test')->firstOrFail();
        $saltena = App\Modules\Products\Models\Product::where('slug', 'saltena')->firstOrFail();
        $table = App\Modules\Restaurant\Models\DiningArea::query()->create(['name' => 'Vereda', 'width' => 1600, 'height' => 1000, 'is_active' => true])
            ->tables()->create(['code' => 'M1', 'shape' => 'rectangle', 'position_x' => '0.1000', 'position_y' => '0.1000', 'width' => '0.1000', 'height' => '0.1000', 'rotation' => 0, 'is_active' => true]);
        $round = fn (?int $session) => app(App\Modules\Orders\Actions\ConfirmTableRound::class)->execute(
            diningTableId: $table->id, expectedSessionId: $session, kind: App\Modules\Orders\Enums\TableRoundKind::Order,
            items: [['product_id' => $saltena->id, 'quantity' => 6]], addons: [], note: null,
            roundKey: (string) Illuminate\Support\Str::uuid(), actor: $actor,
        );
        $first = $round(null);
        $round($first->table_session_id);
        app(App\Modules\Orders\Actions\IssueTableBill::class)->execute($first->session()->firstOrFail(), $actor);
    `);
}

/** Table M2: one round of 6 salteñas and 6 capreses (a combined dozen), then the bill. */
function billCombinedDozen(): void {
    tinker(String.raw`
        $actor = App\Modules\Identity\Models\User::where('email', 'playwright-admin@example.test')->firstOrFail();
        $products = App\Modules\Products\Models\Product::whereIn('slug', ['saltena', 'caprese'])->pluck('id', 'slug');
        $table = App\Modules\Restaurant\Models\DiningArea::query()->create(['name' => 'Salón', 'width' => 1600, 'height' => 1000, 'is_active' => true])
            ->tables()->create(['code' => 'M2', 'shape' => 'rectangle', 'position_x' => '0.1000', 'position_y' => '0.1000', 'width' => '0.1000', 'height' => '0.1000', 'rotation' => 0, 'is_active' => true]);
        $round = app(App\Modules\Orders\Actions\ConfirmTableRound::class)->execute(
            diningTableId: $table->id, expectedSessionId: null, kind: App\Modules\Orders\Enums\TableRoundKind::Order,
            items: [['product_id' => $products['saltena'], 'quantity' => 6], ['product_id' => $products['caprese'], 'quantity' => 6]], addons: [], note: null,
            roundKey: (string) Illuminate\Support\Str::uuid(), actor: $actor,
        );
        app(App\Modules\Orders\Actions\IssueTableBill::class)->execute($round->session()->firstOrFail(), $actor);
    `);
}

/** Replaces print() in every frame: each call records the document the printer would get. */
async function capturePrints(page: Page) {
    await page.addInitScript(() => {
        window.print = function () {
            const top = window.top as Window & { printed?: string[] };
            top.printed = [
                ...(top.printed ?? []),
                document.documentElement.outerHTML,
            ];
        };
    });

    return () =>
        page.evaluate(
            () => (window as Window & { printed?: string[] }).printed ?? [],
        );
}

async function logIn(page: Page) {
    await page.goto('/login');
    await page
        .getByLabel('Correo electrónico')
        .fill('playwright-admin@example.test');
    await page.locator('#password').fill('playwright-password');
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await expect(page).toHaveURL(/\/admin$/);
}

test.beforeEach(({ page }, testInfo) => {
    void page;
    test.skip(
        testInfo.project.name !== 'chromium',
        'La estación de impresión corre en la PC del local.',
    );
});

test('la estación imprime cada comanda una vez, sin precios, y reimprime a pedido', async ({
    page,
}) => {
    createCounterOrder();
    const printed = await capturePrints(page);
    await logIn(page);

    await page.goto('/admin/print-station');
    await expect(page.getByTestId('pending-count')).toHaveText('1');
    await expect(
        page
            .getByRole('alert')
            .filter({ hasText: 'Esta PC no está imprimiendo' }),
    ).toBeVisible();
    await expect(page).toHaveTitle(/^\(1\) Estación de impresión/);
    expect(await printed()).toHaveLength(0);

    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect(page.getByTestId('pending-count')).toHaveText('0');
    await expect(page.getByTestId('station-state')).toHaveText('Imprimiendo');
    await expect(page.getByText('Impreso ·')).toBeVisible();

    const printedJob = page.getByRole('listitem').filter({
        has: page.getByText('Impreso ·'),
    });
    await expect(
        printedJob.getByText(/Comanda · Mostrador · TP-\d+/),
    ).toBeVisible();
    await expect(printedJob.getByText('3 × Bebida individual')).toBeVisible();

    const [ticket] = await printed();
    expect(await printed()).toHaveLength(1);
    expect(ticket).toContain('Mostrador');
    expect(ticket).toContain('Bebida individual');
    expect(ticket).toContain('Nota: Sin hielo');
    expect(ticket).not.toContain('$');
    expect(ticket).toContain('size: 80mm auto');
    await expect(page.getByRole('alert')).toHaveCount(0);

    // A reload keeps the station active and never prints the same job again.
    await page.reload();
    await expect(page.getByTestId('station-state')).toHaveText('Imprimiendo');
    await page.waitForTimeout(4000);
    expect(await printed()).toHaveLength(0);

    await page.getByRole('button', { name: 'Reimprimir' }).click();
    await expect.poll(async () => (await printed()).length).toBe(1);
    expect((await printed())[0]).toContain('Bebida individual');
    expect((await printed())[0]).not.toContain('REIMPRESIÓN');
    await expect(page.getByText(/reimpresión/)).toBeVisible();
});

test('la estación avisa si se pierde la sesión, la conexión o hay pendientes viejos', async ({
    page,
    context,
}) => {
    await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');
    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect(page.getByTestId('pending-count')).toHaveText('0');

    await page.route('**/admin/print-jobs/status', (route) =>
        route.fulfill({
            json: {
                data: {
                    pending: 4,
                    oldest_pending_seconds: 45,
                    unconfirmed: 1,
                    oldest_unconfirmed_seconds: 40,
                },
            },
        }),
    );
    await page.route('**/admin/print-jobs/claim', (route) =>
        route.fulfill({ json: { data: [] } }),
    );
    await expect(
        page.getByRole('alert').filter({ hasText: 'hace más de 30 segundos' }),
    ).toBeVisible();
    await expect(
        page
            .getByRole('alert')
            .filter({ hasText: 'Hay trabajos sin confirmar' }),
    ).toBeVisible();
    await expect(page.getByTestId('pending-count')).toHaveText('4');

    await page.unroute('**/admin/print-jobs/status');
    await page.route('**/admin/print-jobs/status', (route) => route.abort());
    await expect(
        page
            .getByRole('alert')
            .filter({ hasText: 'Sin conexión con el servidor' }),
    ).toBeVisible();

    await page.unroute('**/admin/print-jobs/status');
    await page.unroute('**/admin/print-jobs/claim');
    await context.clearCookies();
    const session = page
        .getByRole('alert')
        .filter({ hasText: 'Se cerró la sesión' });
    await expect(session).toBeVisible();
    await expect(
        session.getByRole('link', { name: 'Iniciar sesión' }),
    ).toHaveAttribute('href', '/login');
});

test('la estación imprime la cuenta con precio de docena sumando rondas y la leyenda', async ({
    page,
}) => {
    billTwoRoundsOfSaltenas();
    const printed = await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');
    await expect(page.getByTestId('pending-count')).toHaveText('3');
    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect(page.getByTestId('pending-count')).toHaveText('0');

    const documents = await printed();
    expect(documents).toHaveLength(3);
    const [firstRound, secondRound, bill] = documents;
    expect(firstRound).toContain('Mesa M1');
    expect(firstRound).toContain('Ronda 1');
    expect(secondRound).toContain('Ronda 2');
    expect(firstRound).not.toContain('$');
    expect(bill).toMatch(
        /<td>12 Salteña<\/td><td class="right">\$&nbsp;18\.000</,
    );
    expect(bill).not.toContain('1 docena');
    expect(bill).toMatch(/TOTAL<\/td><td class="right">\$&nbsp;18\.000</);
    // A bill whose subtotal equals its total shows the amount once, as TOTAL.
    expect(bill).not.toContain('Subtotal');
    expect(bill).toContain('Documento no válido como factura');
});

test('un acuse que falla no frena el resto de la tanda y se reintenta', async ({
    page,
}) => {
    createCounterOrder();
    createCounterOrder();
    const printed = await capturePrints(page);
    await logIn(page);
    let failedAcks = 0;
    await page.route('**/admin/print-jobs/*/printed', (route) => {
        if (failedAcks === 0) {
            failedAcks += 1;

            return route.abort();
        }

        return route.continue();
    });

    await page.goto('/admin/print-station');
    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();

    await expect.poll(async () => (await printed()).length).toBe(2);
    await expect(page.getByTestId('pending-count')).toHaveText('0');
    // The stored acknowledgement is retried on the next tick: nothing stays unconfirmed.
    await expect(page.getByText('Sin confirmar ·')).toHaveCount(0);
    await expect(page.getByText('Impreso ·')).toHaveCount(2);
    expect(failedAcks).toBe(1);
});

test('un pedido colgado termina en la alerta de conexión', async ({ page }) => {
    await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');
    await expect(page.getByTestId('pending-count')).toHaveText('0');

    // Never answered: the request times out instead of freezing the polling.
    await page.route('**/admin/print-jobs/status', () => undefined);
    await expect(
        page
            .getByRole('alert')
            .filter({ hasText: 'Sin conexión con el servidor' }),
    ).toBeVisible({ timeout: 20_000 });
});

test('una PC activada imprime desde cualquier pantalla del admin', async ({
    page,
}) => {
    const printed = await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');
    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect(page.getByTestId('station-state')).toHaveText('Imprimiendo');

    await page.goto('/admin/orders');
    createCounterOrder();

    await expect
        .poll(async () => (await printed()).length, { timeout: 15_000 })
        .toBe(1);
    expect((await printed())[0]).toContain('Mostrador');

    // Printed once: back on the station page the job is settled and nothing prints again.
    await page.goto('/admin/print-station');
    await expect(page.getByTestId('pending-count')).toHaveText('0');
    await expect(page.getByText('Impreso ·')).toBeVisible();
    await page.waitForTimeout(4000);
    expect(await printed()).toHaveLength(0);
});

test('una PC que no es estación no imprime fuera de la estación', async ({
    page,
}) => {
    const printed = await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/orders');
    createCounterOrder();

    await page.waitForTimeout(5000);
    expect(await printed()).toHaveLength(0);
});

test('una pestaña oculta no toma trabajos de la cola', async ({ page }) => {
    const printed = await capturePrints(page);
    await page.addInitScript(() => {
        window.localStorage.setItem('print-station.active', '1');
        Object.defineProperty(document, 'visibilityState', {
            configurable: true,
            get: () => 'hidden',
        });
    });
    await logIn(page);
    createCounterOrder();

    await page.goto('/admin/print-station');
    await expect(page.getByTestId('pending-count')).toHaveText('1');
    await page.waitForTimeout(5000);
    await expect(page.getByTestId('pending-count')).toHaveText('1');
    expect(await printed()).toHaveLength(0);
});

test('la estación imprime en papel de 58 mm cuando se elige y lo recuerda', async ({
    page,
}) => {
    createCounterOrder();
    const printed = await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');

    const narrow = page.getByRole('button', { name: 'Papel 58 mm' });
    await expect(
        page.getByRole('button', { name: 'Papel 80 mm' }),
    ).toHaveAttribute('aria-pressed', 'true');
    await narrow.click();
    await expect(narrow).toHaveAttribute('aria-pressed', 'true');

    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect.poll(async () => (await printed()).length).toBe(1);
    const [ticket] = await printed();
    expect(ticket).toContain('size: 58mm auto');
    expect(ticket).toContain('width: 44mm');
    expect(ticket).toContain('Bebida individual');

    await page.getByRole('button', { name: 'Imprimir prueba' }).click();
    await expect.poll(async () => (await printed()).length).toBe(2);
    expect((await printed())[1]).toContain('Papel de 58 mm');

    await page.reload();
    await expect(
        page.getByRole('button', { name: 'Papel 58 mm' }),
    ).toHaveAttribute('aria-pressed', 'true');
});

test('el detalle de un pedido imprime su cuenta con total y cobro', async ({
    page,
}) => {
    createCounterOrder();
    const printed = await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');
    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect.poll(async () => (await printed()).length).toBe(1);

    const order = tinker(
        'echo App\\Modules\\Orders\\Models\\Order::query()->latest("id")->value("public_id");',
    );
    await page.goto(`/admin/orders/${order}`);
    await expect(
        page.getByRole('button', { name: 'Imprimir cuenta' }),
    ).toBeVisible();

    // The receipt opened from the orders list prints too.
    await page.goto(`/admin/orders?order=${order}`);
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Imprimir cuenta' })
        .click();
    await expect(page.getByText('Cuenta enviada a la impresora')).toBeVisible();

    await expect
        .poll(async () => (await printed()).length, { timeout: 15_000 })
        .toBe(1);
    const [bill] = await printed();
    expect(bill).toContain('Mostrador');
    expect(bill).toContain('TOTAL');
    expect(bill).not.toContain('A COBRAR');
    expect(bill).toContain('Nota: Sin hielo');
});

test('la cuenta lista la docena combinada con sus gustos debajo y el precio una vez', async ({
    page,
}) => {
    billCombinedDozen();
    const printed = await capturePrints(page);
    await logIn(page);
    await page.goto('/admin/print-station');
    await page
        .getByRole('button', { name: 'Activar esta PC como estación' })
        .click();
    await expect.poll(async () => (await printed()).length).toBe(2);

    const bill = (await printed()).find((html) =>
        html.includes('Documento no válido como factura'),
    );
    expect(bill).toBeDefined();
    expect(bill).toMatch(
        /<tr class="line"><td>Docena combinada<\/td><td class="right">\$&nbsp;[\d.]+<\/td><\/tr>/,
    );
    expect(bill).toContain('<td colspan="2">- 6 Salteña</td>');
    expect(bill).toMatch(/<td colspan="2">- 6 Capres/i);
    expect(bill).not.toContain('12 Docena combinada');
    expect(bill).not.toContain(' × $');
});
