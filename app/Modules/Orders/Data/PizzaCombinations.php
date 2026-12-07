<?php

namespace App\Modules\Orders\Data;

use Illuminate\Validation\ValidationException;

final readonly class PizzaCombinations
{
    /** @param list<array{first_product_id: int, second_product_id: int, quantity: int}> $selections */
    public function __construct(public array $selections) {}

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'pizza_combinations' => ['sometimes', 'array', 'list', 'max:50'],
            'pizza_combinations.*' => ['required', 'array:first_product_id,second_product_id,quantity'],
            'pizza_combinations.*.first_product_id' => ['required', 'integer', 'min:1'],
            'pizza_combinations.*.second_product_id' => ['required', 'integer', 'min:1'],
            'pizza_combinations.*.quantity' => ['required', 'integer', 'min:1', 'max:120'],
        ];
    }

    /** @param array<int, int> $products */
    public function requireHalvesIn(array $products): void
    {
        foreach ($this->selections as $pair) {
            $left = $pair['first_product_id'];
            $right = $pair['second_product_id'];
            $count = $pair['quantity'];
            if ($left === $right || $count < 1 || ($products[$left] ?? 0) < $count || ($products[$right] ?? 0) < $count) {
                throw ValidationException::withMessages(['pizza_combinations' => 'La ronda debe incluir las dos mitades de cada pizza combinada.']);
            }
            $products[$left] -= $count;
            $products[$right] -= $count;
        }
    }

    /** @param list<array{first_product_id: int|string, second_product_id: int|string, quantity: int|string}>|null $data */
    public static function fromArray(?array $data): ?self
    {
        return $data === null ? null : new self(array_map(
            fn (array $selection): array => [
                'first_product_id' => (int) $selection['first_product_id'],
                'second_product_id' => (int) $selection['second_product_id'],
                'quantity' => (int) $selection['quantity'],
            ], $data,
        ));
    }
}
