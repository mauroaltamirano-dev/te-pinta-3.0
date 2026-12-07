import { Head, Link, usePage } from '@inertiajs/react';
import { AdminEmptyState } from '@/components/shared/admin-empty-state';
import { AdminPageShell } from '@/components/shared/admin-page-shell';
import { Button } from '@/components/ui/button';
import { CardContent } from '@/components/ui/card';
import { adminBreadcrumbRoot } from '@/features/admin-navigation/model';
import { formatInventoryQuantity } from '@/features/inventory/presentation';
import { PageLinks } from '@/features/inventory/recipes/page-links';
import { costCoverageLabels } from '@/features/inventory/recipes/presentation';
import type { ProductionBatch } from '@/features/inventory/recipes/types';
import type { Pagination } from '@/features/inventory/types';
import { formatCost as money } from '@/lib/format';
export default function Production({
    batches,
}: {
    batches: Pagination<ProductionBatch>;
}) {
    const page = usePage();
    const permissions = page.props.auth?.permissions ?? [];

    return (
        <AdminPageShell
            title="Producción"
            description="Revisá los lotes, las cantidades producidas y sus costos históricos."
            breadcrumbs={[
                ...adminBreadcrumbRoot(permissions),
                { title: 'Inventario', href: '/admin/inventory' },
                { title: 'Producción', href: '' },
            ]}
            actions={
                <Button asChild>
                    <Link href="/admin/inventory/production/create">
                        Registrar producción
                    </Link>
                </Button>
            }
        >
            <Head title="Producción" />
            {!batches.data.length && (
                <AdminEmptyState
                    title="No hay producción registrada"
                    description="Creá una receta vigente y luego registrá la cantidad real producida."
                    action={
                        <Button asChild variant="outline">
                            <Link href="/admin/inventory/recipes/create">
                                Crear receta
                            </Link>
                        </Button>
                    }
                />
            )}
            <div className="grid gap-4 lg:grid-cols-2">
                {batches.data.map((b) => (
                    <article key={b.id} className="admin-ui admin-panel border">
                        <CardContent className="grid gap-2">
                            <Link
                                className="w-fit font-semibold text-admin-accent-text underline-offset-4 hover:underline"
                                href={`/admin/inventory/production/${b.id}`}
                            >
                                {b.recipe_version.recipe_name_snapshot} · Lote #
                                {b.id}
                            </Link>
                            <p className="text-sm text-admin-text-secondary">
                                {b.effective_date.slice(0, 10)} · Producido:{' '}
                                {formatInventoryQuantity(
                                    b.actual_output_base_quantity,
                                    b.output_item.base_unit,
                                )}
                            </p>
                            <p className="text-sm text-admin-text-secondary">
                                Costo histórico: {money(b.total_cost)} ·{' '}
                                {costCoverageLabels[b.cost_coverage]}
                                {b.reversal && ' · Revertido'}
                            </p>
                        </CardContent>
                    </article>
                ))}
            </div>
            <PageLinks
                path="/admin/inventory/production"
                current={batches.current_page}
                last={batches.last_page}
            />
        </AdminPageShell>
    );
}
