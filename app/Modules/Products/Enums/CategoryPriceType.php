<?php

namespace App\Modules\Products\Enums;

/**
 * The price type a category assigns to its products. It governs which fields the product
 * form shows and which pricing family new products in the category receive; it never
 * rewrites the pricing family of existing products.
 */
enum CategoryPriceType: string
{
    case Simple = 'simple';
    case Empanada = 'empanada';
    case Pizza = 'pizza';

    /** The product pricing family a new product in a category of this price type receives. */
    public function pricingFamily(): ProductPricingFamily
    {
        return match ($this) {
            self::Simple => ProductPricingFamily::Unit,
            self::Empanada => ProductPricingFamily::Empanada,
            self::Pizza => ProductPricingFamily::Pizza,
        };
    }

    /** The category price type that owns products of the given pricing family. */
    public static function fromPricingFamily(ProductPricingFamily $family): self
    {
        return match ($family) {
            ProductPricingFamily::Unit => self::Simple,
            ProductPricingFamily::Empanada => self::Empanada,
            ProductPricingFamily::Pizza => self::Pizza,
        };
    }
}
