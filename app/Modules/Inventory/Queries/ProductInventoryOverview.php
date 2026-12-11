<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\ProductInventoryConsumptionComponent;
use App\Modules\Inventory\Models\ProductInventoryConsumptionDefinition;
use App\Modules\Inventory\Models\RecipeVersion;

/**
 * Read-model seam for the Products single page: it composes the product's consumption definition,
 * the recipe(s) that produce its components, the real stock of every item involved, and the
 * negative-stock alerts. Products reads only this class (and never Inventory tables) so the module
 * boundary stays one-directional. Capacity reuses SalesStockQuery; this never writes.
 */
final readonly class ProductInventoryOverview
{
    public function __construct(private SalesStockQuery $salesStock) {}

    /**
     * @return array{
     *     consumption: array{configured: bool, mode: ?string, components: list<array<string, mixed>>},
     *     sales_stock: array{kind: string, units: ?string},
     *     recipes: list<array<string, mixed>>,
     *     alerts: list<array<string, mixed>>,
     * }
     */
    public function execute(int $productId): array
    {
        $definition = ProductInventoryConsumptionDefinition::query()
            ->where('product_id', $productId)
            ->with([
                'currentVersion.components' => fn ($query) => $query->orderBy('id'),
                'currentVersion.components.item' => fn ($query) => $query->withStockQuantity()->with('baseUnit'),
            ])
            ->first();

        $mode = $definition?->mode;
        $components = $this->components($definition);
        $salesStock = $this->salesStock->executeForProduct($productId) ?? ['kind' => 'unknown', 'units' => null];

        return [
            'consumption' => [
                'configured' => $definition !== null,
                'mode' => $mode,
                'components' => $components,
            ],
            'sales_stock' => $salesStock,
            'recipes' => $this->recipes(array_column($components, 'item_id')),
            'alerts' => $this->alerts($components, $mode, $salesStock['units']),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function components(?ProductInventoryConsumptionDefinition $definition): array
    {
        if ($definition === null || $definition->mode !== 'consume' || $definition->currentVersion === null) {
            return [];
        }

        return array_values($definition->currentVersion->components
            ->map(function (ProductInventoryConsumptionComponent $component): array {
                $view = $this->itemView($component->item);
                $view['per_unit_quantity'] = (string) $component->base_quantity;

                return $view;
            })
            ->all());
    }

    /**
     * Active recipe versions whose output item is one of the product's consumption components.
     *
     * @param  list<int>  $componentItemIds
     * @return list<array<string, mixed>>
     */
    private function recipes(array $componentItemIds): array
    {
        if ($componentItemIds === []) {
            return [];
        }

        return array_values(RecipeVersion::query()
            ->where('is_active', true)
            ->whereIn('output_inventory_item_id', $componentItemIds)
            ->with([
                'recipe',
                'outputItem' => fn ($query) => $query->withStockQuantity()->with('baseUnit'),
                'ingredients' => fn ($query) => $query->orderBy('id'),
                'ingredients.item' => fn ($query) => $query->withStockQuantity()->with('baseUnit'),
            ])
            ->get()
            ->map(fn (RecipeVersion $version): array => [
                'recipe_id' => $version->recipe->id,
                'name' => $version->recipe->name,
                'output' => $this->itemView($version->outputItem),
                'ingredients' => array_values($version->ingredients
                    ->map(fn ($ingredient): array => $this->itemView($ingredient->item))
                    ->all()),
            ])
            ->all());
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @return list<array<string, mixed>>
     */
    private function alerts(array $components, ?string $mode, ?string $salesStockUnits): array
    {
        $alerts = [];

        foreach ($components as $component) {
            if ($component['is_negative'] === true) {
                $alerts[] = [
                    'kind' => 'negative',
                    'item_id' => $component['item_id'],
                    'item_name' => $component['item_name'],
                    'message' => "La existencia de «{$component['item_name']}» ya está en negativo. Corregila con un ajuste de stock.",
                ];
            }
        }

        // SalesStockQuery is the authority: units '0' means a sale would drive a component negative.
        if ($mode === 'consume' && $salesStockUnits === '0') {
            foreach ($components as $component) {
                if ($component['is_negative'] !== true
                    && $this->lessThan($component['stock_quantity'], $component['per_unit_quantity'])) {
                    $alerts[] = [
                        'kind' => 'insufficient',
                        'item_id' => $component['item_id'],
                        'item_name' => $component['item_name'],
                        'message' => "No alcanza «{$component['item_name']}» para una unidad vendida; la próxima venta dejaría el stock en negativo.",
                    ];
                }
            }
        }

        return $alerts;
    }

    /** @return array{item_id: int, item_name: string, unit: array{code: string, symbol: string}, stock_quantity: string, is_negative: bool} */
    private function itemView(InventoryItem $item): array
    {
        $stock = (string) ($item->getAttribute('stock_quantity') ?? '0');

        return [
            'item_id' => $item->id,
            'item_name' => $item->name,
            'unit' => ['code' => $item->baseUnit->code, 'symbol' => $item->baseUnit->symbol],
            'stock_quantity' => $stock,
            'is_negative' => $this->lessThan($stock, '0'),
        ];
    }

    private function lessThan(string $left, string $right): bool
    {
        if (is_numeric($left) && is_numeric($right) && function_exists('bccomp')) {
            return bccomp($left, $right, 12) < 0;
        }

        return (float) $left < (float) $right;
    }
}
