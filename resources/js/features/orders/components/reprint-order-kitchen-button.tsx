import { router, usePage } from '@inertiajs/react';
import { ChefHat } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import type { AdminOrder } from '@/features/orders/types';

/** Reprints the order's latest kitchen ticket (comanda) from the order detail, reusing its frozen payload. */
export function ReprintOrderKitchenButton({
    order,
    className,
}: {
    order: AdminOrder;
    className?: string;
}) {
    const { props } = usePage<{ auth: { permissions: string[] } }>();
    const [sending, setSending] = useState(false);

    if (
        !props.auth.permissions.includes('orders.manage') ||
        order.status === 'cancelled'
    ) {
        return null;
    }

    const reprint = () =>
        router.post(
            `/admin/orders/${order.id}/reprint-kitchen`,
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onError: (errors) =>
                    toast.error(
                        errors.order ?? 'No se pudo enviar la comanda.',
                    ),
            },
        );

    return (
        <Button
            type="button"
            variant="outline"
            className={className}
            disabled={sending}
            onClick={reprint}
        >
            <ChefHat /> Reimprimir comanda
        </Button>
    );
}
