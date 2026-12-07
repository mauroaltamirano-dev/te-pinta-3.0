import { router } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { changeAssortedSelection } from '@/features/orders/assorted-selection';
import type { ProductSelection } from '@/features/orders/assorted-selection';
import { AssortedDozenField } from '@/features/orders/components/assorted-dozen-field';
import { PizzaCombinationField } from '@/features/orders/components/pizza-combination-field';
import { pairedPizzaHalves } from '@/features/orders/pizza-combinations';
import type { PizzaCombination } from '@/features/orders/pizza-combinations';
import {
    filterBySubcategory,
    subcategoriesOf,
} from '@/features/products/subcategory-filter';
import type { SubcategoryOption } from '@/features/products/subcategory-filter';
import { newRoundKey } from '@/features/tables/round-key';
import type { TableDetail, TableRoundKind } from '@/features/tables/types';
import { cn } from '@/lib/utils';

interface Option {
    /** Void options get their own keys, so a draft never carries over between modes. */
    key: string;
    id: number;
    addon: boolean;
    name: string;
    group: string;
    /** A filter inside the group (category); never sent with the round. */
    subcategory: SubcategoryOption<number> | null;
    /** Void mode: what the table has of it. */
    max: number;
    empanada: boolean;
}

const EXTRAS = 'Extras';

function options(detail: TableDetail, kind: TableRoundKind): Option[] {
    if (kind === 'void') {
        // The server sends exactly one of product_id or addon_id per line.
        return (detail.session?.lines ?? []).flatMap((line): Option[] => {
            const addon = line.product_id === null;
            const id = line.product_id ?? line.addon_id;

            return id === null
                ? []
                : [
                      {
                          key: `${addon ? 'va' : 'vp'}${id}`,
                          id,
                          addon,
                          name: line.name,
                          group: 'En la mesa',
                          subcategory: null,
                          max: line.quantity,
                          empanada: false,
                      },
                  ];
        });
    }

    return [
        ...detail.products
            .filter((product) => product.is_sellable !== false)
            .map((product) => ({
                key: `p${product.id}`,
                id: product.id,
                addon: false,
                name: product.name,
                group: product.category.name,
                subcategory: product.subcategory && {
                    ...product.subcategory,
                    key: product.subcategory.id,
                },
                max: 120,
                empanada: product.pricing_family === 'empanada',
            })),
        ...detail.addons
            .filter((addon) => addon.is_sellable !== false)
            .map((addon) => ({
                key: `a${addon.id}`,
                id: addon.id,
                addon: true,
                name: addon.name,
                group: EXTRAS,
                subcategory: null,
                max: 120,
                empanada: false,
            })),
    ];
}

function subcategoryOf(option: Option) {
    return option.subcategory;
}

