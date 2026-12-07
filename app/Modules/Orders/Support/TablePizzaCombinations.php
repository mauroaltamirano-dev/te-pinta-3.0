<?php

namespace App\Modules\Orders\Support;

use App\Modules\Orders\Data\PizzaCombinations;
use App\Modules\Orders\Enums\TableRoundKind;
use App\Modules\Orders\Models\TableRound;
use Illuminate\Validation\ValidationException;

final class TablePizzaCombinations
{
    /** @param iterable<TableRound> $rounds */
    public static function outstanding(iterable $rounds, ?PizzaCombinations $change = null, ?TableRoundKind $kind = null): ?PizzaCombinations
    {
        $totals = [];
        $apply = static function (PizzaCombinations $pairs, bool $void) use (&$totals): void {
            foreach ($pairs->selections as $pair) {
                $key = min($pair['first_product_id'], $pair['second_product_id']).':'.max($pair['first_product_id'], $pair['second_product_id']);
                $count = ($totals[$key]['quantity'] ?? 0) + ($void ? -1 : 1) * $pair['quantity'];
                if ($count < 0) {
                    throw ValidationException::withMessages(['pizza_combinations' => 'No podés anular una pizza combinada que no está en la mesa.']);
                }
                $totals[$key] = [...($totals[$key] ?? $pair), 'quantity' => $count];
            }
        };
        foreach ($rounds as $round) {
            $pairs = PizzaCombinations::fromArray($round->pizza_combinations);
            if ($pairs !== null) {
                $apply($pairs, $round->kind === TableRoundKind::Void);
            }
        }
        if ($change !== null) {
            $apply($change, $kind === TableRoundKind::Void);
        }
        $remaining = array_values(array_filter($totals, static fn (array $pair): bool => $pair['quantity'] > 0));

        return $remaining === [] ? null : new PizzaCombinations($remaining);
    }
}
