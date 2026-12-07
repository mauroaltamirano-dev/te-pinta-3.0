<?php

namespace App\Modules\Orders\Pricing;

use App\Core\Contracts\ProductPriceProvider;
use App\Core\Data\SellableProductPrice;
use App\Modules\Orders\Data\AssortedDozens;
use App\Modules\Orders\Data\PizzaCombinations;
use App\Modules\Orders\Enums\DeliveryType;
use App\Modules\Orders\Enums\DiscountType;
use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Enums\OrderSettingKey;
use App\Modules\Orders\Models\OrderAddon;
use App\Modules\Orders\Models\OrderSetting;
use Illuminate\Validation\ValidationException;

final readonly class OrderPricingEngine
{
    public function __construct(private ProductPriceProvider $productPrices) {}

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @param  array<int, array{addon_id: int, quantity: int}>  $addons
     * @param  list<PricingLine>  $retainedAssortedDozens  Only table requotes pass prices already snapshotted at opening.
     */
    public function quote(
        array $items,
        OrderCondition $condition,
        array $addons = [],
        DeliveryType $deliveryType = DeliveryType::Pickup,
        ?DiscountType $discountType = null,
        ?int $discountValue = null,
        ?AssortedDozens $assortedDozens = null,
        array $retainedAssortedDozens = [],
        ?PizzaCombinations $pizzaCombinations = null,
    ): OrderPriceQuote {
        $quantities = [];

        foreach ($items as $item) {
            $productId = $item['product_id'];
            $quantity = $item['quantity'];

            if ($quantity < 1 || $quantity > 120 || isset($quantities[$productId])) {
                throw ValidationException::withMessages(['items' => 'Los productos no pueden repetirse y sus cantidades deben estar entre 1 y 120.']);
            }

            $quantities[$productId] = $quantity;
        }

        if ($quantities === []) {
            throw ValidationException::withMessages(['items' => 'Se requiere al menos un producto.']);
        }
        if (count($quantities) > 50) {
            throw ValidationException::withMessages(['items' => 'Un pedido admite como máximo 50 productos distintos.']);
        }

        ksort($quantities);
        $products = $this->productPrices->productsForSale(
            array_keys($quantities),
            $condition === OrderCondition::Cooked,
        );
        if (count($products) !== count($quantities)) {
            throw ValidationException::withMessages(['items' => 'Todos los productos deben estar disponibles.']);
        }

        $lines = $this->keepIntactAssortments($retainedAssortedDozens, $quantities);
        foreach ($lines as $line) {
            foreach ($line->composition as $part) {
                $quantities[$part['product_id']] -= $part['quantity'];
            }
        }
        if ($assortedDozens !== null) {
            $lines = [...$lines, ...$this->assortedDozenLines($assortedDozens, $products, $quantities)];
        }
        if ($pizzaCombinations !== null && $pizzaCombinations->selections !== []) {
            $lines = [...$lines, ...$this->combinedPizzaLines($pizzaCombinations, $products, $quantities)];
        }
        $combinedLines = [];

        // Every 12 units of one flavor sell at its dozen price. Empanada remainders then fill combined
        // dozens (docs/ORDERS_AND_PRICING.md); whatever is left sells at the stored unit price.
        $remainders = [];
        foreach ($quantities as $productId => $quantity) {
            if ($products[$productId]->pricingFamily === 'empanada' && $quantity % 12 > 0) {
                $remainders[$productId] = $quantity % 12;
            }
        }
        // At 0% a combined dozen saves nothing, so the remainders stay at the unit price.
        $discountPercent = array_sum($remainders) >= 12 ? OrderSetting::integer(OrderSettingKey::CombinedDozenDiscountPercent) : 0;
        if ($discountPercent > 0) {
            // The most expensive flavor enters first; equal unit prices go by product ID so snapshots are deterministic.
            uksort($remainders, fn (int $left, int $right): int => [$products[$right]->unitPrice, $left] <=> [$products[$left]->unitPrice, $right]);
            // Each remainder is under 12, so every combined dozen mixes more than one flavor.
            while (array_sum($remainders) >= 12) {
                $combinedLines[] = $this->combinedDozenLine($products, $remainders, $discountPercent);
            }
        }

        // Without a combined dozen the lines keep the fixed-dozen order: by product, dozens before units.
        foreach ($quantities as $productId => $quantity) {
            $product = $products[$productId];
            if ($product->pricingFamily === 'empanada') {
                $dozens = intdiv($quantity, 12);
                if ($dozens > 0) {
                    $lines[] = $this->productLine($product, 'dozen', $dozens, 12, $product->dozenPrice, $product->cookedDozenPrice);
                }
                $quantity = $remainders[$productId] ?? 0;
            }
            if ($quantity > 0) {
                $lines[] = $this->productLine($product, 'unit', $quantity, 1, $product->unitPrice, $product->cookedUnitPrice);
            }
        }
        $lines = [...$lines, ...$combinedLines];

        $pricedAddons = $this->priceAddons($addons);
        $productsCookedSubtotal = array_sum(array_map(fn (PricingLine $line): int => $line->cookedLineTotal, $lines));
        $rawDiscount = array_sum(array_map(fn (PricingLine $line): int => $line->rawDiscount, $lines));
        $productsSubtotal = array_sum(array_map(fn (PricingLine $line): int => $line->lineTotal, $lines));
        $addonsSubtotal = array_sum(array_map(fn (PricingAddon $addon): int => $addon->lineTotal, $pricedAddons));
        $shippingFee = $deliveryType === DeliveryType::Delivery
            ? OrderSetting::integer(OrderSettingKey::DeliveryFee)
            : 0;
        $discountableSubtotal = $productsSubtotal + $addonsSubtotal;
        // Validates the discount pair with user-facing messages; the amount itself is exact below.
        $this->discountAmount($discountType, $discountValue, $discountableSubtotal);
        // Line prices are whole pesos; the only rounding is the final total, once, to ARS 100.
        $totals = ExactOrderTotals::calculate($productsSubtotal * 12, $addonsSubtotal, $shippingFee, $discountType, $discountValue);

        return new OrderPriceQuote(
            $condition, $deliveryType, $lines, $pricedAddons,
            $productsCookedSubtotal, $rawDiscount,
            $productsSubtotal, $addonsSubtotal, $shippingFee,
            array_sum(array_map(fn (PricingLine $line): int => $line->savings, $lines)),
            $discountableSubtotal, $discountType, $discountValue, $totals->discountAmount,
            $totals->total,
            roundingAdjustment: $totals->roundingAdjustment,
            discountExactNumerator1200: $totals->discountNumerator1200,
            netPreRoundExactNumerator1200: $totals->netNumerator1200,
            roundingAdjustmentNumerator1200: $totals->roundingAdjustmentNumerator1200,
        );
    }

    /**
     * @param  list<PricingLine>  $lines
     * @param  array<int, int>  $quantities
     * @return list<PricingLine>
     */
    private function keepIntactAssortments(array $lines, array $quantities): array
    {
        $bundles = $shortfall = [];
        foreach ($lines as $index => $line) {
            foreach ($line->composition as ['product_id' => $id, 'quantity' => $count]) {
                $bundles[$index][$id] = $count;
                $shortfall[$id] = ($shortfall[$id] ?? -($quantities[$id] ?? 0)) + $count;
            }
        }
        $shortfall = array_filter($shortfall, fn (int $count): bool => $count > 0);
        if ($shortfall === []) {
            return $lines;
        }

        // Ordinary units are voided first. Find the fewest original bundles that cover the rest.
        $searchBudget = 10000;
        $bundles = array_reverse($bundles, true);
        $start = $this->assortmentSearchBound($bundles, $shortfall);
        for ($limit = $start['minimum'] ?? 1; ; $limit++) {
            $broken = $this->findBrokenAssortments($bundles, $shortfall, $limit, $searchBudget);
            if ($broken !== null) {
                return array_values(array_diff_key($lines, $broken));
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $bundles
     * @param  array<int, int>  $shortfall
     * @return array<int, true>|null
     */
    private function findBrokenAssortments(array $bundles, array $shortfall, int $limit, int &$budget): ?array
    {
        if ($shortfall === []) {
            return [];
        }
        if (--$budget < 0) {
            throw ValidationException::withMessages(['items' => 'No se pudo conservar el máximo de surtidas. Dividí la anulación en rondas más chicas.']);
        }
        $bound = $this->assortmentSearchBound($bundles, $shortfall);
        if ($bound === null || $bound['minimum'] > $limit) {
            return null;
        }

        $seen = [];
        foreach ($bundles as $index => $bundle) {
            if (! isset($bundle[$bound['flavor']])) {
                continue;
            }
            // Every viable set has a first bundle covering this flavor.
            unset($bundles[$index]);
            $remaining = $shortfall;
            foreach (array_intersect_key($bundle, $shortfall) as $id => $count) {
                $remaining[$id] -= $count;
                if ($remaining[$id] <= 0) {
                    unset($remaining[$id]);
                }
            }
            // Alternatives leaving the same shortfall release interchangeable amounts for this search.
            $signature = json_encode($remaining, JSON_THROW_ON_ERROR);
            if (isset($seen[$signature])) {
                continue;
            }
            $seen[$signature] = true;
            $broken = $this->findBrokenAssortments($bundles, $remaining, $limit - 1, $budget);
            if ($broken !== null) {
                return [$index => true] + $broken;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<int, int>>  $bundles
     * @param  non-empty-array<int, int>  $shortfall
     * @return array{minimum: int, flavor: int}|null
     */
    private function assortmentSearchBound(array $bundles, array $shortfall): ?array
    {
        $supply = $largest = $options = [];
        $coverage = 0;
        foreach ($bundles as $bundle) {
            $covered = 0;
            foreach (array_intersect_key($bundle, $shortfall) as $id => $count) {
                $covered += min($count, $shortfall[$id]);
                $supply[$id] = ($supply[$id] ?? 0) + $count;
                $largest[$id] = max($largest[$id] ?? 0, $count);
                $options[$id] = ($options[$id] ?? 0) + 1;
            }
            $coverage = max($coverage, $covered);
        }
        if ($coverage === 0) {
            return null;
        }

        $minimum = intdiv(array_sum($shortfall) + $coverage - 1, $coverage);
        $flavor = array_key_first($shortfall);
        foreach ($shortfall as $id => $count) {
            if (($supply[$id] ?? 0) < $count) {
                return null;
            }
            $minimum = max($minimum, intdiv($count + $largest[$id] - 1, $largest[$id]));
            if ($options[$id] < $options[$flavor]) {
                $flavor = $id;
            }
        }

        return ['minimum' => $minimum, 'flavor' => $flavor];
    }

    /**
     * @param  array<int, SellableProductPrice>  $products
     * @param  array<int, int>  $quantities
     * @return list<PricingLine>
     */
    private function assortedDozenLines(AssortedDozens $draft, array $products, array &$quantities): array
    {
        $price = OrderSetting::assortedDozenPrice();
        if ($price === null || $price <= 0) {
            throw ValidationException::withMessages(['assorted_dozens' => 'Configurá el precio de la docena surtida antes de agregarla.']);
        }

        $available = $quantities;
        $parts = [];
        $remaining = $draft->count * 12;
        foreach ($draft->selection as ['product_id' => $id, 'quantity' => $quantity]) {
            if (($products[$id]->pricingFamily ?? null) !== 'empanada' || $quantity > $available[$id]) {
                throw ValidationException::withMessages(['assorted_dozens' => 'La surtida solo admite empanadas seleccionadas en este pedido.']);
            }
            $available[$id] -= $quantity;

            $selected = min($remaining, $quantity);
            while ($selected > 0) {
                $index = intdiv($draft->count * 12 - $remaining, 12);
                $take = min($selected, ($remaining - 1) % 12 + 1);
                $parts[$index][$id] = ($parts[$index][$id] ?? 0) + $take;
                $quantities[$id] -= $take;
                $remaining -= $take;
                $selected -= $take;
            }
        }
        if ($remaining !== 0 || $draft->count < 1) {
            throw ValidationException::withMessages(['assorted_dozens' => 'Seleccioná 12 empanadas por cada docena surtida.']);
        }

        return array_map(function (array $dozen) use ($products, $price): PricingLine {
            $composition = [];
            foreach ($dozen as $id => $quantity) {
                $composition[] = ['product_id' => $id, 'product_name' => $products[$id]->name, 'quantity' => $quantity];
            }

            return new PricingLine(
                pricingMode: 'assorted_dozen', quantity: 1, unitsCount: 12,
                unitPrice: $price, lineTotal: $price, cookedUnitPrice: $price, cookedLineTotal: $price,
                rawDiscount: 0, regularPriceTotal: $price, savings: 0,
                productName: 'Docena surtida', composition: $composition,
            );
        }, array_values($parts));
    }

    /**
     * @param  array<int, SellableProductPrice>  $products
     * @param  array<int, int>  $quantities
     * @return list<PricingLine>
     */
    private function combinedPizzaLines(PizzaCombinations $combinations, array $products, array &$quantities): array
    {
        $wholeIds = [];
        foreach ($combinations->selections as $selection) {
            foreach ([$selection['first_product_id'], $selection['second_product_id']] as $id) {
                if (isset($products[$id]->pizzaWholeProductId)) {
                    $wholeIds[$products[$id]->pizzaWholeProductId] = true;
                }
            }
        }
        $wholeProducts = $this->productPrices->productsForSale(array_keys($wholeIds), true);
        $lines = [];
        foreach ($combinations->selections as $selection) {
            $first = $products[$selection['first_product_id']] ?? null;
            $second = $products[$selection['second_product_id']] ?? null;
            $count = $selection['quantity'];
            $left = $wholeProducts[$first->pizzaWholeProductId ?? 0] ?? null;
            $right = $wholeProducts[$second->pizzaWholeProductId ?? 0] ?? null;
            if ($first === null || $second === null || $first->id === $second->id || $count < 1
                || $left === null || $right === null || $left->pizzaWholeProductId !== null || $right->pizzaWholeProductId !== null
                || $left->pricingFamily !== 'unit' || $right->pricingFamily !== 'unit'
                || ($quantities[$first->id] ?? 0) < $count || ($quantities[$second->id] ?? 0) < $count) {
                throw ValidationException::withMessages(['pizza_combinations' => 'Cada pizza combinada necesita dos medias pizzas distintas, vinculadas y agregadas al pedido.']);
            }
            $sum = $left->unitPrice + $right->unitPrice;
            if ($sum % 2 !== 0) {
                throw ValidationException::withMessages(['pizza_combinations' => 'Ajustá los precios de las pizzas enteras para que la combinada tenga un precio en pesos enteros.']);
            }
            $price = intdiv($sum, 2);
            $quantities[$first->id] -= $count;
            $quantities[$second->id] -= $count;
            $lines[] = new PricingLine(
                pricingMode: 'combined_pizza', quantity: $count, unitsCount: $count,
                unitPrice: $price, lineTotal: $price * $count, cookedUnitPrice: $price, cookedLineTotal: $price * $count,
                rawDiscount: 0, regularPriceTotal: $price * $count, savings: 0, productName: 'Pizza combinada',
                composition: [
                    ['product_id' => $first->id, 'product_name' => $first->name, 'quantity' => $count],
                    ['product_id' => $second->id, 'product_name' => $second->name, 'quantity' => $count],
                ],
            );
        }

        return $lines;
    }

    private function productLine(
        SellableProductPrice $product,
        string $mode,
        int $quantity,
        int $units,
        int $price,
        int $cookedPrice,
    ): PricingLine {
        return new PricingLine(
            pricingMode: $mode, quantity: $quantity, unitsCount: $quantity * $units,
            unitPrice: $price, lineTotal: $quantity * $price,
            cookedUnitPrice: $cookedPrice, cookedLineTotal: $quantity * $cookedPrice,
            rawDiscount: $quantity * ($cookedPrice - $price),
            regularPriceTotal: $quantity * $price, savings: 0,
            productId: $product->id, productName: $product->name,
        );
    }

    /**
     * Takes 12 units from the remainders, in their current order, and prices them as one combined dozen:
     * Σ(quantity × U) × (1 − discount%). U is a multiple of ARS 100, so the result stays in whole pesos.
     *
     * @param  array<int, SellableProductPrice>  $products
     * @param  array<int, int>  $remainders
     */
    private function combinedDozenLine(array $products, array &$remainders, int $discountPercent): PricingLine
    {
        $composition = [];
        $regular = 0;
        $cookedRegular = 0;
        $missing = 12;
        foreach ($remainders as $productId => $available) {
            $taken = min($available, $missing);
            $product = $products[$productId];
            $composition[] = ['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $taken];
            $regular += $taken * $product->unitPrice;
            $cookedRegular += $taken * $product->cookedUnitPrice;
            $remainders[$productId] -= $taken;
            if ($remainders[$productId] === 0) {
                unset($remainders[$productId]);
            }
            $missing -= $taken;
            if ($missing === 0) {
                break;
            }
        }
        $price = intdiv($regular * (100 - $discountPercent), 100);
        $cookedPrice = intdiv($cookedRegular * (100 - $discountPercent), 100);

        return new PricingLine(
            pricingMode: 'combined_dozen', quantity: 1, unitsCount: 12,
            unitPrice: $price, lineTotal: $price,
            cookedUnitPrice: $cookedPrice, cookedLineTotal: $cookedPrice,
            rawDiscount: $cookedPrice - $price,
            regularPriceTotal: $regular, savings: $regular - $price,
            productName: 'Docena combinada', composition: $composition,
        );
    }

    private function discountAmount(?DiscountType $type, ?int $value, int $discountableSubtotal): int
    {
        if ($type === null && $value === null) {
            return 0;
        }
        if ($type === null || $value === null || $value < 0) {
            throw ValidationException::withMessages(['discount' => 'El tipo y el valor del descuento deben informarse juntos con un valor no negativo.']);
        }
        if ($type === DiscountType::Percentage && $value > 100) {
            throw ValidationException::withMessages(['discount_value' => 'Los descuentos porcentuales no pueden superar 100.']);
        }

        $amount = $type === DiscountType::Percentage
            ? intdiv(($discountableSubtotal * $value) + 50, 100)
            : $value;

        return min($amount, $discountableSubtotal);
    }

    /** @param array<int, array{addon_id: int, quantity: int}> $addons
     * @return array<int, PricingAddon>
     */
    private function priceAddons(array $addons): array
    {
        $priced = [];
        $seen = [];
        foreach ($addons as $input) {
            if ($input['quantity'] < 1 || $input['quantity'] > 100 || isset($seen[$input['addon_id']])) {
                throw ValidationException::withMessages(['addons' => 'Los adicionales no pueden repetirse y sus cantidades deben estar entre 1 y 100.']);
            }
            $seen[$input['addon_id']] = true;
            $addon = OrderAddon::query()->whereKey($input['addon_id'])->where('is_available', true)->first();
            if (! $addon) {
                throw ValidationException::withMessages(['addons' => 'Todos los adicionales deben estar disponibles.']);
            }
            $priced[] = new PricingAddon($addon->id, $addon->name, $input['quantity'], $addon->price, $input['quantity'] * $addon->price);
        }

        return $priced;
    }
}
