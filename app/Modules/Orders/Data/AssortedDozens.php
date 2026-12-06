<?php

namespace App\Modules\Orders\Data;

final readonly class AssortedDozens
{
    /** @param list<array{product_id: int, quantity: int}> $selection */
    public function __construct(public int $count, public array $selection) {}

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'assorted_dozens' => ['nullable', 'array:count,selection', 'required_array_keys:count,selection'],
            'assorted_dozens.count' => ['required_with:assorted_dozens', 'integer', 'min:1', 'max:500'],
            'assorted_dozens.selection' => ['required_with:assorted_dozens', 'array', 'list', 'max:6000'],
            'assorted_dozens.selection.*' => ['required', 'array:product_id,quantity'],
            'assorted_dozens.selection.*.product_id' => ['required', 'integer', 'min:1'],
            'assorted_dozens.selection.*.quantity' => ['required', 'integer', 'min:1', 'max:120'],
        ];
    }

    /** @param array{count: int|string, selection: list<array{product_id: int|string, quantity: int|string}>}|null $data */
    public static function fromArray(?array $data): ?self
    {
        return $data === null ? null : new self((int) $data['count'], array_map(
            fn (array $line): array => ['product_id' => (int) $line['product_id'], 'quantity' => (int) $line['quantity']],
            $data['selection'],
        ));
    }

    /** @return array{count: int, selection: list<array{product_id: int, quantity: int}>} */
    public function toArray(): array
    {
        return ['count' => $this->count, 'selection' => $this->selection];
    }
}
