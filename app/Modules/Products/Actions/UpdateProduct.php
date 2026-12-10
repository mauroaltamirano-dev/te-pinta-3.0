<?php

namespace App\Modules\Products\Actions;

use App\Modules\Products\Data\ProductData;
use App\Modules\Products\Enums\ProductPricingFamily;
use App\Modules\Products\Events\ProductSaved;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Pricing\EmpanadaUnitPrice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class UpdateProduct
{
    public function __construct(
        private readonly RecalculateEmpanadaUnitPrices $unitPrices,
        private readonly ResolvePizzaHalfProduct $pizzaHalves,
    ) {}

    public function execute(Product $product, ProductData $data, ?UploadedFile $image, int $adminId): Product
    {
        $oldImagePath = $product->image_path;
        $newImagePath = $image?->store('products', 'public');

        if ($image && ! $newImagePath) {
            throw new RuntimeException('No se pudo guardar la imagen del producto.');
        }

        $removeImage = $data->removeImage && ! $newImagePath;

        try {
            DB::transaction(function () use ($product, $data, $newImagePath, $removeImage, $adminId): void {
                $product = Product::query()->lockForUpdate()->findOrFail($product->id);
                // An empanada keeps its stored unit price unless its dozen changes or it becomes an empanada.
                $unitPrice = $data->unitPrice ?? ($product->pricing_family === ProductPricingFamily::Empanada && $product->dozen_price === $data->dozenPrice
                    ? $product->unit_price
                    : $this->unitPrices->forDozen($data->dozenPrice));
                $product->update([
                    'category_id' => $data->categoryId,
                    'subcategory_id' => $data->subcategoryId,
                    'pizza_whole_product_id' => $this->pizzaHalves->execute($data, $product),
                    'pricing_family' => $data->pricingFamily,
                    'name' => $data->name,
                    'slug' => $data->slug ?? $product->slug,
                    'description' => $data->description,
                    'long_description' => $data->longDescription,
                    'public_ingredients' => $data->publicIngredients,
                    'image_path' => $newImagePath ?: ($removeImage ? null : $product->image_path),
                    'sort_order' => $data->sortOrder,
                    'unit_price' => $unitPrice,
                    'half_dozen_price' => $data->halfDozenPrice ?? EmpanadaUnitPrice::halfDozen($unitPrice),
                    'dozen_price' => $data->dozenPrice,
                    'is_available' => $data->isAvailable,
                ]);

                $product->tags()->sync($data->tagIds);

                // Let other modules react to the saved product inside this transaction,
                // so a derivation failure (for example an invalid half pizza share) rolls the save back.
                Event::dispatch(new ProductSaved($product->id, $product->pizza_whole_product_id, $adminId));
            });
        } catch (Throwable $throwable) {
            if ($newImagePath) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $throwable;
        }

        if (($newImagePath || $removeImage) && $this->isManagedImage($oldImagePath) && ! Storage::disk('public')->delete($oldImagePath)) {
            Log::warning('[Products] product.image_cleanup_failed', ['product_id' => $product->id]);
        }

        return $product->refresh();
    }

    private function isManagedImage(?string $path): bool
    {
        return $path !== null
            && str_starts_with($path, 'products/')
            && ! str_contains($path, '..');
    }
}
