<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Orders\Support\OrderBusinessDate;
use Illuminate\Database\Query\Builder;
use RuntimeException;

/**
 * Single source of the per-order SALES "business date" used for period membership
 * and bucketing across the Dashboard and Contabilidad reports.
 *
 * `orders.delivery_date` is a SCHEDULING field and is NULL for dine-in orders
 * (table and counter), so filtering sales by it silently drops them (NULL never
 * enters a BETWEEN). The sales business date is, as a DATE in the business time
 * zone ({@see OrderBusinessDate}, `ORDERS_TIMEZONE`):
 *
 *   - `orders.delivery_date` when set (scheduled delivery/pickup orders are
 *     therefore unchanged); else
 *   - the `table_sessions.opened_at` date for a table order; else
 *   - the `orders.created_at` date (counter dine-in without a session).
 *
 * Timestamps are stored as `timestamp without time zone` in UTC (app timezone is
 * UTC), so they are reinterpreted as UTC and converted to the business zone
 * before taking the date. `table_sessions.order_id` is UNIQUE, so the required
 * LEFT JOIN cannot multiply order rows (no double counting) and leaves non-table
 * orders untouched. Read-only; it builds SQL only.
 *
 * The time zone is passed as a bound parameter (one per `?` in {@see expression()},
 * supplied by {@see bindings()}), so the SQL stays a constant literal and the
 * value is never interpolated. Callers must place {@see bindings()} in the same
 * clause (select/group by/where) as each occurrence of the expression; Laravel
 * keeps each clause's bindings in their own ordered bucket.
 */
final readonly class OrderSalesBusinessDate
{
    /**
     * Raw SQL that yields the sales business date (a DATE) for an order row. It
     * carries two `?` placeholders for the business time zone (see
     * {@see bindings()}). The query must have `table_sessions` left-joined via
     * {@see leftJoin()} and expose `orders.delivery_date`, `orders.created_at`
     * and `table_sessions.opened_at`.
     *
     * @return literal-string
     */
    public function expression(): string
    {
        return 'COALESCE('
            .'orders.delivery_date, '
            ."(table_sessions.opened_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date, "
            ."(orders.created_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date"
            .')';
    }

    /**
     * The bindings for one occurrence of {@see expression()}: the validated
     * business time zone, once per `?`.
     *
     * @return array{string, string}
     */
    public function bindings(): array
    {
        $timezone = $this->timezone();

        return [$timezone, $timezone];
    }

    /**
     * Left join `table_sessions` onto an `orders` row so {@see expression()} can
     * read its `opened_at`. Safe to apply unconditionally: `order_id` is unique.
     */
    public function leftJoin(Builder $query): Builder
    {
        return $query->leftJoin('table_sessions', 'table_sessions.order_id', '=', 'orders.id');
    }

    /**
     * Left join `table_sessions` and restrict to orders whose sales business date
     * falls within the inclusive [$startDate, $endDate] range.
     */
    public function wherePeriod(Builder $query, string $startDate, string $endDate): Builder
    {
        return $this->leftJoin($query)
            ->whereRaw($this->expression().' BETWEEN ? AND ?', [...$this->bindings(), $startDate, $endDate]);
    }

    /**
     * The business time zone, validated against the IANA database (defence in
     * depth even though it is passed as a bound parameter).
     */
    private function timezone(): string
    {
        $timezone = (string) config('orders.timezone');

        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw new RuntimeException("Invalid ORDERS_TIMEZONE for sales business date: {$timezone}");
        }

        return $timezone;
    }
}
