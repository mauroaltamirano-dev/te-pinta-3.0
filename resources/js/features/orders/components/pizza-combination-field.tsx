import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { AdminOrderDraft } from '../hooks/use-admin-order-draft';

const selectClass =
    'h-9 rounded-md border border-input bg-background px-2 text-sm';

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

    if (options.length < 2 && pairs.length === 0) {
        return null;
    }

    return (
        <fieldset className="my-3 grid gap-2 rounded-lg border border-border p-3">
            <legend className="px-1 text-sm font-medium">
                Pizza combinada
            </legend>
            {options.length >= 2 && (
                <>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor={`${id}-first`}>Primera media</Label>
                            <select
                                id={`${id}-first`}
                                className={selectClass}
                                value={first}
                                onChange={(event) =>
                                    setFirst(event.target.value)
                                }
                            >
                                <option value="">Elegir un sabor</option>
                                {options.map((product) => (
                                    <option
                                        key={product.id}
                                        value={product.id}
                                        disabled={String(product.id) === second}
                                    >
                                        {product.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`${id}-second`}>
                                Segunda media
                            </Label>
                            <select
                                id={`${id}-second`}
                                className={selectClass}
                                value={second}
                                onChange={(event) =>
                                    setSecond(event.target.value)
                                }
                            >
                                <option value="">Elegir un sabor</option>
                                {options.map((product) => (
                                    <option
                                        key={product.id}
                                        value={product.id}
                                        disabled={String(product.id) === first}
                                    >
                                        {product.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={!first || !second || first === second}
                        onClick={() => {
                            if (add(Number(first), Number(second))) {
                                setFirst('');
                                setSecond('');
                            }
                        }}
                    >
                        Agregar pizza combinada
                    </Button>
                    <p className="text-xs text-muted-foreground">
                        Se cobra el 50% del precio entero de cada sabor.
                    </p>
                </>
            )}
            {pairs.length > 0 && (
                <ul className="grid gap-1 text-sm">
                    {pairs.map((pair, index) => (
                        <li
                            key={`${pair.first_product_id}-${pair.second_product_id}`}
                            className="flex items-center justify-between gap-2"
                        >
                            <span>
                                {pair.quantity} ×{' '}
                                {labelFor(pair.first_product_id)} +{' '}
                                {labelFor(pair.second_product_id)}
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => remove(index)}
                            >
                                Quitar pizza combinada
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </fieldset>
    );
}
