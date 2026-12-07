<?php

namespace App\Modules\Orders\Enums;

enum PricingMode: string
{
    case Unit = 'unit';
    case HalfDozen = 'half_dozen';
    case Dozen = 'dozen';
    case AssortedDozen = 'assorted_dozen';
    case CombinedDozen = 'combined_dozen';
    case CombinedPizza = 'combined_pizza';
}
