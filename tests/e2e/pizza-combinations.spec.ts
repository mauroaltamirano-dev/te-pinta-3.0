import { execFileSync } from 'node:child_process';
import { expect, test } from './support/test';

test('staff adds one explicitly paired pizza at half of each whole price', async ({
    page,
}) => {
    execFileSync(
        'php',
        [
            'artisan',
            'tinker',
            '--execute',
            String.raw`
        $category = App\Modules\Products\Models\Category::create(['name' => 'Pizzas', 'slug' => 'pizzas', 'sort_order' => 90, 'is_active' => true]);
        $product = function ($name, $price, $whole = null) use ($category) {
            return App\Modules\Products\Models\Product::create(['category_id' => $category->id, 'pricing_family' => 'unit', 'name' => $name, 'slug' => Illuminate\Support\Str::slug($name), 'unit_price' => $price, 'half_dozen_price' => $price, 'dozen_price' => $price, 'sort_order' => 1, 'is_available' => true, 'pizza_whole_product_id' => $whole?->id]);
        };
        $product('Media muzza', 10000, $product('Muzza', 16000));
        $product('Media especial', 11000, $product('Especial', 18000));
    `,
        ],
        { stdio: 'pipe' },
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
    await page.goto('/admin/orders/create');
    await page.getByLabel('Primera media').click();
    await page.getByRole('option', { name: 'Media muzza' }).click();
    await page.getByLabel('Segunda media').click();
    await page.getByRole('option', { name: 'Media especial' }).click();
    await page.getByRole('button', { name: 'Agregar pizza combinada' }).click();
    await expect(
        page.getByText('1 × Pizza combinada', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/17[.\s]000/).first()).toBeVisible();
    await page.getByRole('button', { name: 'Quitar pizza combinada' }).click();
    await expect(
        page.getByText('1 × Pizza combinada', { exact: true }),
    ).toHaveCount(0);
});