/** Draft of one round (or void) for a table; confirming sends only these lines to the kitchen. */
export function RoundComposer({ detail }: { detail: TableDetail }) {
    const session = detail.session;
    const [requestedKind, setKind] = useState<TableRoundKind>('order');
    // A table charged, cancelled or emptied elsewhere (polling) has nothing to void: back to ordering,
    // and it stays there when the table fills again.
    const kind: TableRoundKind =
        session && session.lines.length > 0 ? requestedKind : 'order';

    if (kind !== requestedKind) {
        setKind(kind);
    }

    const [quantities, setQuantities] = useState<Record<string, number>>({});
    const [selection, setSelection] = useState<ProductSelection[]>([]);
    const [assortedCount, setAssortedCount] = useState(0);
    const [pizzaPairs, setPizzaPairs] = useState<PizzaCombination[]>([]);
    const assortment =
        !session && kind === 'order' && assortedCount > 0
            ? { count: assortedCount, selection }
            : null;
    const assortedMax = Math.floor(
        selection.reduce((sum, line) => sum + line.quantity, 0) / 12,
    );
    const [note, setNote] = useState('');
    const [group, setGroup] = useState<string | null>(null);
    const [subcategory, setSubcategory] = useState<number | 'all'>('all');
    const [search, setSearch] = useState('');
    const [reviewing, setReviewing] = useState(false);
    const [processing, setProcessing] = useState(false);
    // One key per draft: retrying the same lines replays the round instead of printing it twice.
    const roundKey = useRef<{ key: string; draft: string } | null>(null);

    const available = useMemo(() => options(detail, kind), [detail, kind]);
    const groups = [...new Set(available.map((option) => option.group))];
    const term = search.trim().toLocaleLowerCase('es-AR');
    const inGroup = available.filter(
        (option) => group === null || option.group === group,
    );
    // Subcategories narrow one category; "Todo" offers none.
    const subcategories =
        group === null ? [] : subcategoriesOf(inGroup, subcategoryOf);
    const visible = filterBySubcategory(
        inGroup,
        subcategoryOf,
        subcategory,
    ).filter(
        (option) =>
            term === '' ||
            option.name.toLocaleLowerCase('es-AR').includes(term),
    );
    const chosen = available.filter((option) => quantities[option.key] > 0);
    const units = chosen.reduce(
        (sum, option) => sum + quantities[option.key],
        0,
    );
    const nextRound = (session?.rounds.length ?? 0) + 1;

    const activePizzaPairs = session?.pizza_combinations ?? [];
    const pizzaLabel = (id: number) =>
        session?.lines.find((line) => line.product_id === id)?.name ??
        detail.products.find((product) => product.id === id)?.name ??
        'Media pizza';
    const combinationChoices = detail.products.filter(
        (product) =>
            product.is_sellable !== false &&
            product.pizza_whole_product_id != null &&
            detail.products.some(
                (candidate) =>
                    candidate.id === product.pizza_whole_product_id &&
                    candidate.is_sellable !== false,
            ),
    );

    function changePizzaPair(left: number, right: number, delta: 1 | -1) {
        const [first, second] = left < right ? [left, right] : [right, left];
        const samePair = (pair: PizzaCombination) =>
            (pair.first_product_id === first &&
                pair.second_product_id === second) ||
            (pair.first_product_id === second &&
                pair.second_product_id === first);
        const current = pizzaPairs.find(samePair);
        const next = (current?.quantity ?? 0) + delta;

        if (
            first === second ||
            next < 0 ||
            (!current && pizzaPairs.length >= 50)
        ) {
            return false;
        }

        if (
            kind === 'void' &&
            next > (activePizzaPairs.find(samePair)?.quantity ?? 0)
        ) {
            return false;
        }

        if (
            kind === 'order' &&
            delta > 0 &&
            ![first, second].every((id) =>
                combinationChoices.some((choice) => choice.id === id),
            )
        ) {
            return false;
        }

        const nextQuantities = { ...quantities };

        for (const id of [first, second]) {
            const option = available.find(
                (value) => !value.addon && value.id === id,
            );

            if (!option) {
                return false;
            }

            const quantity = (nextQuantities[option.key] ?? 0) + delta;

            if (quantity > option.max || quantity < 0) {
                return false;
            }

            if (quantity === 0) {
                delete nextQuantities[option.key];
            } else {
                nextQuantities[option.key] = quantity;
            }
        }

        setQuantities(nextQuantities);
        setPizzaPairs(
            current
                ? pizzaPairs.flatMap((pair) =>
                      pair !== current
                          ? [pair]
                          : next > 0
                            ? [{ ...pair, quantity: next }]
                            : [],
                  )
                : [
                      ...pizzaPairs,
                      {
                          first_product_id: first,
                          second_product_id: second,
                          quantity: next,
                      },
                  ],
        );

        return true;
    }

    function change(option: Option, delta: number) {
        const paired = option.addon
            ? 0
            : pairedPizzaHalves(pizzaPairs, option.id);
        const reserved =
            option.addon || kind !== 'void'
                ? 0
                : pairedPizzaHalves(activePizzaPairs, option.id) - paired;
        const max = option.max - reserved;

        if (!session && option.empanada) {
            const previous = quantities[option.key] ?? 0;
            const next = Math.min(max, Math.max(paired, previous + delta));
            setSelection((current) =>
                changeAssortedSelection(current, option.id, next - previous),
            );
        }

        setQuantities((current) => {
            const quantity = Math.min(
                max,
                Math.max(paired, (current[option.key] ?? 0) + delta),
            );
            const next = { ...current };

            if (quantity === 0) {
                delete next[option.key];
            } else {
                next[option.key] = quantity;
            }

            return next;
        });
    }

    function switchKind(next: TableRoundKind) {
        setKind(next);
        setSelection([]);
        setAssortedCount(0);
        setPizzaPairs([]);
        setQuantities({});
        setGroup(null);
        setSubcategory('all');
        setSearch('');
    }

    function confirm() {
        const lines = chosen.map((option) => ({
            id: option.id,
            quantity: quantities[option.key],
            addon: option.addon,
        }));
        // The same draft for the same next round is a retry; once that round exists, it is a new round.
        const draft = JSON.stringify([
            session?.id ?? null,
            nextRound,
            kind,
            lines,
            note.trim(),
            assortment,
            pizzaPairs,
        ]);

        if (roundKey.current?.draft !== draft) {
            roundKey.current = { key: newRoundKey(), draft };
        }

        setProcessing(true);
        router.post(
            `/admin/tables/${detail.table.id}/rounds`,
            {
                expected_session_id: session?.id ?? null,
                kind,
                items: lines
                    .filter((line) => !line.addon)
                    .map((line) => ({
                        product_id: line.id,
                        quantity: line.quantity,
                    })),
                addons: lines
                    .filter((line) => line.addon)
                    .map((line) => ({
                        addon_id: line.id,
                        quantity: line.quantity,
                    })),
                note: note.trim() === '' ? null : note.trim(),
                round_key: roundKey.current.key,
                assorted_dozens: assortment,
                pizza_combinations: pizzaPairs,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    roundKey.current = null;
                    setSelection([]);
                    setAssortedCount(0);
                    setPizzaPairs([]);
                    setQuantities({});
                    setNote('');
                    setKind('order');
                },
                onFinish: () => {
                    setProcessing(false);
                    setReviewing(false);
                },
            },
        );
    }

    return (
        <section
            aria-label="Nueva ronda"
            className="rounded-xl border border-admin-border bg-admin-surface p-4"
        >
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">
                    {kind === 'void' ? 'Anular productos' : 'Nueva ronda'}
                </h2>
                {session && session.lines.length > 0 && (
                    <div
                        role="group"
                        aria-label="Tipo de ronda"
                        className="flex rounded-lg border border-admin-border p-0.5 text-sm"
                    >
                        {(['order', 'void'] as const).map((value) => (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={kind === value}
                                onClick={() => switchKind(value)}
                                className={cn(
                                    'rounded-md px-3 py-1.5',
                                    kind === value &&
                                        'bg-admin-accent text-admin-on-accent',
                                )}
                            >
                                {value === 'order' ? 'Pedir' : 'Anular'}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {kind === 'order' && (
                <>
                    <Input
                        type="search"
                        aria-label="Buscar producto"
                        placeholder="Buscar producto"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        className="mt-3 h-11"
                    />
                    <nav
                        aria-label="Categorías"
                        className="-mx-1 mt-3 flex gap-2 overflow-x-auto px-1 pb-1"
                    >
                        {[null, ...groups].map((value) => (
                            <button
                                key={value ?? 'all'}
                                type="button"
                                aria-pressed={group === value}
                                onClick={() => {
                                    setGroup(value);
                                    setSubcategory('all');
                                }}
                                className={cn(
                                    'h-9 shrink-0 rounded-full border border-admin-border px-3 text-sm',
                                    group === value &&
                                        'border-admin-accent bg-admin-accent text-admin-on-accent',
                                )}
                            >
                                {value ?? 'Todo'}
                            </button>
                        ))}
                    </nav>
                    {subcategories.length > 0 && (
                        <div
                            role="group"
                            aria-label="Subcategorías"
                            className="-mx-1 mt-2 flex gap-2 overflow-x-auto px-1 pb-1"
                        >
                            {[
                                { key: 'all' as const, name: 'Todas' },
                                ...subcategories,
                            ].map((value) => (
                                <button
                                    key={value.key}
                                    type="button"
                                    aria-pressed={subcategory === value.key}
                                    onClick={() => setSubcategory(value.key)}
                                    className={cn(
                                        'h-9 shrink-0 rounded-full border border-dashed border-admin-border px-3 text-sm',
                                        subcategory === value.key &&
                                            'border-solid border-admin-accent text-admin-accent-text',
                                    )}
                                >
                                    {value.name}
                                </button>
                            ))}
                        </div>
                    )}
                </>
            )}

            <ul className="mt-3 divide-y divide-admin-border">
                {visible.map((option) => {
                    const quantity = quantities[option.key] ?? 0;

                    return (
                        <li
                            key={option.key}
                            className="flex items-center gap-2 py-2"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-medium">
                                    {option.name}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {kind === 'void'
                                        ? `En la mesa: ${option.max}`
                                        : option.subcategory
                                          ? `${option.group} · ${option.subcategory.name}`
                                          : option.group}
                                </span>
                            </span>
                            {option.empanada && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-11 px-3"
                                    aria-label={`Agregar 6 ${option.name}`}
                                    onClick={() => change(option, 6)}
                                >
                                    +6
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                className="size-11"
                                aria-label={`Quitar 1 ${option.name}`}
                                disabled={quantity === 0}
                                onClick={() => change(option, -1)}
                            >
                                <Minus />
                            </Button>
                            <span
                                className="w-8 text-center text-lg font-semibold tabular-nums"
                                aria-label={`Cantidad de ${option.name}`}
                            >
                                {quantity}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                className="size-11"
                                aria-label={`Agregar 1 ${option.name}`}
                                disabled={quantity >= option.max}
                                onClick={() => change(option, 1)}
                            >
                                <Plus />
                            </Button>
                        </li>
                    );
                })}
                {visible.length === 0 && (
                    <li className="py-6 text-center text-sm text-muted-foreground">
                        No hay productos para mostrar.
                    </li>
                )}
            </ul>

            {!session && (
                <AssortedDozenField
                    count={assortedCount}
                    max={assortedMax}
                    price={detail.assorted_dozen_price}
                    onChange={setAssortedCount}
                />
            )}
            <PizzaCombinationField
                options={kind === 'order' ? combinationChoices : []}
                pairs={pizzaPairs}
                labelFor={pizzaLabel}
                add={(left, right) => changePizzaPair(left, right, 1)}
                remove={(index) => {
                    const pair = pizzaPairs[index];

                    if (pair) {
                        changePizzaPair(
                            pair.first_product_id,
                            pair.second_product_id,
                            -1,
                        );
                    }
                }}
            />
            {kind === 'void' && activePizzaPairs.length > 0 && (
                <fieldset className="my-3 grid gap-2 rounded-lg border border-border p-3">
                    <legend className="px-1 text-sm font-medium">
                        Anular pizzas combinadas
                    </legend>
                    {activePizzaPairs.map((pair) => (
                        <Button
                            key={`${pair.first_product_id}-${pair.second_product_id}`}
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                changePizzaPair(
                                    pair.first_product_id,
                                    pair.second_product_id,
                                    1,
                                )
                            }
                        >
                            Anular: {pizzaLabel(pair.first_product_id)} +{' '}
                            {pizzaLabel(pair.second_product_id)}
                        </Button>
                    ))}
                </fieldset>
            )}
            <Textarea
                aria-label="Nota para cocina"
                placeholder="Nota para cocina (opcional)"
                maxLength={300}
                value={note}
                onChange={(event) => setNote(event.target.value)}
                className="mt-3"
            />

            <div className="sticky bottom-24 mt-3 md:bottom-4">
                {assortment && assortedCount > assortedMax && (
                    <p
                        id="table-assorted-limit"
                        className="text-sm text-destructive"
                    >
                        Seleccioná 12 empanadas por cada docena surtida.
                    </p>
                )}
                <Button
                    type="button"
                    className="h-12 w-full text-base shadow-admin-nav-active"
                    variant={kind === 'void' ? 'destructive' : 'default'}
                    disabled={
                        units === 0 ||
                        processing ||
                        (assortment !== null && assortedCount > assortedMax)
                    }
                    onClick={() => setReviewing(true)}
                    aria-describedby={
                        assortment && assortedCount > assortedMax
                            ? 'table-assorted-limit'
                            : undefined
                    }
                >
                    {units === 0
                        ? 'Elegí productos'
                        : kind === 'void'
                          ? `Revisar anulación (${units})`
                          : `Revisar ronda ${nextRound} (${units})`}
                </Button>
            </div>

            <Dialog
                open={reviewing}
                onOpenChange={(open) => !processing && setReviewing(open)}
            >
                <DialogContent className="admin-shell">
                    <DialogHeader>
                        <DialogTitle>
                            {kind === 'void'
                                ? `Anular en mesa ${detail.table.code}`
                                : `Ronda ${nextRound} · mesa ${detail.table.code}`}
                        </DialogTitle>
                        <DialogDescription>
                            {kind === 'void'
                                ? 'Se resta de la cuenta y cocina recibe la anulación.'
                                : 'Al confirmar se imprime la comanda solo con estos productos.'}
                        </DialogDescription>
                    </DialogHeader>
                    {assortment && (
                        <p className="text-sm">
                            Docenas surtidas: {assortment.count}
                        </p>
                    )}
                    {pizzaPairs.length > 0 && (
                        <p className="text-sm">
                            Pizzas combinadas:{' '}
                            {pizzaPairs.reduce(
                                (sum, pair) => sum + pair.quantity,
                                0,
                            )}
                        </p>
                    )}
                    {kind === 'void' && session?.has_assorted_dozens && (
                        <p className="text-sm">
                            Si la anulación deja incompleta una surtida, las
                            empanadas restantes se cobran al precio normal.
                        </p>
                    )}
                    <ul className="space-y-1 text-lg">
                        {chosen.map((option) => (
                            <li key={option.key}>
                                <span className="font-semibold tabular-nums">
                                    {quantities[option.key]} ×
                                </span>{' '}
                                {option.name}
                            </li>
                        ))}
                    </ul>
                    {note.trim() !== '' && (
                        <p className="text-sm">Nota: {note.trim()}</p>
                    )}
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11"
                            disabled={processing}
                            onClick={() => setReviewing(false)}
                        >
                            Volver
                        </Button>
                        <Button
                            type="button"
                            className="h-11"
                            variant={
                                kind === 'void' ? 'destructive' : 'default'
                            }
                            disabled={processing}
                            onClick={confirm}
                        >
                            {kind === 'void'
                                ? 'Confirmar anulación'
                                : 'Confirmar y enviar a cocina'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
