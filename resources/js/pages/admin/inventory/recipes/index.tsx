import { Head, Link, usePage } from '@inertiajs/react';
import { AdminEmptyState } from '@/components/shared/admin-empty-state';
import { AdminPageShell } from '@/components/shared/admin-page-shell';
import { AdminSectionNavigation } from '@/components/shared/admin-section-navigation';
import { Button } from '@/components/ui/button';
import { CardContent } from '@/components/ui/card';
import { adminBreadcrumbRoot } from '@/features/admin-navigation/model';
import { PageLinks } from '@/features/inventory/recipes/page-links';
import type { Recipe } from '@/features/inventory/recipes/types';
import type { Pagination } from '@/features/inventory/types';
export default function Recipes({
    recipes,
    view,
}: {
    recipes: Pagination<Recipe>;
    view: 'active' | 'retired';
}) {
    const page = usePage();
    const permissions = page.props.auth?.permissions ?? [];

    return (
        <AdminPageShell
            title="Recetas"
            description="Definí qué insumos usa una tanda y cuánto esperás producir."
            breadcrumbs={[
                ...adminBreadcrumbRoot(permissions),
                { title: 'Inventario', href: '/admin/inventory' },
                { title: 'Recetas', href: '' },
            ]}
            actions={
                <Button asChild>
                    <Link href="/admin/inventory/recipes/create">
                        Crear receta
                    </Link>
                </Button>
            }
            navigation={
                <AdminSectionNavigation
                    label="Estado de recetas"
                    currentUrl={page.url}
                    activeHref={`/admin/inventory/recipes?view=${view}`}
                    items={[
                        {
                            label: 'Activas',
                            href: '/admin/inventory/recipes?view=active',
                        },
                        {
                            label: 'Retiradas',
                            href: '/admin/inventory/recipes?view=retired',
                        },
                    ]}
                />
            }
        >
            <Head title="Recetas" />
            {!recipes.data.length && (
                <AdminEmptyState
                    title={
                        view === 'active'
                            ? 'Todavía no hay recetas activas'
                            : 'No hay recetas retiradas'
                    }
                    description={
                        view === 'active'
                            ? 'Para registrar producción, se necesita una fórmula con ingredientes y salida esperada.'
                            : 'Las recetas que retires aparecen acá sin perder sus versiones.'
                    }
                />
            )}
            <div className="grid gap-4 lg:grid-cols-2">
                {recipes.data.map((r) => (
                    <article key={r.id} className="admin-ui admin-panel border">
                        <CardContent className="grid gap-2">
                            <Link
                                className="w-fit font-semibold text-admin-accent-text underline-offset-4 hover:underline"
                                href={`/admin/inventory/recipes/${r.id}`}
                            >
                                {r.name}
                            </Link>
                            <p className="text-sm text-admin-text-secondary">
                                {r.versions_count}{' '}
                                {r.versions_count === 1
                                    ? 'versión'
                                    : 'versiones'}{' '}
                                · {r.is_active ? 'Activa' : 'Retirada'}
                            </p>
                        </CardContent>
                    </article>
                ))}
            </div>
            <PageLinks
                path="/admin/inventory/recipes"
                current={recipes.current_page}
                last={recipes.last_page}
                view={view}
            />
        </AdminPageShell>
    );
}
