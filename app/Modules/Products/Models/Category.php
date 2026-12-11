<?php

namespace App\Modules\Products\Models;

use App\Modules\Products\Enums\CategoryPriceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $sort_order
 * @property bool $is_active
 * @property CategoryPriceType $price_type
 * @property bool $ingredients_enabled
 * @property bool $description_enabled
 */
final class Category extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'sort_order', 'is_active', 'price_type', 'ingredients_enabled', 'description_enabled'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'price_type' => CategoryPriceType::class,
            'ingredients_enabled' => 'boolean',
            'description_enabled' => 'boolean',
        ];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return HasMany<ProductSubcategory, $this> */
    public function subcategories(): HasMany
    {
        return $this->hasMany(ProductSubcategory::class);
    }

    /**
     * Tags this category enables for its products; global tags gated per category.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function enabledTags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }
}
