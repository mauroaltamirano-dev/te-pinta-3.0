import { Minus, Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { AdminProductOption } from '../admin-order-types';
import type { AdminOrderDraft } from '../hooks/use-admin-order-draft';
import { useProductCategoryGrid } from '../use-product-category-grid';
import { AssortedDozenField } from './assorted-dozen-field';
import {
    CategoryFilterTabs,
    CategoryGroupHeading,
    SubcategoryFilterPills,
} from './category-filter';
import { PizzaCombinationField } from './pizza-combination-field';

// The full-form cards carry inline controls (+Unidad/+6/+12, quitar), so the grid stays
// roomier than Vender's denser catalogue.
const productGridClassName =
    'grid gap-3 sm:grid-cols-2 min-[90rem]:grid-cols-3';

export function AdminProductSelector({
    products,
    draft,
}: {
    products: AdminProductOption[];
    draft: AdminOrderDraft;
}) {
    const grid = useProductCategoryGrid(products);

    return (
        <div className="grid gap-5">
            <div className="empty:hidden">
                <AssortedDozenField {...draft.assortedDozen} />
                <PizzaCombinationField {...draft.pizzaCombinations} />
            </div>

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

            {products.length === 0 ? (
                <div className="grid min-h-48 place-items-center rounded-lg border border-dashed border-admin-border text-center text-admin-text-secondary">
                    No hay productos disponibles.
                </div>
            ) : grid.isGrouped ? (
                <div className="space-y-6">
                    {grid.groupedProducts.map((group) => (
                        <section key={group.category.id}>
                            <CategoryGroupHeading
                                name={group.category.name}
                                count={group.products.length}
                            />
                            <div className={productGridClassName}>
                                {group.products.map((product) => (
                                    <ProductRow
                                        key={product.id}
                                        product={product}
                                        draft={draft}
                                    />
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            ) : (
                <div className={productGridClassName}>
                    {grid.visibleProducts.map((product) => (
                        <ProductRow
                            key={product.id}
                            product={product}
                            draft={draft}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

function ProductRow({
    product,
    draft,
}: {
    product: AdminProductOption;
    draft: AdminOrderDraft;
}) {
    const quantity =
        draft.form.data.items.find((item) => item.product_id === product.id)
            ?.quantity ?? 0;

    return (
        <article className="grid gap-3 rounded-lg border border-border p-3">
            <div>
                <p className="font-medium">{product.name}</p>
                <p className="text-xs text-muted-foreground">
                    Cantidad: {quantity}
                </p>
                {product.is_sellable === false && (
                    <p className="mt-1 text-xs font-medium text-warning">
                        Producto actualmente no disponible
                    </p>
                )}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    aria-label={`Agregar una unidad de ${product.name}`}
                    onClick={() => draft.changeProduct(product.id, 1)}
                    disabled={product.is_sellable === false}
                >
                    <Plus /> Unidad
                </Button>
                {product.pricing_family === 'empanada' && (
                    <>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            aria-label={`Agregar media docena de ${product.name}`}
                            onClick={() => draft.changeProduct(product.id, 6)}
                            disabled={product.is_sellable === false}
                        >
                            +6
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            aria-label={`Agregar una docena de ${product.name}`}
                            onClick={() => draft.changeProduct(product.id, 12)}
                            disabled={product.is_sellable === false}
                        >
                            +12
                        </Button>
                    </>
                )}
                {quantity > 0 && (
                    <>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={`Quitar una unidad de ${product.name}`}
                            onClick={() => draft.changeProduct(product.id, -1)}
                            disabled={product.is_sellable === false}
                        >
                            <Minus />
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={`Eliminar ${product.name} del pedido`}
                            onClick={() => draft.removeProduct(product.id)}
                        >
                            <Trash2 />
                        </Button>
                    </>
                )}
            </div>
        </article>
    );
}
