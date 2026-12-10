<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

/** A product whose consumption definition is derived from another product's (for example a half pizza).
 * @property int $id
 * @property int $product_id
 * @property int $source_product_id
 * @property int|null $source_version_id
 * @property string $factor */
final class DerivedProductConsumption extends Model
{
    protected $table = 'inventory_derived_consumptions';

    protected $fillable = ['product_id', 'source_product_id', 'source_version_id', 'factor'];
}
