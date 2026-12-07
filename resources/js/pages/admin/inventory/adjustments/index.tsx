import { Head, Link, usePage } from '@inertiajs/react';
import { AdminPageShell } from '@/components/shared/admin-page-shell';
import { Card, CardContent } from '@/components/ui/card';
import { adminBreadcrumbRoot } from '@/features/admin-navigation/model';
import { AdjustmentForm } from '@/features/inventory/adjustments/form';
import { adjustmentTypes } from '@/features/inventory/adjustments/presentation';
import type {
    Adjustment,
    AdjustmentItem,
} from '@/features/inventory/adjustments/types';
import { formatInventoryQuantity } from '@/features/inventory/presentation';
import { PageLinks } from '@/features/inventory/recipes/page-links';
import { costCoverageLabels } from '@/features/inventory/recipes/presentation';
import type { InventoryUnit, Pagination } from '@/features/inventory/types';
import { formatCost as money } from '@/lib/format';
export default function Adjustments({
    items,
    units,
    business_today,
    adjustments,
}: {
    items: AdjustmentItem[];
    units: InventoryUnit[];
    business_today: string;
    adjustments: Pagination<Adjustment>;
}) {
    const permissions = usePage().props.auth?.permissions ?? [];

    return (
        <AdminPageShell
            title="Ajustes de inventario"
            description="Corregí cantidades, registrá pérdidas y revisá el historial de ajustes."
            breadcrumbs={[
                ...adminBreadcrumbRoot(permissions),
                { title: 'Inventario', href: '/admin/inventory' },
                { title: 'Ajustes de inventario', href: '' },
            ]}
        >
            <Head title="Ajustes de inventario" />
            <Card className="admin-ui admin-panel admin-form-content">
                <CardContent>
                    <AdjustmentForm
                        items={items}
                        units={units}
                        today={business_today}
                    />
                </CardContent>
            </Card>
            <h2 className="admin-section-title">Historial de ajustes</h2>
            {!adjustments.data.length && (
                <p>
                    No hay ajustes registrados. Seleccionar un item y un tipo,
                    revisar la vista previa y confirmar.
                </p>
            )}
            {adjustments.data.map((a) => (
                <article className="grid gap-2 rounded border p-4" key={a.id}>
                    <Link
                        className="font-semibold underline"
                        href={`/admin/inventory/adjustments/${a.id}`}
                    >
                        {adjustmentTypes[a.type]} · {a.item.name} · #{a.id}
                    </Link>
                    <p>
                        {a.effective_date.slice(0, 10)} ·{' '}
                        {formatInventoryQuantity(a.delta, a.item.base_unit)}
                    </p>
                    <p>
                        Costo histórico: {money(a.cost_total)} ·{' '}
                        {costCoverageLabels[a.cost_coverage]}
                        {a.reversal && ' · Revertido'}
                    </p>
                </article>
            ))}
            <PageLinks
                path="/admin/inventory/adjustments"
                current={adjustments.current_page}
                last={adjustments.last_page}
            />
        </AdminPageShell>
    );
}
