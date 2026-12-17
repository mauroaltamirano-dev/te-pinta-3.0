import type { DashboardPeriod } from '@/features/dashboard/types';

export interface AccountingProductSales {
    product_id: number;
    name: string;
    units_count: number;
    revenue_total: number;
}

export interface AccountingItemPurchases {
    inventory_item_id: number;
    item_name: string;
    purchase_count: number;
    base_quantity: string;
    base_unit_code: string;
    total_spend: number;
}

export interface AccountingProductProfit {
    product_id: number;
    name: string;
    revenue_total: number;
    cogs_total: number;
    profit_total: number;
    cost_incomplete: boolean;
}

export interface AccountingReport {
    period: DashboardPeriod;
    range: {
        start_date: string;
        end_date: string;
    };
    sales: AccountingProductSales[];
    purchases: AccountingItemPurchases[];
    profit: AccountingProductProfit[];
    evolution: Array<{
        bucket: string;
        total: number;
    }>;
    totals: {
        product_sales_total: number;
        ledger_income_total: number;
        cogs_total: number;
        gross_profit_total: number;
        purchases_total: number;
        ledger_purchases_total: number;
    };
    cost_incomplete: boolean;
}

export interface AccountingPageProps {
    report: AccountingReport;
}

export interface ProductSalesBucket {
    bucket: string;
    units_count: number;
    revenue_total: number;
}

export interface ProductAccountingReport {
    product: {
        id: number;
        name: string;
    };
    period: DashboardPeriod;
    range: {
        start_date: string;
        end_date: string;
    };
    sales: {
        units_count: number;
        revenue_total: number;
        evolution: ProductSalesBucket[];
    };
    purchases: {
        mapping: Array<{ item_id: number; item_name: string }>;
        items: AccountingItemPurchases[];
        total_spend: number;
    };
    cost: {
        cogs_total: number;
        cost_incomplete: boolean;
        profit_total: number;
    };
}

export interface ProductAccountingPageProps {
    report: ProductAccountingReport;
}
