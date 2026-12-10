<?php

namespace App\Modules\Products\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/** A product may only carry tags its category enables (category_tag). */
final readonly class EnabledCategoryTag implements ValidationRule
{
    public function __construct(private mixed $categoryId) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($this->categoryId) || ! is_numeric($value)) {
            return;
        }

        $enabled = DB::table('category_tag')
            ->where('category_id', (int) $this->categoryId)
            ->where('tag_id', (int) $value)
            ->exists();

        if (! $enabled) {
            $fail('Esta etiqueta no está habilitada para la categoría del producto.');
        }
    }
}
