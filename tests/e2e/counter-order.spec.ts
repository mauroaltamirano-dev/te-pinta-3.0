import type { Page } from '@playwright/test';
import { expect, test } from './support/test';

test.beforeEach(({ page }, testInfo) => {
    void page;
    test.skip(
        testInfo.project.name !== 'chromium',
        'El pedido de mostrador se carga en la PC del local.',
    );
});

async function login(page: Page) {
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

test('un pedido de mostrador sin cliente queda neutral y en cola de impresión', async ({
    page,
}) => {
    await login(page);

    await page
        .getByRole('button', { name: 'Agregar 6 unidades de Salteña' })
        .click();
    const draft = page.locator('aside').filter({ hasText: 'Pedido actual' });
    await draft.getByRole('button', { name: 'Continuar' }).click();
    const continuation = page.getByRole('dialog');

    await continuation.getByRole('button', { name: 'Mostrador' }).click();
    // The customer section stays available but optional; an empty one is an anonymous counter order.
    await expect(continuation.getByText('(opcional)')).toBeVisible();
    await expect(continuation.getByLabel('Franja')).toHaveCount(0);
    await expect(continuation.getByLabel('Dirección de entrega')).toHaveCount(
        0,
    );

    await continuation
        .getByRole('button', { name: 'Confirmar pedido' })
        .click();
    const orderHeading = continuation.getByRole('heading', { name: /TP-\d+/ });
    await expect(orderHeading).toBeVisible();
    const orderId = (await orderHeading.textContent())?.trim();
    await page.goto(`/admin/orders/${orderId}`);
    await expect(page.getByText('Mostrador', { exact: true })).toBeVisible();
    await expect(page.getByText('sin cliente asociado')).toHaveCount(0);

    await page.goto('/admin/print-station');
    await expect(page.getByTestId('pending-count')).toHaveText('1');
});

test('un pedido de mostrador guarda un nombre de cliente opcional', async ({
    page,
}) => {
    await login(page);

    await page
        .getByRole('button', { name: 'Agregar 6 unidades de Salteña' })
        .click();
    const draft = page.locator('aside').filter({ hasText: 'Pedido actual' });
    await draft.getByRole('button', { name: 'Continuar' }).click();
    const continuation = page.getByRole('dialog');

    await continuation.getByRole('button', { name: 'Mostrador' }).click();
    await continuation.getByLabel('Nombre').fill('Walk-in Juana');

    await continuation
        .getByRole('button', { name: 'Confirmar pedido' })
        .click();
    const orderHeading = continuation.getByRole('heading', { name: /TP-\d+/ });
    await expect(orderHeading).toBeVisible();
    const orderId = (await orderHeading.textContent())?.trim();

    // The free name is kept as a snapshot and shown, without creating a linked customer profile.
    await page.goto(`/admin/orders/${orderId}`);
    await expect(page.getByText('Walk-in Juana')).toBeVisible();
    await expect(page.locator('a[href^="/admin/customers/"]')).toHaveCount(0);
});
