<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Models\DerivedProductConsumption;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Inventory\Models\ProductInventoryConsumptionComponent;
use App\Modules\Inventory\Models\ProductInventoryConsumptionDefinition;
use App\Modules\Inventory\Support\DecimalMath;
use App\Modules\Inventory\Support\UnitConverter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Keeps the consumption of half pizzas equal to a fixed share of their whole pizza's current formula.
 * The result is an ordinary versioned definition, so order history and the database guards are
 * untouched. A half that already has a definition nobody derived (a manual one, for example with its
 * own box) is never overwritten. A half whose share cannot be stored exactly fails loudly.
 */
final readonly class SyncDerivedProductConsumption
{
    public const HALF_FACTOR = '0.500000';

    public function __construct(private ConfigureProductInventoryConsumption $configure, private UnitConverter $converter) {}

    /** @return array{derived: list<string>, unchanged: list<string>, manual: list<string>} */
    public function forSource(int $sourceProductId, int $adminId): array
    {
        return DB::transaction(function () use ($sourceProductId, $adminId): array {
            $result = ['derived' => [], 'unchanged' => [], 'manual' => []];
            $halves = DB::table('products')->where('pizza_whole_product_id', $sourceProductId)->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get(['id', 'name']);
            if ($halves->isEmpty()) {
                return $result;
            }
            $whole = DB::table('products')->where('id', $sourceProductId)->first(['id', 'name']);
            $source = ProductInventoryConsumptionDefinition::query()->where('product_id', $sourceProductId)->lockForUpdate()->first();
            if ($whole === null || $source === null) {
                return $result;
            }
            $version = $source->mode === 'consume' ? $source->currentVersion()->with('components')->first() : null;
            foreach ($halves as $half) {
                $own = ProductInventoryConsumptionDefinition::query()->where('product_id', $half->id)->lockForUpdate()->first();
                $link = DerivedProductConsumption::query()->where('product_id', $half->id)->lockForUpdate()->first();
                if ($own !== null && $link === null) {
                    $result['manual'][] = (string) $half->name;

                    continue;
                }
                if ($link !== null && $link->source_product_id !== $sourceProductId) {
                    $result['manual'][] = (string) $half->name;

                    continue;
                }
                if ($own !== null && $own->mode !== $source->mode) {
                    throw ValidationException::withMessages(['components' => 'No se puede actualizar el consumo de '.$half->name.': su modo de consumo ya está definido y es distinto del de '.$whole->name.'. Pedí ayuda al responsable del sistema.']);
                }
                if ($link !== null && $own !== null && $link->source_version_id === $version?->id) {
                    $result['unchanged'][] = (string) $half->name;

                    continue;
                }
                $components = $version === null ? [] : $this->halve($version->components, (string) $whole->name, (string) $half->name);
                $this->configure->execute((int) $half->id, $source->mode, $components, $adminId, derived: true);
                DerivedProductConsumption::query()->updateOrCreate(['product_id' => $half->id], ['source_product_id' => $sourceProductId, 'source_version_id' => $version?->id, 'factor' => self::HALF_FACTOR]);
                $result['derived'][] = (string) $half->name;
            }

            return $result;
        });
    }

    /**
     * @param  iterable<ProductInventoryConsumptionComponent>  $components
     * @return list<array{inventory_item_id:int,quantity:string,unit_id:int}>
     */
    private function halve(iterable $components, string $wholeName, string $halfName): array
    {
        $rows = [];
        foreach ($components as $component) {
            $item = InventoryItem::query()->findOrFail($component->inventory_item_id);
            $unit = InventoryUnit::query()->findOrFail($component->unit_id);
            try {
                $quantity = DecimalMath::multiply((string) $component->quantity, self::HALF_FACTOR, 6);
                $this->converter->toBase($item, $unit, $quantity);
            } catch (InvalidArgumentException|ValidationException) {
                throw ValidationException::withMessages(['components' => 'No se pudo guardar: la mitad de '.rtrim(rtrim((string) $component->quantity, '0'), '.').' '.$unit->code.' de '.$item->name.' no entra en la precisión de ese insumo, así que no se puede calcular el consumo de '.$halfName.' a partir de '.$wholeName.'. Cambiá la cantidad de la pizza entera, usá otra unidad o aumentá la precisión del insumo.']);
            }
            $rows[] = ['inventory_item_id' => $item->id, 'quantity' => $quantity, 'unit_id' => $unit->id];
        }

        return $rows;
    }
}
