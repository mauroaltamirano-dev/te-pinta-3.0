import { execFileSync } from 'node:child_process';
import type { Locator, Page } from '@playwright/test';
import { formatMoney } from '@/lib/format';
import { expect, test } from './support/test';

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

async function addProduct(page: Page, name: string, times = 1) {
    const unitButton = page
        .getByRole('button', {
            name: `Agregar 1 unidad de ${name}`,
            exact: true,
        })
        .first();

    for (let click = 0; click < times; click += 1) {
        await unitButton.click();
    }
}

async function openDraftOnMobile(page: Page) {
    if ((page.viewportSize()?.width ?? 0) < 1024) {
        await page.getByRole('button', { name: /^Pedido/ }).click();
    }
}

function draftPanel(page: Page): Page | Locator {
    return (page.viewportSize()?.width ?? 0) < 1024
        ? page.getByRole('dialog')
        : page.locator('aside').filter({ hasText: 'Pedido actual' });
}

function countOrderPosts(page: Page) {
    let count = 0;
    page.on('request', (request) => {
        if (
            request.method() === 'POST' &&
            new URL(request.url()).pathname === '/admin/orders'
        ) {
            count += 1;
        }
    });

    return () => count;
}

async function captureCopiedOrderDetail(page: Page) {
    await page.evaluate(() => {
        const target = window as Window & { copiedOrderDetail?: string };
        target.copiedOrderDetail = '';
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: {
                writeText: async (value: string) => {
                    target.copiedOrderDetail = value;
                },
            },
        });
    });
}

async function changeDraftPricing(
    page: Page,
    action: () => Promise<void>,
): Promise<{
    products_cooked_subtotal: number;
    raw_discount: number;
    discountable_subtotal: number;
    discount_amount: number;
    shipping_fee: number;
    rounding_adjustment: number;
    total: number;
}> {
    const preview = page.waitForResponse((response) => {
        const request = response.request();

        return (
            request.method() === 'POST' &&
            new URL(response.url()).pathname ===
                '/admin/orders/price-preview' &&
            response.ok()
        );
    });

    await action();

    return (
        (await (await preview).json()) as {
            data: {
                products_cooked_subtotal: number;
                raw_discount: number;
                discountable_subtotal: number;
                discount_amount: number;
                shipping_fee: number;
                rounding_adjustment: number;
                total: number;
            };
        }
    ).data;
}

