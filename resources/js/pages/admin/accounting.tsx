import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { AccountingPageProps } from '@/features/accounting/types';
import { PeriodSelector } from '@/features/dashboard/components/period-selector';
import type { DashboardPeriod } from '@/features/dashboard/types';
import { formatInventoryQuantity } from '@/features/inventory/presentation';
import { formatMoney } from '@/lib/format';

export default function Accounting({ report }: AccountingPageProps) {
    const selectPeriod = (period: DashboardPeriod) =>
        router.get(
            '/admin/accounting',
            { period },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['report'],
            },
        );

    const { totals } = report;

    return (
        <>
            <Head title="Contabilidad" />
            <section className="grid gap-5 font-orders sm:gap-6">
                <header className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <p className="text-xs font-semibold tracking-[0.16em] text-admin-accent-text uppercase">
                            Números del negocio
                        </p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight text-admin-text-primary">
                            Contabilidad
                        </h1>
                        <p className="mt-1 text-sm text-admin-text-secondary">
                            Ventas, compras, costos y ganancias en un solo
                            lugar. Período {report.range.start_date} a{' '}
                            {report.range.end_date}.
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
                        ariaLabel="Período de la contabilidad"
                    />
                </header>

                <SeparationOfTruth
                    sales={totals.product_sales_total}
                    income={totals.ledger_income_total}
                />

                <div className="grid gap-5 lg:grid-cols-2">
                    <Panel title="Ventas por producto">
                        <p className="mb-3 text-xs text-admin-text-secondary">
                            Fuente: snapshots de pedidos. Qué se vende más y qué
                            menos.
                        </p>
                        <SalesTable rows={report.sales} />
                    </Panel>

                    <Panel title="Compras por producto">
                        <p className="mb-3 text-xs text-admin-text-secondary">
                            Fuente: líneas de compra de Gestión. En qué
                            gastamos.
                        </p>
                        <PurchasesTable rows={report.purchases} />
                    </Panel>
                </div>

                <Panel title="Costos y ganancias por producto">
                    <p className="mb-3 text-xs text-admin-text-secondary">
                        Reporte analítico derivado: ganancia = ventas
                        (snapshots) − COGS histórico. No es contabilidad formal;
                        el COGS es una estimación, no un hecho financiero.
                        {report.cost_incomplete
                            ? ' Algunos productos tienen costo incompleto (marcados).'
                            : ''}
                    </p>
                    <ProfitTable rows={report.profit} />
                    <dl className="mt-4 grid gap-3 sm:grid-cols-3">
                        <Stat
                            label="Ventas (snapshots)"
                            value={formatMoney(totals.product_sales_total)}
                        />
                        <Stat
                            label="COGS histórico"
                            value={formatMoney(totals.cogs_total)}
                        />
                        <Stat
                            label="Ganancia bruta (derivada)"
                            value={formatMoney(totals.gross_profit_total)}
                        />
                    </dl>
                </Panel>

                <Panel title="Días fuertes y débiles">
                    <p className="mb-3 text-xs text-admin-text-secondary">
                        Ventas por período (snapshots de pedidos).
                    </p>
                    <EvolutionBars rows={report.evolution} />
                </Panel>
            </section>
        </>
    );
}

function SeparationOfTruth({
    sales,
    income,
}: {
    sales: number;
    income: number;
}) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div className="rounded-2xl border border-admin-border bg-admin-surface p-5">
                <p className="text-xs font-semibold tracking-[0.12em] text-admin-accent-text uppercase">
                    Ventas · snapshots de pedidos
                </p>
                <p className="mt-2 text-2xl font-semibold text-admin-text-primary">
                    {formatMoney(sales)}
                </p>
                <p className="mt-1 text-xs text-admin-text-secondary">
                    Lo vendido según los pedidos confirmados.
                </p>
            </div>
            <div className="rounded-2xl border border-admin-border bg-admin-surface p-5">
                <p className="text-xs font-semibold tracking-[0.12em] text-admin-accent-text uppercase">
                    Ingresos en caja · libro de Gestión
                </p>
                <p className="mt-2 text-2xl font-semibold text-admin-text-primary">
                    {formatMoney(income)}
                </p>
                <p className="mt-1 text-xs text-admin-text-secondary">
                    Lo efectivamente cobrado en el libro inmutable. Puede
                    diferir de las ventas.
                </p>
            </div>
        </div>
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

