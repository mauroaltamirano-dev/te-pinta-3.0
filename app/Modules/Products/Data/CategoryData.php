<?php

namespace App\Modules\Products\Data;

use App\Modules\Products\Enums\CategoryPriceType;
use Illuminate\Foundation\Http\FormRequest;

final readonly class CategoryData
{
    /** @param list<int> $enabledTagIds */
    public function __construct(
        public string $name,
        public int $sortOrder,
        public bool $isActive,
        public CategoryPriceType $priceType,
        public bool $ingredientsEnabled,
        public bool $descriptionEnabled,
        public array $enabledTagIds,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $validated = $request->safe();
        $input = $validated->toArray();

        return new self(
            name: $validated->string('name')->toString(),
            sortOrder: $validated->integer('sort_order'),
            isActive: $validated->boolean('is_active'),
            priceType: CategoryPriceType::from($input['price_type'] ?? CategoryPriceType::Simple->value),
            ingredientsEnabled: (bool) ($input['ingredients_enabled'] ?? false),
            descriptionEnabled: (bool) ($input['description_enabled'] ?? true),
            enabledTagIds: array_values(array_map('intval', $input['enabled_tags'] ?? [])),
        );
    }
}
