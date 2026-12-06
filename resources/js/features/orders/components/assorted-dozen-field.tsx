import { useId } from 'react';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format';

export function AssortedDozenField({
    count,
    max,
    price,
    onChange,
}: {
    count: number;
    max: number;
    price: number;
    onChange: (count: number) => void;
}) {
    const id = useId();

    if (count === 0 && (price <= 0 || max === 0)) {
        return null;
    }

    const limit = price > 0 ? max : 0;

    return (
        <div className="my-3 grid gap-2 rounded-lg border border-border p-3">
            <Label htmlFor={id}>Docenas surtidas</Label>
            <select
                id={id}
                value={count}
                onChange={(event) => onChange(Number(event.target.value))}
                aria-describedby={`${id}-help`}
                className="h-9 rounded-md border border-input bg-background px-2 text-sm"
            >
                <option value={0}>Sin surtida</option>
                {Array.from({ length: limit }, (_, index) => (
                    <option key={index + 1} value={index + 1}>
                        {index + 1}
                    </option>
                ))}
                {count > limit && (
                    <option value={count} disabled>
                        {count} (no disponible)
                    </option>
                )}
            </select>
            <p id={`${id}-help`} className="text-xs text-muted-foreground">
                {price > 0
                    ? `${formatMoney(price)} cada una. Se usan las primeras 12 empanadas seleccionadas por docena.`
                    : 'No hay un precio activo para nuevas surtidas.'}
            </p>
        </div>
    );
}