function SalesTable({
    rows,
}: {
    rows: AccountingPageProps['report']['sales'];
}) {
    if (rows.length === 0) {
        return <EmptyRow>No hubo ventas en este período.</EmptyRow>;
    }

    return (
        <table className="w-full text-sm">
            <thead>
                <tr className="text-left text-xs text-admin-text-secondary uppercase">
                    <th className="pb-2">Producto</th>
                    <th className="pb-2 text-right">Unidades</th>
                    <th className="pb-2 text-right">Ventas</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr
                        key={row.product_id}
                        className="border-t border-admin-border/60"
                    >
                        <td className="py-2 text-admin-text-primary">
                            <Link
                                href={`/admin/accounting/products/${row.product_id}`}
                                className="text-admin-accent-text underline underline-offset-2"
                            >
                                {row.name}
                            </Link>
                        </td>
                        <td className="py-2 text-right text-admin-text-secondary tabular-nums">
                            {row.units_count}
                        </td>
                        <td className="py-2 text-right text-admin-text-primary tabular-nums">
                            {formatMoney(row.revenue_total)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function PurchasesTable({
    rows,
}: {
    rows: AccountingPageProps['report']['purchases'];
}) {
    if (rows.length === 0) {
        return <EmptyRow>No hubo compras en este período.</EmptyRow>;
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

function ProfitTable({
    rows,
}: {
    rows: AccountingPageProps['report']['profit'];
}) {
    if (rows.length === 0) {
        return <EmptyRow>Sin datos de costos y ganancias.</EmptyRow>;
    }

    return (
        <table className="w-full text-sm">
            <thead>
                <tr className="text-left text-xs text-admin-text-secondary uppercase">
                    <th className="pb-2">Producto</th>
                    <th className="pb-2 text-right">Ventas</th>
                    <th className="pb-2 text-right">COGS</th>
                    <th className="pb-2 text-right">Ganancia</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr
                        key={row.product_id}
                        className="border-t border-admin-border/60"
                    >
                        <td className="py-2 text-admin-text-primary">
                            <Link
                                href={`/admin/accounting/products/${row.product_id}`}
                                className="text-admin-accent-text underline underline-offset-2"
                            >
                                {row.name}
                            </Link>
                            {row.cost_incomplete ? (
                                <span className="ml-2 text-xs text-admin-text-secondary">
                                    (costo incompleto)
                                </span>
                            ) : null}
                        </td>
                        <td className="py-2 text-right text-admin-text-secondary tabular-nums">
                            {formatMoney(row.revenue_total)}
                        </td>
                        <td className="py-2 text-right text-admin-text-secondary tabular-nums">
                            {formatMoney(row.cogs_total)}
                        </td>
                        <td className="py-2 text-right text-admin-text-primary tabular-nums">
                            {formatMoney(row.profit_total)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function EvolutionBars({
    rows,
}: {
    rows: AccountingPageProps['report']['evolution'];
}) {
    if (rows.length === 0) {
        return <EmptyRow>Sin actividad en este período.</EmptyRow>;
    }

    const max = Math.max(...rows.map((row) => row.total), 1);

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
                                width: `${Math.round((row.total / max) * 100)}%`,
                            }}
                        />
                    </span>
                    <span className="w-28 shrink-0 text-right text-xs text-admin-text-primary tabular-nums">
                        {formatMoney(row.total)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