function setDeliveryFee(fee: number): number {
    const code = `$s = App\\Modules\\Orders\\Models\\OrderSetting::where('key', 'delivery_fee')->firstOrFail(); echo $s->integer_value; $s->update(['integer_value' => ${fee}]);`;

    return Number(
        execFileSync('php', ['artisan', 'tinker', '--execute', code], {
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
            .trim(),
    );
}

test.describe.configure({ mode: 'serial' });
test.beforeEach(({ page }, testInfo) => {
    void page;
    test.skip(
        testInfo.project.name !== 'chromium',
        'El recorrido operativo de Quick Order se cubre en el viewport prioritario de escritorio.',
    );
});

test('Quick Order edita el borrador, previsualiza pricing del backend y crea exactamente un pedido', async ({
    page,
}) => {
    await logIn(page);
    const orderPostCount = countOrderPosts(page);

    const dozen = page.getByRole('button', {
        name: 'Agregar 12 unidades de Salteña',
    });
    const halfDozen = page.getByRole('button', {
        name: 'Agregar 6 unidades de Salteña',
    });
    const unit = page.getByRole('button', {
        name: 'Agregar 1 unidad de Salteña',
    });
    const productCard = dozen.locator('xpath=ancestor::article[1]');

    await expect(productCard).toContainText('Desde · docena cocinada');
    await expect(productCard).toContainText('$ 18.000');
    await expect(dozen).toHaveText('12');
    await expect(halfDozen).toHaveText('6');
    await expect(unit).toHaveText('1');
    await expect(dozen).toHaveCSS('background-color', 'rgb(244, 229, 226)');
    expect(
        await dozen.evaluate((button) => {
            const card = button.closest('article');

            return Boolean(
                card &&
                button.getBoundingClientRect().bottom <=
                    card.getBoundingClientRect().bottom,
            );
        }),
    ).toBe(true);
    await page.screenshot({
        path: 'storage/app/admin-quick-order-catalog.png',
        fullPage: true,
        animations: 'disabled',
    });
    await dozen.click();
    await halfDozen.click();
    await unit.click();
    await addProduct(page, 'Humita Tucumana');
    await openDraftOnMobile(page);
    const draft = draftPanel(page);

    await expect(draft.getByLabel('Cantidad de Salteña: 19')).toBeVisible();
    await draft
        .getByRole('button', { name: 'Quitar una unidad de Salteña' })
        .click();
    await expect(draft.getByLabel('Cantidad de Salteña: 18')).toBeVisible();
    await draft
        .getByRole('button', {
            name: 'Agregar una unidad de Salteña',
            exact: true,
        })
        .click();
    await expect(draft.getByLabel('Cantidad de Salteña: 19')).toBeVisible();
    await draft
        .getByRole('button', { name: 'Eliminar Humita Tucumana del pedido' })
        .click();
    await expect(
        draft.getByLabel('Cantidad de Humita Tucumana: 1'),
    ).toHaveCount(0);

    await expect(draft.getByText('Productos cocinados')).toBeVisible();
    await expect(
        draft.getByText('Total', { exact: true }).first(),
    ).toBeVisible();
    await draft.getByRole('button', { name: 'Continuar' }).click();

    const continuation = page.getByRole('dialog');
    await expect(
        continuation.getByRole('heading', { name: 'Completar pedido' }),
    ).toBeVisible();
    const dateTrigger = continuation.getByRole('button', {
        name: /\d{2}\/\d{2}\/\d{4}/,
    });
    await dateTrigger.click();
    const calendar = page.locator('[data-slot="popover-content"]');
    await expect(calendar).toHaveCSS('background-color', 'rgb(238, 241, 245)');
    await expect(calendar.locator('[data-selected-single="true"]')).toHaveCSS(
        'background-color',
        'rgb(184, 79, 63)',
    );
    await page.screenshot({
        path: 'storage/app/admin-order-calendar.png',
        fullPage: true,
        animations: 'disabled',
    });
    await page.keyboard.press('Escape');

    const deliveryPeriod = continuation.getByLabel('Franja');
    await expect(deliveryPeriod).toHaveText('Noche');
    await expect(deliveryPeriod).toHaveCSS(
        'background-color',
        'rgb(247, 248, 250)',
    );
    await deliveryPeriod.click();
    await expect(page.getByRole('listbox')).toHaveCSS(
        'background-color',
        'rgb(238, 241, 245)',
    );
    await page.getByRole('option', { name: 'Noche', exact: true }).click();

    const customerSearch = continuation.getByLabel('Buscar cliente');
    await customerSearch.fill('5555');
    await expect(
        continuation.getByRole('button', { name: /Cliente habitual/ }),
    ).toBeVisible();
    await customerSearch.fill('habitual');
    const customerMatch = continuation.getByRole('button', {
        name: /Cliente habitual/,
    });
    await expect(customerMatch).toBeVisible();
    await customerMatch.click();

    const raw = continuation.getByRole('checkbox', {
        name: 'Entregar crudas',
    });
    await expect(raw).not.toBeChecked();
    await expect(continuation.getByText('Productos cocinados')).toBeVisible();
    const rawQuote = await changeDraftPricing(page, () => raw.click());
    await expect(raw).toBeChecked();
    expect(rawQuote.products_cooked_subtotal).toBeGreaterThan(0);
    expect(rawQuote.raw_discount).toBeGreaterThan(0);
    await expect(
        continuation.getByText('Descuento por preparación en crudo'),
    ).toBeVisible();
    await expect(continuation.getByText(/recargo por cocción/i)).toHaveCount(0);
    await page.screenshot({
        path: 'storage/app/admin-quick-order-continuation.png',
        fullPage: true,
        animations: 'disabled',
    });
    await continuation
        .getByRole('button', { name: 'Agregar un adicional Lactonesa' })
        .click();
    await continuation.getByRole('button', { name: 'Envío' }).click();
    await expect(continuation.getByLabel('Dirección de entrega')).toHaveValue(
        'Av. Siempre Viva 123',
    );
    await continuation
        .getByLabel('Dirección de entrega')
        .fill('Calle del pedido 456');
    await continuation.getByRole('button', { name: 'Retiro en local' }).click();
    await continuation.getByRole('button', { name: 'Envío' }).click();
    await expect(continuation.getByLabel('Dirección de entrega')).toHaveValue(
        'Calle del pedido 456',
    );

    await changeDraftPricing(page, () =>
        continuation
            .getByText('Aplicar descuento', { exact: true })
            .locator('..')
            .getByRole('checkbox')
            .click(),
    );
    const percentageQuote = await changeDraftPricing(page, () =>
        continuation.getByLabel('Porcentaje', { exact: true }).fill('10'),
    );
    expect(percentageQuote.discount_amount).toBe(
        Math.round(percentageQuote.discountable_subtotal * 0.1),
    );
    expect(percentageQuote.total).toBe(
        percentageQuote.discountable_subtotal -
            percentageQuote.discount_amount +
            percentageQuote.shipping_fee +
            percentageQuote.rounding_adjustment,
    );
    expect(percentageQuote.total % 100).toBe(0);
    await expect(
        continuation.getByText(
            'Se aplica a productos y adicionales. El envío no se descuenta.',
        ),
    ).toBeVisible();

    await changeDraftPricing(page, () =>
        continuation.getByRole('button', { name: 'Retiro en local' }).click(),
    );
    const zeroTotalQuote = await changeDraftPricing(page, () =>
        continuation.getByLabel('Porcentaje', { exact: true }).fill('100'),
    );
    expect(zeroTotalQuote.total).toBe(0);
    const noPaymentRequired = continuation
        .getByText('No requiere pago — total $0')
        .locator('..');
    await expect(noPaymentRequired.getByRole('checkbox')).toBeDisabled();

    await changeDraftPricing(page, () =>
        continuation.getByRole('button', { name: 'Envío' }).click(),
    );
    await changeDraftPricing(page, () =>
        continuation.getByLabel('Porcentaje', { exact: true }).fill('10'),
    );

    await changeDraftPricing(page, async () => {
        await continuation.getByLabel('Tipo de descuento').click();
        await expect(page.getByRole('listbox')).toHaveCSS(
            'background-color',
            'rgb(238, 241, 245)',
        );
        await page
            .getByRole('option', { name: 'Monto fijo', exact: true })
            .click();
    });
    const fixedQuote = await changeDraftPricing(page, () =>
        continuation.getByLabel('Monto en pesos').fill('1000'),
    );
    expect(fixedQuote.discount_amount).toBe(1000);
    expect(fixedQuote.total).toBe(
        fixedQuote.discountable_subtotal -
            1000 +
            fixedQuote.shipping_fee +
            fixedQuote.rounding_adjustment,
    );

    await continuation
        .getByText('No pagado', { exact: true })
        .locator('..')
        .getByRole('checkbox')
        .click();
    await expect(
        continuation.getByText('Pagado', { exact: true }),
    ).toBeVisible();
    const confirm = continuation.getByRole('button', {
        name: 'Confirmar pedido',
    });
    await expect(confirm).toBeDisabled();
    await continuation.getByLabel('Medio de pago').click();
    await expect(page.getByRole('listbox')).toHaveCSS(
        'background-color',
        'rgb(238, 241, 245)',
    );
    await page.getByRole('option', { name: 'Efectivo', exact: true }).click();
    await expect(confirm).toBeEnabled();
    await continuation
        .getByText('Pagado', { exact: true })
        .locator('..')
        .getByRole('checkbox')
        .click();
    await expect(continuation.getByLabel('Medio de pago')).toHaveCount(0);
    await expect(confirm).toBeEnabled();
    await continuation
        .getByText('No pagado', { exact: true })
        .locator('..')
        .getByRole('checkbox')
        .click();
    await expect(confirm).toBeDisabled();
    await continuation.getByLabel('Medio de pago').click();
    await page
        .getByRole('option', { name: 'Transferencia', exact: true })
        .click();
    await expect(confirm).toBeEnabled();
    await confirm.click();

    const orderHeading = continuation.getByRole('heading', { name: /TP-\d+/ });
    await expect(orderHeading).toBeVisible();
    const orderId = (await orderHeading.textContent())?.trim();
    expect(orderId).toMatch(/^TP-\d+$/);
    expect(orderPostCount()).toBe(1);
    await expect(
        continuation.getByTestId('quick-order-success-ticket'),
    ).toContainText(orderId ?? '');
    await captureCopiedOrderDetail(page);
    await continuation.getByRole('button', { name: 'Copiar detalle' }).click();
    await expect(
        continuation.getByRole('button', { name: 'Detalle copiado' }),
    ).toBeVisible();
    const copied = await page.evaluate(
        () =>
            (window as Window & { copiedOrderDetail?: string })
                .copiedOrderDetail ?? '',
    );
    expect(copied).toContain(`🧾 *PEDIDO ${orderId}*`);
    expect(copied).toContain('👤 *Cliente:* Cliente habitual');
    await expect(
        continuation.getByRole('link', { name: 'Ver pedido' }),
    ).toHaveAttribute('href', `/admin/orders/${orderId}`);
    await page.screenshot({
        path: 'storage/app/admin-quick-order-success.png',
        fullPage: true,
    });

    await page.goto('/admin/orders');
    await expect(page.getByRole('button', { name: orderId })).toHaveCount(1);
});

test('cerrar o cancelar la continuación conserva el borrador y no persiste datos', async ({
    page,
}) => {
    await logIn(page);
    const orderPostCount = countOrderPosts(page);

    await addProduct(page, 'Salteña', 2);
    await openDraftOnMobile(page);
    let draft = draftPanel(page);
    await expect(draft.getByText('Productos cocinados')).toBeVisible();
    await draft.getByRole('button', { name: 'Continuar' }).click();
    await page
        .getByRole('dialog')
        .getByLabel('Nombre')
        .fill('No persistir cierre');
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Volver al catálogo' })
        .click();

    await openDraftOnMobile(page);
    draft = draftPanel(page);
    await expect(draft.getByLabel('Cantidad de Salteña: 2')).toBeVisible();
    await draft.getByRole('button', { name: 'Continuar' }).click();
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Cancelar' })
        .click();

    await openDraftOnMobile(page);
    draft = draftPanel(page);
    await expect(draft.getByLabel('Cantidad de Salteña: 2')).toBeVisible();
    expect(orderPostCount()).toBe(0);
    await page.goto('/admin/orders');
    await expect(page.getByText('No persistir cierre')).toHaveCount(0);
});

test('la dirección del cliente nuevo se sincroniza sin sobrescribir una dirección manual del pedido', async ({
    page,
}) => {
    await logIn(page);
    await addProduct(page, 'Salteña');
    await openDraftOnMobile(page);
    await draftPanel(page).getByRole('button', { name: 'Continuar' }).click();

    const continuation = page.getByRole('dialog');
    await continuation.getByRole('button', { name: 'Envío' }).click();
    const customerAddress = continuation.getByRole('textbox', {
        name: 'Dirección',
        exact: true,
    });
    await customerAddress.pressSequentially('San Martín 1234');
    await expect(continuation.getByLabel('Dirección de entrega')).toHaveValue(
        'San Martín 1234',
    );

    await continuation
        .getByLabel('Dirección de entrega')
        .fill('Dirección exclusiva del pedido');
    await customerAddress.fill('');
    await customerAddress.pressSequentially('San Martín 9999');
    await expect(continuation.getByLabel('Dirección de entrega')).toHaveValue(
        'Dirección exclusiva del pedido',
    );
});

test('descartar limpia el borrador sin persistir un pedido', async ({
    page,
}) => {
    await logIn(page);
    const orderPostCount = countOrderPosts(page);

    await addProduct(page, 'Salteña');
    await openDraftOnMobile(page);
    const draft = draftPanel(page);
    await expect(draft.getByLabel('Cantidad de Salteña: 1')).toBeVisible();
    await draft.getByRole('button', { name: 'Descartar pedido' }).click();

    await expect(draft.getByText('El pedido está vacío')).toBeVisible();
    await expect(
        draft.getByRole('button', { name: 'Continuar' }),
    ).toBeDisabled();
    expect(orderPostCount()).toBe(0);
});

test('Pedido rápido crea un retiro pendiente y permite completarlo al elegir una franja', async ({
    page,
}) => {
    await logIn(page);
    const orderPostCount = countOrderPosts(page);

    await addProduct(page, 'Salteña', 2);
    await openDraftOnMobile(page);
    const draft = draftPanel(page);
    await expect(draft.getByLabel('Cantidad de Salteña: 2')).toBeVisible();
    const quickButton = draft.getByRole('button', {
        name: 'Pedido rápido',
        exact: true,
    });
    await expect(quickButton).toBeEnabled();
    await quickButton.click();

    await expect(
        page.getByText('Pedido rápido creado · pendiente de confirmar.', {
            exact: false,
        }),
    ).toBeVisible();
    await expect(page.getByTestId('quick-order-success-ticket')).toBeVisible();
    expect(orderPostCount()).toBe(1);

    await page.getByRole('link', { name: 'Ver pedido' }).click();
    await expect(page).toHaveURL(/\/admin\/orders\/TP-\d{6}$/);
    await expect(page.getByText('Sin cliente asociado').first()).toBeVisible();

    const detailPath = new URL(page.url()).pathname;
    await page.getByRole('link', { name: 'Editar pedido' }).click();
    await page.getByLabel('Nombre', { exact: true }).fill('Cliente de prueba');
    await page.getByRole('button', { name: 'Envío', exact: true }).click();
    await page.getByLabel('Dirección de entrega').fill('Calle de prueba 123');

    const period = page.getByRole('combobox', { name: 'Franja' });
    const save = page.getByRole('button', { name: 'Guardar cambios' });
    const periodError = 'El campo franja de entrega es obligatorio.';
    await expect(period).toHaveText('Elegí una franja');
    await expect(period).toHaveAttribute('aria-required', 'true');
    await save.click();
    await expect(page).toHaveURL(`${detailPath}/edit`);
    await expect(
        page.getByRole('alert').filter({ hasText: periodError }),
    ).toBeVisible();
    await expect(period).toHaveText('Elegí una franja');
    await expect(period).toHaveAttribute('aria-invalid', 'true');
    await expect(period).toHaveAccessibleDescription(periodError);

    await period.click();
    await page.getByRole('option', { name: 'Noche', exact: true }).click();
    await expect(period).not.toHaveAttribute('aria-invalid', 'true');
    await save.click();
    await expect(page).toHaveURL(detailPath);

    await page.getByRole('link', { name: 'Editar pedido' }).click();
    await expect(
        page.getByText('Cliente de prueba', { exact: true }),
    ).toBeVisible();
    await expect(page.getByLabel('Dirección de entrega')).toHaveValue(
        'Calle de prueba 123',
    );
    await expect(period).toHaveText('Noche');
});

test('Pedido rápido después de elegir Envío y volver se cotiza y se crea como retiro', async ({
    page,
}) => {
    const previousFee = setDeliveryFee(1500);

    try {
        await logIn(page);
        await addProduct(page, 'Salteña', 2);
        await openDraftOnMobile(page);
        const draft = draftPanel(page);
        await expect(draft.getByLabel('Cantidad de Salteña: 2')).toBeVisible();
        await draft.getByRole('button', { name: 'Continuar' }).click();

        const continuation = page.getByRole('dialog');
        const deliveryQuote = await changeDraftPricing(page, () =>
            continuation.getByRole('button', { name: 'Envío' }).click(),
        );
        expect(deliveryQuote.shipping_fee).toBeGreaterThan(0);

        const pickupQuote = await changeDraftPricing(page, () =>
            continuation
                .getByRole('button', { name: 'Volver al catálogo' })
                .click(),
        );
        expect(pickupQuote.shipping_fee).toBe(0);
        await openDraftOnMobile(page);
        await expect(draft.getByTestId('order-total')).toHaveText(
            formatMoney(pickupQuote.total),
        );

        const created = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                new URL(response.url()).pathname === '/admin/orders',
        );
        await draft
            .getByRole('button', { name: 'Pedido rápido', exact: true })
            .click();
        const order = (
            (await (await created).json()) as {
                data: { total: number; status: string };
            }
        ).data;
        expect([order.status, order.total]).toEqual([
            'pending_confirmation',
            pickupQuote.total,
        ]);
    } finally {
        setDeliveryFee(previousFee);
    }
});

test('"Todas" agrupa por categoría y las tarjetas suman o restan del borrador compartido', async ({
    page,
}) => {
    await logIn(page);

    // "Todas" (default): one clear header per category, ordered by category sort_order.
    await expect(
        page.getByRole('heading', { name: 'Clásicas', level: 3 }),
    ).toBeVisible();
    await expect(
        page.getByRole('heading', { name: 'Especiales', level: 3 }),
    ).toBeVisible();
    const headerOrder = await page.evaluate(() => {
        const headers = Array.from(document.querySelectorAll('h3')).map(
            (node) => node.textContent ?? '',
        );

        return {
            clasicas: headers.findIndex((text) => text.includes('Clásicas')),
            especiales: headers.findIndex((text) =>
                text.includes('Especiales'),
            ),
        };
    });
    // Clásicas (sort_order 10) renders before Especiales (sort_order 20).
    expect(headerOrder.clasicas).toBeGreaterThanOrEqual(0);
    expect(headerOrder.especiales).toBeGreaterThan(headerOrder.clasicas);

    // Adding from the product card (not the right panel) updates the shared draft.
    const card = page.getByRole('article').filter({ hasText: 'Salteña' });
    await card
        .getByRole('button', {
            name: 'Agregar 1 unidad de Salteña',
            exact: true,
        })
        .click();
    await openDraftOnMobile(page);
    const draft = draftPanel(page);
    await expect(draft.getByLabel('Cantidad de Salteña: 1')).toBeVisible();

    // The card minus control removes from the same draft, so both stay in sync.
    if ((page.viewportSize()?.width ?? 0) < 1024) {
        await page.keyboard.press('Escape');
    }

    await card
        .getByRole('button', {
            name: 'Quitar una unidad de Salteña',
            exact: true,
        })
        .click();
    await openDraftOnMobile(page);
    await expect(
        draftPanel(page).getByLabel('Cantidad de Salteña: 1'),
    ).toHaveCount(0);
});
