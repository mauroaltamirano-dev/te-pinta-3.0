<?php

namespace App\Modules\Products\Actions;

use App\Modules\Products\Data\ProductData;
use App\Modules\Products\Events\ProductSaved;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Pricing\EmpanadaUnitPrice;
use App\Modules\Products\Support\UniqueSlug;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class CreateProduct
{
    public function __construct(
        private readonly UniqueSlug $uniqueSlug,
        private readonly RecalculateEmpanadaUnitPrices $unitPrices,
        private readonly ResolvePizzaHalfProduct $pizzaHalves,
    ) {}

    public function execute(ProductData $data, ?UploadedFile $image, int $adminId): Product
    {
        $imagePath = $image?->store('products', 'public');

        if ($image && ! $imagePath) {
            throw new RuntimeException('No se pudo guardar la imagen del producto.');
        }

        try {
            return DB::transaction(function () use ($data, $imagePath, $adminId): Product {
                $product = Product::query()->create([
                    'category_id' => $data->categoryId,
                    'subcategory_id' => $data->subcategoryId,
                    'pizza_whole_product_id' => $this->pizzaHalves->execute($data),
                    'pricing_family' => $data->pricingFamily,
                    'name' => $data->name,
                    'slug' => $data->slug ?? $this->uniqueSlug->for('products', $data->name),
                    'description' => $data->description,
                    'long_description' => $data->longDescription,
                    'public_ingredients' => $data->publicIngredients,
                    'image_path' => $imagePath ?: null,
                    'sort_order' => $data->sortOrder,
                    'unit_price' => $unitPrice = $data->unitPrice ?? $this->unitPrices->forDozen($data->dozenPrice),
                    'half_dozen_price' => $data->halfDozenPrice ?? EmpanadaUnitPrice::halfDozen($unitPrice),
                    'dozen_price' => $data->dozenPrice,
                    'is_available' => $data->isAvailable,
                ]);

                $product->tags()->sync($data->tagIds);

                // Let other modules react to the saved product inside this transaction,
                // so a derivation failure (for example an invalid half pizza share) rolls the save back.
                Event::dispatch(new ProductSaved($product->id, $product->pizza_whole_product_id, $adminId));

                return $product;
            });
        } catch (Throwable $throwable) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $throwable;
        }
    }
}
