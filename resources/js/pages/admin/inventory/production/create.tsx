import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AdminPageShell } from '@/components/shared/admin-page-shell';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { adminBreadcrumbRoot } from '@/features/admin-navigation/model';
import { FormField } from '@/features/inventory/components/form-field';
import {
    formatInventoryQuantity,
    inventoryUnitName,
    multiplyDecimal,
} from '@/features/inventory/presentation';
import { costCoverageLabels } from '@/features/inventory/recipes/presentation';
import type { RecipeVersion } from '@/features/inventory/recipes/types';
import type { InventoryUnit } from '@/features/inventory/types';
import { formatCost as money } from '@/lib/format';
export default function CreateProduction({
    versions,
    units,
    business_today,
}: {
    versions: RecipeVersion[];
    units: InventoryUnit[];
    business_today: string;
}) {
    const permissions = usePage().props.auth?.permissions ?? [];
    const [search, setSearch] = useState('');
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm({
        recipe_version_id: String(versions.length === 1 ? versions[0].id : ''),
        output_unit_id: String(
            versions.length === 1 ? versions[0].output_unit_id : '',
        ),
        actual_output_quantity: '',
        effective_date: business_today,
        idempotency_key: key,
        notes: '',
    });
    const version = versions.find(
        (v) => String(v.id) === form.data.recipe_version_id,
    );

    const outputCount = form.data.actual_output_quantity.trim();
    const multiplier =
        version?.scale_by_output && /^\d{1,14}$/.test(outputCount)
            ? BigInt(outputCount)
            : 0n;

    return (
        <AdminPageShell
            title="Registrar producción"
            description="Para producir un insumo, primero necesitás una receta vigente que lo tenga como salida."
            breadcrumbs={[
                ...adminBreadcrumbRoot(permissions),
                { title: 'Inventario', href: '/admin/inventory' },
                { title: 'Producción', href: '/admin/inventory/production' },
                { title: 'Registrar producción', href: '' },
            ]}
            actions={
                <Button asChild variant="outline">
                    <Link href="/admin/inventory/recipes/create">
                        Crear una receta
                    </Link>
                </Button>
            }
        >
            <Head title="Registrar producción" />
            <Card className="admin-ui admin-panel admin-form-content">
                <CardContent>
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/admin/inventory/production');
                        }}
                    >
                        <FormField id="production-search" label="Buscar receta">
                            <Input
                                id="production-search"
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="production-version"
                            label="Receta vigente"
                        >
                            <select
                                id="production-version"
                                className="min-h-11 w-full min-w-0 rounded-md border bg-admin-canvas px-3"
                                value={form.data.recipe_version_id}
                                required
                                onChange={(e) => {
                                    const v = versions.find(
                                        (v) => String(v.id) === e.target.value,
                                    );
                                    form.setData({
                                        ...form.data,
                                        recipe_version_id: e.target.value,
                                        output_unit_id: String(
                                            v?.output_unit_id ?? '',
                                        ),
                                    });
                                }}
                            >
                                <option value="">Seleccionar receta</option>
                                {versions
                                    .filter(
                                        (v) =>
                                            v.id === version?.id ||
                                            v.recipe_name_snapshot
                                                .toLocaleLowerCase()
                                                .includes(
                                                    search.toLocaleLowerCase(),
                                                ),
                                    )
                                    .map((v) => (
                                        <option key={v.id} value={v.id}>
                                            {v.recipe_name_snapshot} · v
                                            {v.version}
                                        </option>
                                    ))}
                            </select>
                        </FormField>
                        {version && (
                            <aside className="grid gap-2 rounded-lg border border-admin-border p-4">
                                <p>
                                    {version.scale_by_output
                                        ? 'Fórmula de referencia:'
                                        : 'Salida esperada:'}{' '}
                                    {formatInventoryQuantity(
                                        version.expected_output_quantity,
                                        version.output_unit,
                                    )}
                                </p>
                                <ul>
                                    {version.ingredients.map((i) => (
                                        <li key={i.id}>
                                            {i.item.name}:{' '}
                                            {formatInventoryQuantity(
                                                i.quantity,
                                                i.unit,
                                            )}
                                        </li>
                                    ))}
                                </ul>
                                <p>
                                    {version.scale_by_output
                                        ? 'Costo estimado por unidad:'
                                        : 'Estimación actual:'}{' '}
                                    {money(
                                        version.current_cost
                                            .estimated_total_cost,
                                    )}{' '}
                                    ·{' '}
                                    {
                                        costCoverageLabels[
                                            version.current_cost.status
                                        ]
                                    }
                                </p>
                                <p className="text-sm">
                                    {version.scale_by_output
                                        ? 'El consumo se multiplica por la cantidad producida. El costo se toma del stock de ingredientes.'
                                        : 'Un lote consume esta fórmula una vez. La salida real no escala los ingredientes; cambia el costo por unidad producida.'}
                                </p>
                            </aside>
                        )}
                        <div className="grid gap-4 md:grid-cols-3">
                            <FormField
                                id="production-actual"
                                label={
                                    version?.scale_by_output
                                        ? 'Unidades producidas'
                                        : 'Cantidad real producida'
                                }
                            >
                                <Input
                                    id="production-actual"
                                    inputMode={
                                        version?.scale_by_output
                                            ? 'numeric'
                                            : 'decimal'
                                    }
                                    pattern={
                                        version?.scale_by_output
                                            ? '[0-9]+'
                                            : undefined
                                    }
                                    value={form.data.actual_output_quantity}
                                    required
                                    onChange={(e) =>
                                        form.setData(
                                            'actual_output_quantity',
                                            e.target.value,
                                        )
                                    }
                                />
                            </FormField>
                            {!version?.scale_by_output && (
                                <FormField
                                    id="production-unit"
                                    label="Unidad producida"
                                >
                                    <select
                                        id="production-unit"
                                        className="min-h-11 w-full min-w-0 rounded-md border bg-admin-canvas px-3"
                                        required
                                        value={form.data.output_unit_id}
                                        onChange={(e) =>
                                            form.setData(
                                                'output_unit_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Seleccionar unidad
                                        </option>
                                        {units
                                            .filter(
                                                (u) =>
                                                    u.family ===
                                                    version?.output_item
                                                        .unit_family,
                                            )
                                            .map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {inventoryUnitName(u)}
                                                </option>
                                            ))}
                                    </select>
                                </FormField>
                            )}
                            <FormField
                                id="production-date"
                                label="Fecha de producción"
                            >
                                <Input
                                    id="production-date"
                                    type="date"
                                    value={form.data.effective_date}
                                    required
                                    onChange={(e) =>
                                        form.setData(
                                            'effective_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </FormField>
                        </div>
                        {version?.scale_by_output && (
                            <div aria-live="polite">
                                {multiplier > 0n && (
                                    <aside className="grid gap-2 rounded-lg border border-admin-border p-4">
                                        <p className="font-semibold">
                                            Consumo para esta producción
                                        </p>
                                        <ul>
                                            {version.ingredients.map(
                                                (ingredient) => (
                                                    <li key={ingredient.id}>
                                                        {ingredient.item.name}:{' '}
                                                        {formatInventoryQuantity(
                                                            multiplyDecimal(
                                                                ingredient.quantity,
                                                                multiplier,
                                                            ) ?? '',
                                                            ingredient.unit,
                                                        )}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </aside>
                                )}
                            </div>
                        )}
                        <FormField id="production-notes" label="Notas">
                            <Input
                                id="production-notes"
                                maxLength={240}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                            />
                        </FormField>
                        {Object.keys(form.errors).length > 0 && (
                            <ul role="alert">
                                {Object.entries(form.errors).map(([k, v]) => (
                                    <li key={k}>{v}</li>
                                ))}
                            </ul>
                        )}
                        <Button
                            type="submit"
                            className="justify-self-start"
                            disabled={
                                form.processing ||
                                !version ||
                                (version.scale_by_output && multiplier === 0n)
                            }
                        >
                            {form.processing
                                ? 'Registrando…'
                                : 'Confirmar producción'}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </AdminPageShell>
    );
}
