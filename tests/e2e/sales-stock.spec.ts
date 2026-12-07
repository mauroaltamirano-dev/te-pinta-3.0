import { execFileSync } from 'node:child_process';
import { expect, test } from './support/test';

test('Vender refreshes the available units in place without changing the draft', async ({
    page,
}) => {
    const id = Number(
        execFileSync(
            'php',
            [
                'artisan',
                'tinker',
                '--execute',
                String.raw`echo App\Modules\Products\Models\Product::where('slug', 'saltena')->value('id');`,
            ],
            {
                env: {
                    ...process.env,
                    APP_ENV: 'testing',
                    DB_DATABASE:
                        process.env.PLAYWRIGHT_DB_DATABASE ??
                        'testing_playwright',
                    DB_URL: '',
                },
            },
        )
            .toString()
            .trim(),
    );
    expect(id).toBeGreaterThan(0);
    let units = '32';
    let unreachable = false;

    await page.route('**/admin/inventory/sales-stock', (route) =>
        unreachable
            ? route.fulfill({ status: 503 })
            : route.fulfill({
                  json: { data: [{ product_id: id, kind: 'counted', units }] },
              }),
    );

    await page.goto('/login');
    await page
        .getByLabel('Correo electrónico')
        .fill('playwright-admin@example.test');
    await page.locator('#password').fill('playwright-password');
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await expect(page).toHaveURL(/\/admin$/);
    const card = page.getByRole('article').filter({ hasText: 'Salteña' });
    await expect(
        card.getByText('32 disponibles', { exact: true }),
    ).toBeVisible();
    await card
        .getByRole('button', {
            name: 'Agregar 1 unidad de Salteña',
            exact: true,
        })
        .click();
    units = '31';
    await expect(card.getByText('31 disponibles', { exact: true })).toBeVisible(
        {
            timeout: 12_000,
        },
    );
    const isMobile = (page.viewportSize()?.width ?? 0) < 1024;

    if (isMobile) {
        await page.getByRole('button', { name: /^Pedido/ }).click();
    }

    const draft = isMobile
        ? page.getByRole('dialog')
        : page.locator('aside').filter({ hasText: 'Pedido actual' });
    await expect(draft.getByText('Salteña', { exact: true })).toBeVisible();

    if (isMobile) {
        await page.keyboard.press('Escape');
    }

    unreachable = true;
    await expect(page.getByText('No se pudo actualizar el stock.')).toBeVisible(
        {
            timeout: 12_000,
        },
    );
    await expect(
        card.getByText('31 disponibles', { exact: true }),
    ).toBeVisible();
});
