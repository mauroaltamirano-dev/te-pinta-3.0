import { expect, test } from './support/test';

test('recipe and production histories match the inventory workspace', async ({
    page,
}) => {
    await page.goto('/login');
    await page
        .getByLabel('Correo electrónico')
        .fill('playwright-admin@example.test');
    await page.locator('#password').fill('playwright-password');
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await expect(page).toHaveURL(/\/admin$/);

    for (const [path, title, action] of [
        ['recipes', 'Recetas', 'Crear receta'],
        ['production', 'Producción', 'Registrar producción'],
    ]) {
        await page.goto(`/admin/inventory/${path}`);
        const region = page.getByRole('region', { name: title, exact: true });
        await expect(region.getByRole('heading', { level: 1 })).toHaveText(
            title,
        );
        await expect(
            region.getByRole('navigation', { name: 'migas de pan' }),
        ).toBeVisible();
        const link = region
            .locator('header')
            .getByRole('link', { name: action, exact: true });
        await expect(link).toHaveAttribute(
            'href',
            `/admin/inventory/${path}/create`,
        );
        expect((await link.boundingBox())!.height).toBeGreaterThanOrEqual(44);
    }
});
