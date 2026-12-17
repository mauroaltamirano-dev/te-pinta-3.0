import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { ProductAccountingPageProps } from '@/features/accounting/types';
import { PeriodSelector } from '@/features/dashboard/components/period-selector';
import type { DashboardPeriod } from '@/features/dashboard/types';
import { formatInventoryQuantity } from '@/features/inventory/presentation';
import { formatMoney } from '@/lib/format';

export default function AccountingProduct({
    report,
}: ProductAccountingPageProps) {
    const { product, sales, purchases, cost } = report;

    const selectPeriod = (period: DashboardPeriod) =>
        router.get(
            `/admin/accounting/products/${product.id}`,
            { period },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['report'],
            },
        );

    return (
        <>
            <Head title={`Contabilidad · ${product.name}`} />
            <section className="grid gap-5 font-orders sm:gap-6">
                <header className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <Link
                            href="/admin/accounting"
                            className="text-sm text-admin-text-secondary underline underline-offset-2"
                        >
                            Volver a Contabilidad
                        </Link>
                        <p className="mt-2 text-xs font-semibold tracking-[0.16em] text-admin-accent-text uppercase">
                            Detalle por producto
                        </p>
                        <h1 className="mt-1 text-3xl font-semibold tracking-tight text-admin-text-primary">
                            {product.name}
                        </h1>
                        <p className="mt-1 text-sm text-admin-text-secondary">
                            Ventas, compras y ganancia de este producto. Período{' '}
                            {report.range.start_date} a {report.range.end_date}.
                        </p>
                    </div>
                    <PeriodSelector
                        value={report.period}
                        onChange={selectPeriod}
                        periods={[
                            'since_close',
                            'today',
                            'week',
                            'month',
                            'all',
                        ]}
                        ariaLabel="Período del producto"
                    />
                </header>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Stat
                        label="Unidades vendidas"
                        value={String(sales.units_count)}
                    />
                    <Stat
                        label="Ventas · snapshots"
                        value={formatMoney(sales.revenue_total)}
                    />
                    <Stat
                        label="Ganancia bruta (derivada)"
                        value={formatMoney(cost.profit_total)}
                    />
                </div>

                <Panel title="Ventas en el tiempo">
                    <p className="mb-3 text-xs text-admin-text-secondary">
                        Unidades e ingresos por período, según los snapshots de
                        pedidos confirmados. No es la caja del libro de Gestión,
                        que no se desglosa por producto.
                    </p>
                    <SalesEvolution rows={sales.evolution} />
                </Panel>

                <Panel title="Compras de sus insumos">
                    <p className="mb-3 text-xs text-admin-text-secondary">
                        Las compras se registran por insumo, no por producto.
                        Acá se muestran las compras de los insumos que este
                        producto consume.{' '}
                        {purchases.mapping.length > 0 ? (
                            <>
                                Insumos considerados:{' '}
                                {purchases.mapping
                                    .map((item) => item.item_name)
                                    .join(', ')}
                                .
                            </>
                        ) : (
                            'Este producto todavía no tiene insumos de consumo configurados, así que no hay compras para mapear.'
                        )}
                    </p>
                    <PurchasesTable rows={purchases.items} />
                    {purchases.items.length > 0 ? (
                        <dl className="mt-4">
                            <Stat
                                label="Gasto total en insumos"
                                value={formatMoney(purchases.total_spend)}
                            />
                        </dl>
                    ) : null}
                </Panel>

                <Panel title="Costo y ganancia">
                    <p className="mb-3 text-xs text-admin-text-secondary">
                        Reporte analítico derivado: ganancia = ventas
                        (snapshots) − COGS histórico. No es contabilidad formal;
                        el COGS es una estimación, no un hecho financiero.
                        {cost.cost_incomplete
                            ? ' Algún insumo tiene costo desconocido, así que el COGS está incompleto.'
                            : ''}
                    </p>
                    <dl className="grid gap-3 sm:grid-cols-3">
                        <Stat
                            label="Ventas (snapshots)"
                            value={formatMoney(sales.revenue_total)}
                        />
                        <Stat
                            label="COGS histórico"
                            value={formatMoney(cost.cogs_total)}
                        />
                        <Stat
                            label="Ganancia bruta (derivada)"
                            value={formatMoney(cost.profit_total)}
                        />
                    </dl>
                </Panel>
            </section>
        </>
    );
}

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="rounded-2xl border border-admin-border bg-admin-surface p-5">
            <h2 className="text-lg font-semibold text-admin-text-primary">
                {title}
            </h2>
            <div className="mt-3">{children}</div>
        </div>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="bg-admin-background rounded-xl border border-admin-border p-3">
            <dt className="text-xs text-admin-text-secondary">{label}</dt>
            <dd className="mt-1 text-base font-semibold text-admin-text-primary">
                {value}
            </dd>
        </div>
    );
}

function EmptyRow({ children }: { children: ReactNode }) {
    return (
        <p className="py-6 text-center text-sm text-admin-text-secondary">
            {children}
        </p>
    );
}

function SalesEvolution({
    rows,
}: {
    rows: ProductAccountingPageProps['report']['sales']['evolution'];
}) {
    if (rows.length === 0) {
        return <EmptyRow>Sin ventas en este período.</EmptyRow>;
    }

    const max = Math.max(...rows.map((row) => row.revenue_total), 1);

    return (
        <ul className="grid gap-1.5">
            {rows.map((row) => (
                <li key={row.bucket} className="flex items-center gap-3">
                    <span className="w-24 shrink-0 text-xs text-admin-text-secondary tabular-nums">
                        {row.bucket}
                    </span>
                    <span className="bg-admin-background h-3 flex-1 overflow-hidden rounded-full">
                        <span
                            className="block h-full rounded-full bg-admin-accent"
                            style={{
                                width: `${Math.round((row.revenue_total / max) * 100)}%`,
                            }}
                        />
                    </span>
                    <span className="w-16 shrink-0 text-right text-xs text-admin-text-secondary tabular-nums">
                        {row.units_count} u.
                    </span>
                    <span className="w-28 shrink-0 text-right text-xs text-admin-text-primary tabular-nums">
                        {formatMoney(row.revenue_total)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

function PurchasesTable({
    rows,
}: {
    rows: ProductAccountingPageProps['report']['purchases']['items'];
}) {
    if (rows.length === 0) {
        return (
            <EmptyRow>No hubo compras de sus insumos en este período.</EmptyRow>
        );
    }

    return (
        <table className="w-full text-sm">
            <thead>
                <tr className="text-left text-xs text-admin-text-secondary uppercase">
                    <th className="pb-2">Insumo</th>
                    <th className="pb-2 text-right">Veces</th>
                    <th className="pb-2 text-right">Cantidad</th>
                    <th className="pb-2 text-right">Gasto</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr
                        key={row.inventory_item_id}
                        className="border-t border-admin-border/60"
                    >
                        <td className="py-2 text-admin-text-primary">
                            {row.item_name}
                        </td>
                        <td className="py-2 text-right text-admin-text-secondary tabular-nums">
                            {row.purchase_count}
                        </td>
                        <td className="py-2 text-right text-admin-text-secondary tabular-nums">
                            {formatInventoryQuantity(
                                row.base_quantity,
                                row.base_unit_code,
                            )}
                        </td>
                        <td className="py-2 text-right text-admin-text-primary tabular-nums">
                            {formatMoney(row.total_spend)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
