<?php

namespace App\Modules\Products\Actions;

use App\Modules\Products\Data\ProductData;
use App\Modules\Products\Enums\ProductPricingFamily;
use App\Modules\Products\Models\Product;
use Illuminate\Validation\ValidationException;

final class ResolvePizzaHalfProduct
{
    /** Resolve after locking the product being edited, in the enclosing write transaction. */
    public function execute(ProductData $data, ?Product $editing = null): ?int
    {
        $wholeId = $data->pizzaWholeProductProvided
            ? $data->pizzaWholeProductId
            : $editing?->pizza_whole_product_id;
        if ($editing !== null && ($wholeId !== null || $data->pricingFamily !== ProductPricingFamily::Unit || $data->categoryId !== $editing->category_id)
            && Product::query()->where('pizza_whole_product_id', $editing->id)->exists()) {
            throw ValidationException::withMessages(['pizza_whole_product_id' => 'Desvinculá las medias pizzas de este producto antes de cambiar su tipo.']);
        }
        if ($wholeId === null) {
            return null;
        }
        $whole = Product::query()->lockForUpdate()->find($wholeId);
        if ($data->pricingFamily !== ProductPricingFamily::Unit || $whole === null || $whole->id === $editing?->id
            || $whole->pricing_family !== ProductPricingFamily::Unit || $whole->pizza_whole_product_id !== null
            || $whole->category_id !== $data->categoryId) {
            throw ValidationException::withMessages(['pizza_whole_product_id' => 'Elegí una pizza entera de la misma categoría. Una media pizza no puede vincularse a sí misma ni a otra media.']);
        }

        return $wholeId;
    }
}
