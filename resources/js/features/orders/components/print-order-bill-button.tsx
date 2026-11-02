import { router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import type { AdminOrder } from '@/features/orders/types';

/** Sends the order's detailed bill to the print station queue; the server decides whether it can print. */
export function PrintOrderBillButton({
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

    const print = () =>
        router.post(
            `/admin/orders/${order.id}/bill`,
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onError: (errors) =>
                    toast.error(errors.order ?? 'No se pudo enviar la cuenta.'),
            },
        );

    return (
        <Button
            type="button"
            variant="outline"
            className={className}
            disabled={sending}
            onClick={print}
        >
            <Printer /> Imprimir cuenta
        </Button>
    );
}
