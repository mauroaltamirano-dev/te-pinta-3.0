<?php

namespace Tests\Feature\Products;

use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ConfigureProductInventoryConsumption;
use App\Modules\Inventory\Actions\CreateRecipe;
use App\Modules\Inventory\Actions\CreateRecipeVersion;
use App\Modules\Inventory\Actions\RecordInventoryTransaction;
use App\Modules\Inventory\Data\InventoryMovementData;
use App\Modules\Inventory\Data\InventoryTransactionData;
use App\Modules\Inventory\Data\RecipeIngredientData;
use App\Modules\Inventory\Data\RecipeVersionData;
use App\Modules\Inventory\Enums\InventorySourceType;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductSinglePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_well_stocked_consume_product_shows_components_stock_and_no_alert(): void
    {
        $owner = User::factory()->administrator()->create();
        $product = $this->product('Empanada de carne');
        $meat = $this->item('Empanada de carne terminada', 'unit', 'count');
        $this->receive($owner, $meat, '32');
        $this->configure($owner, $product, [$this->consumeComponent($meat, '1')]);

        $this->actingAs($owner)->get($this->path($product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/show')
                ->where('product.id', $product->id)
                ->where('consumption.configured', true)
                ->where('consumption.mode', 'consume')
                ->where('consumption.components.0.item_name', 'Empanada de carne terminada')
                ->where('consumption.components.0.per_unit_quantity', '1.000000')
                ->where('consumption.components.0.stock_quantity', '32.000000')
                ->where('consumption.components.0.is_negative', false)
                ->where('sales_stock.kind', 'counted')
                ->where('sales_stock.units', '32')
                ->where('alerts', []));
    }

    public function test_already_negative_component_balance_shows_a_negative_alert(): void
    {
        $owner = User::factory()->administrator()->create();
        $product = $this->product('Empanada de pollo');
        $item = $this->item('Pollo terminado', 'unit', 'count');
        $this->receive($owner, $item, '5');
        $this->move($owner, $item, '-8'); // outflow with no cost: balance -3
        $this->configure($owner, $product, [$this->consumeComponent($item, '1')]);

        $this->actingAs($owner)->get($this->path($product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('consumption.components.0.stock_quantity', '-3.000000')
                ->where('consumption.components.0.is_negative', true)
                ->where('alerts.0.kind', 'negative')
                ->where('alerts.0.item_name', 'Pollo terminado'));
    }

    public function test_depleted_component_warns_that_a_sale_would_drive_stock_negative(): void
    {
        $owner = User::factory()->administrator()->create();
        $product = $this->product('Tarta');
        $item = $this->item('Masa de tarta', 'unit', 'count');
        // No receipt at all: balance stays 0, so selling one unit would drive it negative.
        $this->configure($owner, $product, [$this->consumeComponent($item, '1')]);

        $this->actingAs($owner)->get($this->path($product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sales_stock.units', '0')
                ->where('alerts.0.kind', 'insufficient')
                ->where('alerts.0.item_name', 'Masa de tarta'));
    }

    public function test_shows_producing_recipe_with_output_and_ingredient_stock(): void
    {
        $owner = User::factory()->administrator()->create();
        $product = $this->product('Empanada criolla');
        $finished = $this->item('Criolla terminada', 'unit', 'count', output: true);
        $flour = $this->item('Masa', 'g', 'weight', input: true);
        $this->receive($owner, $finished, '24');
        $this->receive($owner, $flour, '1000');
        $this->configure($owner, $product, [$this->consumeComponent($finished, '1')]);

        $recipe = app(CreateRecipe::class)->execute('Armado criolla', $owner->id);
        app(CreateRecipeVersion::class)->execute($recipe->id, new RecipeVersionData(
            $finished->id, $this->unit('unit')->id, '24',
            [new RecipeIngredientData($flour->id, $this->unit('g')->id, '70')], false,
        ), $owner->id);

        $this->actingAs($owner)->get($this->path($product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recipes.0.name', 'Armado criolla')
                ->where('recipes.0.recipe_id', $recipe->id)
                ->where('recipes.0.output.item_name', 'Criolla terminada')
                ->where('recipes.0.output.stock_quantity', '24.000000')
                ->where('recipes.0.ingredients.0.item_name', 'Masa')
                ->where('recipes.0.ingredients.0.stock_quantity', '1000.000000'));
    }

    public function test_degrades_when_the_product_has_no_consumption_definition(): void
    {
        $owner = User::factory()->administrator()->create();
        $product = $this->product('Sin definir');

        $this->actingAs($owner)->get($this->path($product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/show')
                ->where('consumption.configured', false)
                ->where('consumption.mode', null)
                ->where('consumption.components', [])
                ->where('recipes', [])
                ->where('alerts', []));
    }

    public function test_no_inventory_mode_is_shown_without_an_alert(): void
    {
        $owner = User::factory()->administrator()->create();
        $product = $this->product('Gaseosa');
        app(ConfigureProductInventoryConsumption::class)->execute($product->id, 'no_inventory', [], $owner->id);

        $this->actingAs($owner)->get($this->path($product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('consumption.configured', true)
                ->where('consumption.mode', 'no_inventory')
                ->where('consumption.components', [])
                ->where('sales_stock.kind', 'untracked')
                ->where('alerts', []));
    }

    public function test_missing_product_is_not_found(): void
    {
        $this->actingAs(User::factory()->administrator()->create())
            ->get('/admin/settings/products/999999')->assertNotFound();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $product = $this->product('Privado');

        $this->get($this->path($product))->assertRedirect('/login');
    }

    private function path(Product $product): string
    {
        return "/admin/settings/products/{$product->id}";
    }

    private function product(string $name): Product
    {
        $slug = Str::slug($name);
        $category = Category::query()->create(['name' => $name, 'slug' => $slug]);

        return Product::query()->create(['category_id' => $category->id, 'name' => $name, 'slug' => $slug, 'pricing_family' => 'unit', 'unit_price' => 3000, 'half_dozen_price' => 3000, 'dozen_price' => 3000, 'is_available' => true]);
    }

    private function item(string $name, string $unitCode, string $family, bool $output = false, bool $input = false): InventoryItem
    {
        $unit = $this->unit($unitCode);
        $category = InventoryCategory::query()->create(['name' => $name]);

        return InventoryItem::query()->create(['inventory_category_id' => $category->id, 'name' => $name, 'tracks_stock' => true, 'unit_family' => $family, 'base_unit_id' => $unit->id, 'default_input_unit_id' => $unit->id, 'quantity_precision' => 6, 'is_active' => true, 'order_consumption_enabled' => ! $input, 'production_output_enabled' => $output, 'recipe_input_enabled' => $input]);
    }

    private function unit(string $code): InventoryUnit
    {
        return InventoryUnit::query()->where('code', $code)->sole();
    }

    /** @return array{inventory_item_id:int, quantity:string, unit_id:int} */
    private function consumeComponent(InventoryItem $item, string $quantity): array
    {
        return ['inventory_item_id' => $item->id, 'quantity' => $quantity, 'unit_id' => $item->base_unit_id];
    }

    /** @param list<array{inventory_item_id:int, quantity:string, unit_id:int}> $components */
    private function configure(User $owner, Product $product, array $components): void
    {
        app(ConfigureProductInventoryConsumption::class)->execute($product->id, 'consume', $components, $owner->id);
    }

    private function receive(User $owner, InventoryItem $item, string $quantity): void
    {
        $this->record($owner, $item, $quantity, 7500);
    }

    private function move(User $owner, InventoryItem $item, string $quantity): void
    {
        $this->record($owner, $item, $quantity, null);
    }

    private function record(User $owner, InventoryItem $item, string $quantity, ?int $cost): void
    {
        app(RecordInventoryTransaction::class)->execute(new InventoryTransactionData(InventoryTransactionType::Adjustment, CarbonImmutable::today(), [new InventoryMovementData($item->id, $quantity, $cost)], InventorySourceType::Adjustment, (string) Str::uuid()), $owner->id);
    }
}
