<?php

namespace Tests\Feature\Management;

use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Management\Actions\CreatePurchase;
use App\Modules\Management\Actions\ReversePurchase;
use App\Modules\Management\Data\PurchaseData;
use App\Modules\Management\Data\PurchaseLineData;
use App\Modules\Management\Data\ReversalData;
use App\Modules\Management\Enums\PurchasePriceMode;
use App\Modules\Management\Models\Wallet;
use App\Modules\Management\Queries\BuildProductPurchaseReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProductPurchaseReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_aggregates_purchases_per_item_excluding_reversed_and_out_of_period(): void
    {
        $admin = User::factory()->administrator()->create();
        $wallet = Wallet::query()->create(['name' => 'Caja', 'sort_order' => 1]);
        $unit = InventoryUnit::query()->where('code', 'unit')->sole();
        $category = InventoryCategory::query()->create(['name' => 'Compras']);

        $flour = $this->item($category->id, $unit->id, 'Harina');
        $cheese = $this->item($category->id, $unit->id, 'Queso');

        // Two in-period purchases of flour (3 + 1 units; 6000 + 2000 spend) and one of cheese.
        app(CreatePurchase::class)->execute(new PurchaseData(
            (string) Str::uuid(), $wallet->id, CarbonImmutable::parse('2026-08-10'), 'Proveedor', 'Compra 1', 0,
            [
                new PurchaseLineData($flour->id, null, $unit->id, '3', PurchasePriceMode::Total, 6_000),
                new PurchaseLineData($cheese->id, null, $unit->id, '1', PurchasePriceMode::Total, 4_000),
            ],
        ), $admin->id);

        app(CreatePurchase::class)->execute(new PurchaseData(
            (string) Str::uuid(), $wallet->id, CarbonImmutable::parse('2026-08-20'), 'Proveedor', 'Compra 2', 0,
            [new PurchaseLineData($flour->id, null, $unit->id, '1', PurchasePriceMode::Total, 2_000)],
        ), $admin->id);

        // Reversed purchase of flour must not count.
        $reversed = app(CreatePurchase::class)->execute(new PurchaseData(
            (string) Str::uuid(), $wallet->id, CarbonImmutable::parse('2026-08-15'), 'Proveedor', 'Compra reversada', 0,
            [new PurchaseLineData($flour->id, null, $unit->id, '5', PurchasePriceMode::Total, 1_000)],
        ), $admin->id);
        app(ReversePurchase::class)->execute($reversed, new ReversalData(CarbonImmutable::parse('2026-08-15'), 'Reverso'), $admin->id);

        // Out-of-period purchase of flour must not count.
        app(CreatePurchase::class)->execute(new PurchaseData(
            (string) Str::uuid(), $wallet->id, CarbonImmutable::parse('2026-07-20'), 'Proveedor', 'Compra vieja', 0,
            [new PurchaseLineData($flour->id, null, $unit->id, '9', PurchasePriceMode::Total, 9_999)],
        ), $admin->id);

        $report = $this->app->make(BuildProductPurchaseReport::class)->execute('2026-08-01', '2026-08-31');

        $this->assertSame([
            ['inventory_item_id' => $flour->id, 'item_name' => 'Harina', 'purchase_count' => 2, 'base_quantity' => '4.000000', 'base_unit_code' => 'unit', 'total_spend' => 8_000],
            ['inventory_item_id' => $cheese->id, 'item_name' => 'Queso', 'purchase_count' => 1, 'base_quantity' => '1.000000', 'base_unit_code' => 'unit', 'total_spend' => 4_000],
        ], $report);
    }

    private function item(int $categoryId, int $unitId, string $name): InventoryItem
    {
        return InventoryItem::query()->create([
            'inventory_category_id' => $categoryId,
            'name' => $name,
            'kind' => 'raw_material',
            'tracks_stock' => true,
            'unit_family' => 'count',
            'base_unit_id' => $unitId,
            'default_input_unit_id' => $unitId,
            'quantity_precision' => 6,
            'is_active' => true,
        ]);
    }
}
