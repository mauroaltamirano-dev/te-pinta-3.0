import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ExternalLink } from 'lucide-react';
import { Card } from '@/components/ui/card';
import {
    formatInventoryQuantity,
    inventoryItemHref,
} from '@/features/inventory/presentation';

type Unit = { code: string; symbol: string };

type ItemStock = {
    item_id: number;
    item_name: string;
    unit: Unit;
    stock_quantity: string;
    is_negative: boolean;
};

type Component = ItemStock & { per_unit_quantity: string };

type Recipe = {
    recipe_id: number;
    name: string;
    output: ItemStock;
    ingredients: ItemStock[];
};

type Alert = {
    kind: 'negative' | 'insufficient';
    item_id: number;
    item_name: string;
    message: string;
};

type Props = {
    product: { id: number; name: string };
    can_view_accounting: boolean;
    consumption: {
        configured: boolean;
        mode: 'consume' | 'no_inventory' | null;
        components: Component[];
    };
    sales_stock: { kind: string; units: string | null };
    recipes: Recipe[];
    alerts: Alert[];
};

const ADJUSTMENTS_HREF = '/admin/inventory/adjustments';

/** A read-only base-unit stock figure with no trailing zeros, red when negative. */
function Stock({ item }: { item: ItemStock }) {
    return (
        <span
            className={
                item.is_negative
                    ? 'font-medium text-danger tabular-nums'
                    : 'text-admin-text-secondary tabular-nums'
            }
        >
            {formatInventoryQuantity(item.stock_quantity, item.unit)}
        </span>
    );
}

function ItemLink({ name }: { name: string }) {
    return (
        <Link
            href={inventoryItemHref(name)}
            className="text-admin-accent-text underline underline-offset-2"
        >
            {name}
        </Link>
    );
}

function salesStockLabel(kind: string, units: string | null): string {
    if (kind === 'untracked') {
        return 'Este producto no descuenta stock al venderse.';
    }

    if (kind === 'unknown' || units === null) {
        return 'No se puede calcular la disponibilidad: falta configurar el consumo o algún insumo no descuenta stock.';
    }

    if (units === '0') {
        return 'No hay stock para vender ni una unidad.';
    }

    return `Con el stock actual se pueden vender ${units} unidades.`;
}

export default function ProductShow({
    product,
    can_view_accounting,
    consumption,
    sales_stock,
    recipes,
    alerts,
}: Props) {
    const consumptionHref = `/admin/inventory/product-consumption/${product.id}`;

    return (
        <section className="grid max-w-3xl gap-6 px-5 py-6 text-admin-text-primary sm:px-7">
            <Head title={`Producto · ${product.name}`} />

            <div className="grid gap-2">
                <Link
                    href="/admin/settings/products"
                    className="text-sm text-admin-text-secondary underline underline-offset-2"
                >
                    Volver a Productos
                </Link>
                <h1 className="text-2xl font-semibold">{product.name}</h1>
                <p className="text-sm text-admin-text-secondary">
                    {salesStockLabel(sales_stock.kind, sales_stock.units)}
                </p>
                {can_view_accounting && (
                    <Link
                        href={`/admin/accounting/products/${product.id}`}
                        className="flex items-center gap-1 text-sm text-admin-accent-text underline underline-offset-2"
                    >
                        Ver contabilidad del producto
                        <ExternalLink className="size-3.5" aria-hidden="true" />
                    </Link>
                )}
            </div>

            {alerts.length > 0 && (
                <Card className="admin-ui admin-panel grid gap-3 border-danger/40 bg-danger-subtle">
                    <h2 className="flex items-center gap-2 font-semibold text-danger">
                        <AlertTriangle className="size-4" aria-hidden="true" />
                        Alertas de stock
                    </h2>
                    <ul className="grid gap-3">
                        {alerts.map((alert) => (
                            <li
                                key={`${alert.kind}-${alert.item_id}`}
                                className="grid gap-1 text-sm"
                            >
                                <span>{alert.message}</span>
                                <span className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                                    <Link
                                        href={inventoryItemHref(
                                            alert.item_name,
                                        )}
                                        className="text-admin-accent-text underline underline-offset-2"
                                    >
                                        Ver insumo
                                    </Link>
                                    <Link
                                        href={ADJUSTMENTS_HREF}
                                        className="text-admin-accent-text underline underline-offset-2"
                                    >
                                        Ajustar stock
                                    </Link>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            <Card className="admin-ui admin-panel grid gap-3">
                <div className="flex items-center justify-between gap-3">
                    <h2 className="font-semibold">Consumo físico</h2>
                    <Link
                        href={consumptionHref}
                        className="flex items-center gap-1 text-sm text-admin-accent-text underline underline-offset-2"
                    >
                        Editar consumo
                        <ExternalLink className="size-3.5" aria-hidden="true" />
                    </Link>
                </div>

                {!consumption.configured ? (
                    <p className="text-sm text-admin-text-secondary">
                        Falta configuración: todavía no se sabe qué insumos usa
                        este producto, así que sus pedidos no se van a poder
                        entregar.
                    </p>
                ) : consumption.mode === 'no_inventory' ? (
                    <p className="text-sm text-admin-text-secondary">
                        Sin consumo de stock: este producto no descuenta insumos
                        al entregarse.
                    </p>
                ) : (
                    <ul className="grid gap-2">
                        {consumption.components.map((component) => (
                            <li
                                key={component.item_id}
                                className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-4 gap-y-0.5 border-b border-admin-border pb-2 text-sm last:border-b-0 last:pb-0"
                            >
                                <ItemLink name={component.item_name} />
                                <span className="text-right text-admin-text-secondary">
                                    {formatInventoryQuantity(
                                        component.per_unit_quantity,
                                        component.unit,
                                    )}{' '}
                                    por unidad vendida
                                </span>
                                <span className="text-xs text-admin-text-tertiary">
                                    Stock
                                </span>
                                <span className="text-right">
                                    <Stock item={component} />
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <Card className="admin-ui admin-panel grid gap-3">
                <h2 className="font-semibold">Recetas que lo producen</h2>
                {recipes.length === 0 ? (
                    <p className="text-sm text-admin-text-secondary">
                        Ninguna receta produce este producto.
                    </p>
                ) : (
                    <ul className="grid gap-4">
                        {recipes.map((recipe) => (
                            <li key={recipe.recipe_id} className="grid gap-2">
                                <div className="flex items-center justify-between gap-3">
                                    <Link
                                        href={`/admin/inventory/recipes/${recipe.recipe_id}`}
                                        className="font-medium text-admin-accent-text underline underline-offset-2"
                                    >
                                        {recipe.name}
                                    </Link>
                                    <span className="text-sm">
                                        Produce {recipe.output.item_name}:{' '}
                                        <Stock item={recipe.output} />
                                    </span>
                                </div>
                                <ul className="grid gap-1 pl-4 text-sm">
                                    {recipe.ingredients.map((ingredient) => (
                                        <li
                                            key={ingredient.item_id}
                                            className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4"
                                        >
                                            <ItemLink
                                                name={ingredient.item_name}
                                            />
                                            <span className="text-right">
                                                <Stock item={ingredient} />
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </section>
    );
}
