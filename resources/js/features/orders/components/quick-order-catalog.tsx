import { ImageIcon, Minus } from 'lucide-react';
import { AdminModuleNavigation } from '@/components/shared/admin-module-navigation';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { AdminProductOption } from '../admin-order-types';
import type { AdminOrderDraft } from '../hooks/use-admin-order-draft';
import type { SalesStock } from '../hooks/use-sales-stock';
import { useSalesStock } from '../hooks/use-sales-stock';
import { useProductCategoryGrid } from '../use-product-category-grid';
import {
    CategoryFilterTabs,
    CategoryGroupHeading,
    SubcategoryFilterPills,
} from './category-filter';

// Denser grid shared by the flat (single category) and grouped ("Todas") layouts.
const productGridClassName =
    'grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-3 min-[90rem]:grid-cols-4';

export function QuickOrderCatalog({
    products,
    draft,
    today,
}: {
    products: AdminProductOption[];
    draft: AdminOrderDraft;
    today: string;
}) {
    const { stockByProduct, stale } = useSalesStock();
    const grid = useProductCategoryGrid(products);
    const visibleProducts = grid.visibleProducts;

    return (
        <section className="min-w-0 px-3 py-4 sm:p-6 lg:h-screen lg:overflow-y-auto">
            <header className="mb-5 sm:mb-6">
                {/* The POS home hides the layout's module tabs: Mesas and Impresión start here. */}
                <div className="mb-4 empty:hidden">
                    <AdminModuleNavigation />
                </div>
                <p className="text-sm text-admin-text-secondary">
                    {new Intl.DateTimeFormat('es-AR', {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                    }).format(new Date(`${today}T12:00:00`))}
                </p>
                <h1 className="mt-1 text-2xl font-semibold">Nuevo pedido</h1>
            </header>

            <CategoryFilterTabs
                categories={grid.categories}
                activeCategory={grid.activeCategory}
                onSelect={grid.selectCategory}
            />

            <SubcategoryFilterPills
                subcategories={grid.subcategories}
                activeSubcategory={grid.activeSubcategory}
                onSelect={grid.setActiveSubcategory}
            />

            <div className="mb-5 flex items-end justify-between gap-3 sm:mb-6 sm:gap-4">
                <div>
                    <h2 className="text-lg font-semibold sm:text-xl">
                        Elegí las variedades
                    </h2>
                    <p className="mt-1 text-sm text-admin-text-secondary">
                        Sumá o restá por docena, media docena o unidad.
                    </p>
                </div>
                <span className="shrink-0 text-xs text-admin-text-secondary sm:text-sm">
                    {visibleProducts.length} disponibles
                </span>
            </div>

            {stale && (
                <p
                    role="status"
                    className="mb-3 text-xs text-admin-text-secondary"
                >
                    No se pudo actualizar el stock. Los valores visibles son los
                    últimos consultados.
                </p>
            )}

            {products.length === 0 ? (
                <div className="grid min-h-64 place-items-center rounded-2xl border border-dashed border-admin-border text-center text-admin-text-secondary">
                    No hay productos disponibles para vender.
                </div>
            ) : grid.isGrouped ? (
                <div className="space-y-6 sm:space-y-8">
                    {grid.groupedProducts.map((group) => (
                        <section key={group.category.id}>
                            <CategoryGroupHeading
                                name={group.category.name}
                                count={group.products.length}
                            />
                            <div className={productGridClassName}>
                                {group.products.map((product) => (
                                    <ProductCard
                                        key={product.id}
                                        product={product}
                                        draft={draft}
                                        stock={stockByProduct[product.id]}
                                    />
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            ) : (
                <div className={productGridClassName}>
                    {visibleProducts.map((product) => (
                        <ProductCard
                            key={product.id}
                            product={product}
                            draft={draft}
                            stock={stockByProduct[product.id]}
                        />
                    ))}
                </div>
            )}
        </section>
    );
}

function ProductCard({
    product,
    draft,
    stock,
}: {
    product: AdminProductOption;
    draft: AdminOrderDraft;
    stock?: SalesStock;
}) {
    const quantity =
        draft.form.data.items.find((line) => line.product_id === product.id)
            ?.quantity ?? 0;
    const increments = product.pricing_family === 'empanada' ? [12, 6, 1] : [1];

    return (
        <article className="relative flex flex-col rounded-xl bg-admin-surface p-3 sm:p-3.5">
            {quantity > 0 && (
                <span className="absolute -top-2 -right-2 grid size-7 place-items-center rounded-full bg-admin-accent text-sm font-semibold text-admin-on-accent tabular-nums shadow-admin-nav-active">
                    {quantity}
                </span>
            )}
            <div className="flex items-start gap-3">
                <span className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg bg-admin-surface-raised sm:size-14">
                    {product.image_url ? (
                        <img
                            src={product.image_url}
                            alt=""
                            className="size-full object-cover"
                        />
                    ) : (
                        <ImageIcon
                            className="size-6 text-admin-text-tertiary sm:size-7"
                            strokeWidth={1.4}
                        />
                    )}
                </span>
                <div className="min-w-0 flex-1">
                    <span className="line-clamp-2 text-sm leading-tight font-medium">
                        {product.name}
                    </span>
                    <span className="mt-0.5 block truncate text-xs text-admin-text-tertiary">
                        {product.subcategory
                            ? `${product.category.name} · ${product.subcategory.name}`
                            : product.category.name}
                    </span>
                </div>
            </div>

            <div className="mt-2.5 text-admin-text-secondary">
                <span className="block text-[0.6875rem] font-medium uppercase">
                    {product.pricing_family === 'empanada'
                        ? 'Desde · docena cocinada'
                        : 'Precio por unidad'}
                </span>
                <span className="mt-0.5 block text-sm font-semibold text-admin-text-primary tabular-nums">
                    {formatMoney(
                        product.pricing_family === 'empanada'
                            ? product.dozen_price
                            : product.unit_price,
                    )}
                </span>
            </div>

            <SalesStockBadge stock={stock} />

            <div
                className={cn(
                    'mt-auto grid gap-1.5 pt-3',
                    product.pricing_family === 'empanada'
                        ? 'grid-cols-4'
                        : 'grid-cols-2',
                )}
                aria-label={`Agregar o quitar ${product.name} del pedido`}
            >
                <button
                    type="button"
                    disabled={quantity === 0}
                    aria-label={`Quitar una unidad de ${product.name}`}
                    onClick={() => draft.changeProduct(product.id, -1)}
                    className="grid h-11 place-items-center rounded-lg border border-admin-control-border bg-admin-surface-raised text-admin-text-secondary transition-[border-color,background-color,transform] hover:bg-admin-surface-raised/70 focus-visible:ring-2 focus-visible:ring-admin-accent focus-visible:outline-none active:scale-[0.96] disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <Minus className="size-4" />
                </button>
                {increments.map((increment) => (
                    <button
                        key={increment}
                        type="button"
                        aria-label={`Agregar ${increment} ${increment === 1 ? 'unidad' : 'unidades'} de ${product.name}`}
                        onClick={() =>
                            draft.changeProduct(product.id, increment)
                        }
                        className="h-11 rounded-lg border border-admin-accent/50 bg-admin-action text-xs font-semibold text-admin-accent-text transition-[border-color,background-color,transform] hover:border-admin-accent hover:bg-admin-accent/35 focus-visible:ring-2 focus-visible:ring-admin-accent focus-visible:outline-none active:scale-[0.96] sm:text-sm"
                    >
                        {increment}
                    </button>
                ))}
            </div>
        </article>
    );
}

const stockNumber = new Intl.NumberFormat('es-AR');

function SalesStockBadge({ stock }: { stock?: SalesStock }) {
    if (!stock) {
        return null;
    }

    const empty = stock.units === '0';
    let label = 'Stock sin configurar';

    if (stock.kind === 'untracked') {
        label = 'Sin control de stock';
    } else if (empty) {
        label = 'Sin stock';
    } else if (stock.units !== null) {
        const units = stockNumber.format(BigInt(stock.units));
        label =
            stock.kind === 'counted'
                ? units + (stock.units === '1' ? ' disponible' : ' disponibles')
                : 'Hasta ' + units + ' por insumos';
    }

    return (
        <p
            className={cn(
                'mt-2 w-fit max-w-full rounded-full px-2 py-0.5 text-xs font-medium tabular-nums',
                empty
                    ? 'bg-danger-subtle text-danger'
                    : stock.kind === 'counted'
                      ? 'bg-success-subtle text-success'
                      : 'bg-admin-surface-raised text-admin-text-secondary',
            )}
        >
            {label}
        </p>
    );
}
