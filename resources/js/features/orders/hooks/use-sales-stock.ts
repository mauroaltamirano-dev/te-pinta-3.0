import { useEffect, useState } from 'react';

export type SalesStock = {
    product_id: number;
    kind: 'counted' | 'capacity' | 'unknown' | 'untracked';
    units: string | null;
};

const refreshMs = 5_000;

export function useSalesStock() {
    const [stockByProduct, setStockByProduct] = useState<
        Record<number, SalesStock>
    >({});
    const [stale, setStale] = useState(false);

    useEffect(() => {
        let active = true;
        let pending: AbortController | undefined;

        const refresh = async () => {
            if (document.hidden || pending) {
                return;
            }

            const request = new AbortController();
            pending = request;
            const timeout = window.setTimeout(() => request.abort(), refreshMs);

            try {
                const response = await fetch('/admin/inventory/sales-stock', {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });

                if (!response.ok) {
                    throw new Error('Sales stock request failed.');
                }

                const { data } = (await response.json()) as {
                    data: SalesStock[];
                };

                if (active) {
                    setStockByProduct(
                        Object.fromEntries(
                            data.map((entry) => [entry.product_id, entry]),
                        ),
                    );
                    setStale(false);
                }
            } catch {
                if (active) {
                    setStale(true);
                }
            } finally {
                window.clearTimeout(timeout);
                pending = undefined;
            }
        };

        void refresh();
        const timer = window.setInterval(() => void refresh(), refreshMs);
        const onVisibility = () => void refresh();
        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            active = false;
            pending?.abort();
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, []);

    return { stockByProduct, stale };
}
