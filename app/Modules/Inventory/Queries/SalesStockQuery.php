<?php

namespace App\Modules\Inventory\Queries;

use App\Core\Tenancy\RestaurantContext;
use Illuminate\Support\Facades\DB;

/** Read-only availability for the Sell catalog, not inventory valuation or reservations. */
final readonly class SalesStockQuery
{
    /**
     * Shared capacity computation: per product, the availability kind and, for a `consume` formula
     * with every component eligible, the whole sellable units as MIN over components of
     * floor(max(balance, 0) / base_quantity). Both the restaurant-wide feed and the single-product
     * lookup reuse this exact expression so the formula never drifts between them.
     */
    private const COMPONENTS_AND_CAPACITY = <<<'SQL'
        components AS (
            SELECT p.id AS product_id, p.restaurant_id, d.mode,
                c.inventory_item_id, c.base_quantity, i.unit_family,
                (i.id IS NOT NULL AND i.is_active AND i.tracks_stock AND i.order_consumption_enabled) AS eligible
            FROM catalog p
            LEFT JOIN inventory_product_consumption_definitions d
                ON d.product_id = p.id AND d.restaurant_id = p.restaurant_id
            LEFT JOIN inventory_product_consumption_versions v
                ON v.id = d.current_version_id AND v.definition_id = d.id
                AND v.restaurant_id = p.restaurant_id AND v.is_active AND v.is_sealed
            LEFT JOIN inventory_product_consumption_components c
                ON c.version_id = v.id AND c.restaurant_id = p.restaurant_id
            LEFT JOIN inventory_items i
                ON i.id = c.inventory_item_id AND i.restaurant_id = p.restaurant_id
        ), balances AS (
            SELECT m.inventory_item_id, SUM(m.quantity) AS quantity
            FROM inventory_stock_movements m
            JOIN (SELECT DISTINCT inventory_item_id, restaurant_id FROM components WHERE eligible) items
                ON items.inventory_item_id = m.inventory_item_id AND items.restaurant_id = m.restaurant_id
            GROUP BY m.inventory_item_id
        )
        SELECT c.product_id,
            CASE
                WHEN c.mode = 'no_inventory' THEN 'untracked'
                WHEN NOT BOOL_AND(c.eligible) THEN 'unknown'
                WHEN COUNT(*) = 1 AND BOOL_AND(c.unit_family = 'count' AND c.base_quantity = 1) THEN 'counted'
                ELSE 'capacity'
            END AS kind,
            CASE WHEN c.mode = 'consume' AND BOOL_AND(c.eligible)
                THEN MIN(DIV(GREATEST(COALESCE(b.quantity, 0), 0), NULLIF(c.base_quantity, 0)))::text
            END AS units
        FROM components c
        LEFT JOIN balances b ON b.inventory_item_id = c.inventory_item_id
        GROUP BY c.product_id, c.mode
        SQL;

    public function __construct(private RestaurantContext $restaurant) {}

    /** @return list<array{product_id: int, kind: string, units: ?string}> */
    public function execute(): array
    {
        // Use one statement so each formula and the movement balances share a snapshot.
        $rows = DB::select(<<<SQL
            WITH catalog AS (
                SELECT p.id, p.restaurant_id
                FROM products p
                JOIN categories k ON k.id = p.category_id AND k.restaurant_id = p.restaurant_id
                WHERE p.restaurant_id = ? AND p.is_available AND p.deleted_at IS NULL
                    AND k.is_active AND k.deleted_at IS NULL
            ), {$this->capacitySql()}
            ORDER BY c.product_id
            SQL, [$this->restaurant->id()]);

        return array_map(static fn ($row): array => [
            'product_id' => (int) $row->product_id,
            'kind' => (string) $row->kind,
            'units' => $row->units === null ? null : (string) $row->units,
        ], array_values($rows));
    }

    /**
     * Capacity for one product, regardless of availability or category state, so the product
     * detail page can show it even when the product is hidden. Reuses the same capacity formula
     * as the Sell feed. Returns null when the product does not exist in the current restaurant.
     *
     * @return array{kind: string, units: ?string}|null
     */
    public function executeForProduct(int $productId): ?array
    {
        $rows = DB::select(<<<SQL
            WITH catalog AS (
                SELECT p.id, p.restaurant_id
                FROM products p
                WHERE p.restaurant_id = ? AND p.id = ? AND p.deleted_at IS NULL
            ), {$this->capacitySql()}
            SQL, [$this->restaurant->id(), $productId]);

        $row = $rows[0] ?? null;

        if ($row === null) {
            return null;
        }

        return [
            'kind' => (string) $row->kind,
            'units' => $row->units === null ? null : (string) $row->units,
        ];
    }

    private function capacitySql(): string
    {
        return self::COMPONENTS_AND_CAPACITY;
    }
}
