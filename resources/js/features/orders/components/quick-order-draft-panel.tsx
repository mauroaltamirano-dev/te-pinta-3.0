import { Minus, Plus, ShoppingBasket, Trash2, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { AdminProductOption } from '../admin-order-types';
import type { AdminOrderDraft } from '../hooks/use-admin-order-draft';
import { AssortedDozenField } from './assorted-dozen-field';
import { PizzaCombinationField } from './pizza-combination-field';
import { PriceSummary } from './price-summary';

export function QuickOrderDraftPanel({
    products,
    draft,
    onContinue,
    onQuickCreated,
    onClose,
}: {
    products: AdminProductOption[];
    draft: AdminOrderDraft;
    onContinue: () => void;
    /** Runs after a quick order was created (its result opens in the continuation panel). */
    onQuickCreated?: () => void;
    onClose?: () => void;
}) {
    const selectedProducts = draft.form.data.items.flatMap((line) => {
        const product = products.find((item) => item.id === line.product_id);

        return product ? [{ ...line, product }] : [];
    });

    const totalUnits = selectedProducts.reduce(
        (total, { quantity }) => total + quantity,
        0,
    );
    const isEmpty = selectedProducts.length === 0;

    return (
        <aside className="flex min-h-[34rem] flex-col rounded-lg bg-admin-surface p-5 lg:sticky lg:top-0 lg:h-screen lg:min-h-0 lg:rounded-none lg:rounded-l-lg lg:p-6">
            <header className="flex items-start justify-between gap-4 border-b border-admin-border pb-5">
                <div>
                    <p className="text-xs font-semibold tracking-[0.16em] text-admin-accent-text uppercase">
                        Pedido actual
                    </p>
                    <h2 className="mt-1 text-xl font-semibold">Tu selección</h2>
                </div>
                {onClose && (
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label="Cerrar pedido actual"
                        onClick={onClose}
                    >
                        <X />
                    </Button>
                )}
            </header>

            <div className="min-h-0 flex-1 overflow-y-auto py-5 pe-1">
                {isEmpty ? (
                    <div className="grid min-h-52 place-items-center text-center text-admin-text-secondary">
                        <div>
                            <ShoppingBasket
                                className="mx-auto mb-3 size-9 text-admin-text-tertiary"
                                strokeWidth={1.4}
                            />
                            <p className="font-medium text-admin-text-primary">
                                El pedido está vacío
                            </p>
                            <p className="mt-1 text-sm">
                                Tocá una variedad para empezar.
                            </p>
                        </div>
                    </div>
                ) : (
                    <>
                        <div className="mb-2 flex items-baseline justify-between">
                            <p className="text-xs font-semibold tracking-wide text-admin-text-tertiary uppercase">
                                Productos
                            </p>
                            <p className="text-xs text-admin-text-secondary tabular-nums">
                                {totalUnits}{' '}
                                {totalUnits === 1 ? 'unidad' : 'unidades'}
                            </p>
                        </div>
                        <ul className="grid gap-2">
                            {selectedProducts.map(({ product, quantity }) => (
                                <li
                                    key={product.id}
                                    className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-lg bg-admin-surface-raised p-3"
                                >
                                    <div className="flex min-w-0 items-center gap-3">
                                        <span className="size-10 shrink-0 overflow-hidden rounded-full bg-admin-surface">
                                            {product.image_url && (
                                                <img
                                                    src={product.image_url}
                                                    alt=""
                                                    className="size-full object-cover"
                                                />
                                            )}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">
                                                {product.name}
                                            </p>
                                            <p className="text-xs text-admin-text-secondary">
                                                {product.category.name}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <div className="flex items-center rounded-full border border-admin-border bg-admin-surface">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Quitar una unidad de ${product.name}`}
                                                onClick={() =>
                                                    draft.changeProduct(
                                                        product.id,
                                                        -1,
                                                    )
                                                }
                                                className="size-9 rounded-full"
                                            >
                                                <Minus />
                                            </Button>
                                            <output
                                                aria-label={`Cantidad de ${product.name}: ${quantity}`}
                                                className="min-w-7 text-center font-medium tabular-nums"
                                            >
                                                {quantity}
                                            </output>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Agregar una unidad de ${product.name}`}
                                                onClick={() =>
                                                    draft.changeProduct(
                                                        product.id,
                                                        1,
                                                    )
                                                }
                                                className="size-9 rounded-full"
                                            >
                                                <Plus />
                                            </Button>
                                        </div>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Eliminar ${product.name} del pedido`}
                                            onClick={() =>
                                                draft.removeProduct(product.id)
                                            }
                                            className="size-9 text-admin-accent-text"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}

                <AssortedDozenField {...draft.assortedDozen} />
                <PizzaCombinationField {...draft.pizzaCombinations} />

                <div className="mt-6 grid gap-2">
                    <Label
                        htmlFor="quick-order-notes"
                        className="text-xs font-semibold tracking-wide text-admin-text-tertiary uppercase"
                    >
                        Notas
                    </Label>
                    <Textarea
                        id="quick-order-notes"
                        value={draft.form.data.notes}
                        onChange={(event) =>
                            draft.form.setData('notes', event.target.value)
                        }
                        placeholder="Ej.: sin aceitunas"
                    />
                </div>

                <div className="mt-6 border-t border-admin-border pt-5">
                    <PriceSummary
                        quote={draft.quote}
                        loading={draft.quoteLoading}
                        compact
                    />
                    {draft.quoteError && (
                        <p role="alert" className="mt-3 text-sm text-danger">
                            No pudimos calcular el precio. Intentá nuevamente.
                        </p>
                    )}
                </div>
            </div>

            <div className="grid gap-2 border-t border-admin-border pt-4">
                <Button
                    type="button"
                    size="lg"
                    onClick={onContinue}
                    disabled={isEmpty || draft.quoteLoading || !draft.quote}
                    className="h-12 shadow-admin-nav-active"
                >
                    Continuar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={async () => {
                        if (await draft.submitQuickOrder({ quick: true })) {
                            onQuickCreated?.();
                        }
                    }}
                    disabled={
                        isEmpty ||
                        draft.quoteLoading ||
                        !draft.quote ||
                        draft.submittingQuickOrder
                    }
                    aria-describedby="quick-order-help"
                >
                    Pedido rápido
                </Button>
                <p
                    id="quick-order-help"
                    className="text-xs text-admin-text-secondary"
                >
                    Retiro para hoy, sin datos del cliente: queda pendiente de
                    confirmar y se imprime la comanda.
                </p>
                {!isEmpty && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={draft.discard}
                        className="text-admin-text-secondary"
                    >
                        Descartar pedido
                    </Button>
                )}
            </div>
        </aside>
    );
}
