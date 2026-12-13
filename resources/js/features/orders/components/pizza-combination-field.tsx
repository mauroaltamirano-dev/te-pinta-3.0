import { Pizza, Plus, Trash2 } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { SearchableSelect } from '@/components/shared/searchable-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { AdminOrderDraft } from '../hooks/use-admin-order-draft';

export function PizzaCombinationField({
    options,
    pairs,
    labelFor,
    add,
    remove,
}: AdminOrderDraft['pizzaCombinations']) {
    const id = useId();
    const [first, setFirst] = useState('');
    const [second, setSecond] = useState('');

    const selectOptions = useMemo(
        () =>
            options.map((product) => ({
                value: String(product.id),
                label: product.name,
                description: product.category.name,
            })),
        [options],
    );

    const firstOptions = useMemo(
        () =>
            selectOptions.map((option) => ({
                ...option,
                disabled: option.value === second,
            })),
        [selectOptions, second],
    );

    const secondOptions = useMemo(
        () =>
            selectOptions.map((option) => ({
                ...option,
                disabled: option.value === first,
            })),
        [selectOptions, first],
    );

    if (options.length < 2 && pairs.length === 0) {
        return null;
    }

    const canAdd = Boolean(first) && Boolean(second) && first !== second;

    return (
        <section className="my-3 grid gap-3 rounded-xl border border-admin-border bg-admin-surface p-4">
            <header className="flex items-center gap-2">
                <span className="grid size-8 shrink-0 place-items-center rounded-full bg-admin-selection text-admin-accent-text">
                    <Pizza className="size-4" />
                </span>
                <div>
                    <h3 className="text-sm font-semibold text-admin-text-primary">
                        Pizza combinada
                    </h3>
                    <p className="text-xs text-admin-text-secondary">
                        Elegí dos mitades. Se cobra el 50% del precio entero de
                        cada sabor.
                    </p>
                </div>
            </header>

            {options.length >= 2 && (
                <>
                    <div className="grid items-end gap-3 sm:grid-cols-[1fr_auto_1fr]">
                        <div className="grid gap-1.5">
                            <Label htmlFor={`${id}-first`}>Primera media</Label>
                            <SearchableSelect
                                id={`${id}-first`}
                                aria-label="Primera media"
                                value={first}
                                onChange={setFirst}
                                options={firstOptions}
                                placeholder="Elegir un sabor"
                                searchPlaceholder="Buscar sabor…"
                                emptyText="Sin sabores"
                            />
                        </div>
                        <span
                            aria-hidden="true"
                            className="hidden pb-2.5 text-admin-text-tertiary sm:block"
                        >
                            <Plus className="size-4" />
                        </span>
                        <div className="grid gap-1.5">
                            <Label htmlFor={`${id}-second`}>
                                Segunda media
                            </Label>
                            <SearchableSelect
                                id={`${id}-second`}
                                aria-label="Segunda media"
                                value={second}
                                onChange={setSecond}
                                options={secondOptions}
                                placeholder="Elegir un sabor"
                                searchPlaceholder="Buscar sabor…"
                                emptyText="Sin sabores"
                            />
                        </div>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!canAdd}
                        onClick={() => {
                            if (add(Number(first), Number(second))) {
                                setFirst('');
                                setSecond('');
                            }
                        }}
                    >
                        <Plus className="size-4" />
                        Agregar pizza combinada
                    </Button>
                </>
            )}

            {pairs.length > 0 && (
                <ul className="grid gap-2">
                    {pairs.map((pair, index) => (
                        <li
                            key={`${pair.first_product_id}-${pair.second_product_id}`}
                            className="flex items-center justify-between gap-3 rounded-lg bg-admin-surface-raised p-3 text-sm"
                        >
                            <span className="min-w-0">
                                <span className="font-medium tabular-nums">
                                    {pair.quantity} ×
                                </span>{' '}
                                {labelFor(pair.first_product_id)}
                                <span className="text-admin-text-tertiary">
                                    {' + '}
                                </span>
                                {labelFor(pair.second_product_id)}
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Quitar pizza combinada"
                                onClick={() => remove(index)}
                                className="size-8 shrink-0 text-admin-accent-text"
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
