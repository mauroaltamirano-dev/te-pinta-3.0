import { Head } from '@inertiajs/react';
import { ShoppingBasket } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent } from '@/components/ui/sheet';
import type { AdminOrderOptions } from '@/features/orders/admin-order-types';
import { OrderContinuationPanel } from '@/features/orders/components/order-continuation-panel';
import { QuickOrderCatalog } from '@/features/orders/components/quick-order-catalog';
import { QuickOrderDraftPanel } from '@/features/orders/components/quick-order-draft-panel';
import { useAdminOrderDraft } from '@/features/orders/hooks/use-admin-order-draft';

export default function AdminHome({
    products,
    customers,
    addons,
    today,
    assorted_dozen_price,
}: AdminOrderOptions) {
    const draft = useAdminOrderDraft(
        customers,
        today,
        products,
        assorted_dozen_price,
    );
    const [continuationOpen, setContinuationOpen] = useState(false);
    const [mobileCartOpen, setMobileCartOpen] = useState(false);
    const totalUnits = draft.form.data.items.reduce(
        (total, item) => total + item.quantity,
        0,
    );

    return (
        <>
            <Head title="Nuevo pedido" />
            <div className="font-orders lg:grid lg:h-screen lg:grid-cols-[minmax(0,1fr)_clamp(22.5rem,34.25vw,25.5625rem)]">
                <QuickOrderCatalog
                    products={products}
                    draft={draft}
                    today={today}
                />
                <div className="hidden lg:block">
                    <QuickOrderDraftPanel
                        products={products}
                        draft={draft}
                        onContinue={() => setContinuationOpen(true)}
                    />
                </div>
            </div>
            <Button
                type="button"
                size="lg"
                onClick={() => setMobileCartOpen(true)}
                className="fixed right-4 bottom-24 z-40 h-12 shadow-admin-nav-active lg:hidden"
            >
                <ShoppingBasket /> Pedido
                {totalUnits > 0 && (
                    <span className="rounded-full bg-admin-surface/20 px-2 py-0.5 tabular-nums">
                        {totalUnits}
                    </span>
                )}
            </Button>
            <Sheet open={mobileCartOpen} onOpenChange={setMobileCartOpen}>
                <SheetContent
                    side="bottom"
                    overlayClassName="bg-overlay/70"
                    className="admin-shell max-h-[90vh] gap-0 overflow-y-auto border-admin-border bg-admin-canvas p-3 lg:hidden"
                >
                    <QuickOrderDraftPanel
                        products={products}
                        draft={draft}
                        onContinue={() => {
                            setMobileCartOpen(false);
                            setContinuationOpen(true);
                        }}
                        onQuickCreated={() => setMobileCartOpen(false)}
                    />
                </SheetContent>
            </Sheet>
            <OrderContinuationPanel
                open={continuationOpen}
                onClose={() => {
                    setContinuationOpen(false);

                    // The draft panel offers "Pedido rápido", always a pickup, so its total must not carry a delivery fee.
                    if (draft.form.data.delivery_type === 'delivery') {
                        draft.selectDeliveryType('pickup');
                    }
                }}
                draft={draft}
                customers={customers}
                addons={addons}
            />
        </>
    );
}
