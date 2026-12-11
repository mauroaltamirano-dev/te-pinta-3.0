<?php

namespace App\Modules\Products\Enums;

enum ProductPricingFamily: string
{
    case Empanada = 'empanada';
    case Unit = 'unit';
    // Capability/label only in Slice 2: a pizza product reuses the existing unit pricing and the
    // separate half linking (pizza_whole_product_id + combined_pizza). Deep-pizza pricing is Slice 4.
    case Pizza = 'pizza';
}
