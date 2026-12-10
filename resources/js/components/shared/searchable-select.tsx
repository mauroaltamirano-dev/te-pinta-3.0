import { Check, ChevronsUpDown } from 'lucide-react';
import { useId, useMemo, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

export type SearchableSelectOption = {
    /** Stable value submitted by the form (usually a stringified id). */
    value: string;
    /** Primary visible label. */
    label: string;
    /** Secondary line, e.g. "Categoría · Clasificación". */
    description?: string;
    /** Group heading (inventory category) for the grouped variant. */
    group?: string;
    /** Right-aligned text already formatted by the caller, e.g. current stock. */
    meta?: string;
    /** Extra text folded into the search, never shown. */
    keywords?: string;
    disabled?: boolean;
};

type SearchableSelectProps = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    options: SearchableSelectOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    /** Render category headings; options keep their incoming order within a group. */
    grouped?: boolean;
    disabled?: boolean;
    required?: boolean;
    className?: string;
    'aria-label'?: string;
    'aria-labelledby'?: string;
};

/** Accent- and case-insensitive folding, consistent with the server item search. */
function fold(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase();
}

export function SearchableSelect({
    id,
    value,
    onChange,
    options,
    placeholder = 'Seleccionar',
    searchPlaceholder = 'Buscar…',
    emptyText = 'Sin resultados',
    grouped = false,
    disabled = false,
    required = false,
    className,
    'aria-label': ariaLabel,
    'aria-labelledby': ariaLabelledBy,
}: SearchableSelectProps) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [active, setActive] = useState(0);
    const listId = useId();
    const inputRef = useRef<HTMLInputElement>(null);

    const selected = options.find((option) => option.value === value) ?? null;

    const filtered = useMemo(() => {
        const needle = fold(search.trim());

        if (!needle) {
            return options;
        }

        return options.filter((option) =>
            fold(
                `${option.label} ${option.description ?? ''} ${option.group ?? ''} ${option.keywords ?? ''}`,
            ).includes(needle),
        );
    }, [options, search]);

    const groups = useMemo(() => {
        if (!grouped) {
            return [{ heading: null as string | null, options: filtered }];
        }

        const byHeading = new Map<string, SearchableSelectOption[]>();

        for (const option of filtered) {
            const heading = option.group ?? '';
            const bucket = byHeading.get(heading);

            if (bucket) {
                bucket.push(option);
            } else {
                byHeading.set(heading, [option]);
            }
        }

        return [...byHeading.entries()].map(([heading, groupOptions]) => ({
            heading,
            options: groupOptions,
        }));
    }, [filtered, grouped]);

    // Flat order drives keyboard navigation and matches the rendered order.
    const flat = useMemo(
        () => groups.flatMap((group) => group.options),
        [groups],
    );

    function commit(option: SearchableSelectOption | undefined) {
        if (!option || option.disabled) {
            return;
        }

        onChange(option.value);
        setOpen(false);
        setSearch('');
    }

    function moveActive(delta: number) {
        if (flat.length === 0) {
            return;
        }

        setActive((current) => {
            const next = (current + delta + flat.length) % flat.length;

            return next;
        });
    }

    function onInputKeyDown(event: React.KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            moveActive(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            moveActive(-1);
        } else if (event.key === 'Home') {
            event.preventDefault();
            setActive(0);
        } else if (event.key === 'End') {
            event.preventDefault();
            setActive(flat.length - 1);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            commit(flat[active]);
        }
    }

    const activeValue = flat[active]?.value;

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    setSearch('');
                    const current = options.findIndex(
                        (option) => option.value === value,
                    );
                    setActive(current >= 0 ? current : 0);
                }
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button"
                    variant="outline"
                    role="combobox"
                    aria-expanded={open}
                    aria-haspopup="listbox"
                    aria-label={ariaLabel}
                    aria-labelledby={ariaLabelledBy}
                    disabled={disabled}
                    data-required={required || undefined}
                    className={cn(
                        'h-auto min-h-11 w-full justify-between gap-2 border-admin-border !bg-admin-canvas px-3 py-2 text-left font-normal text-admin-text-primary hover:!bg-admin-selection hover:text-admin-text-primary focus-visible:border-admin-accent focus-visible:ring-admin-accent/30',
                        !selected && 'text-admin-text-tertiary',
                        className,
                    )}
                >
                    <span className="flex min-w-0 flex-1 items-baseline gap-2">
                        <span className="truncate">
                            {selected ? selected.label : placeholder}
                        </span>
                        {selected?.meta && (
                            <span className="ml-auto shrink-0 text-xs text-admin-text-secondary">
                                {selected.meta}
                            </span>
                        )}
                    </span>
                    <ChevronsUpDown className="size-4 shrink-0 opacity-60" />
                </Button>
            </PopoverTrigger>
            <PopoverContent
                className="admin-ui admin-shell w-(--radix-popover-trigger-width) min-w-60 border-admin-border !bg-admin-surface p-0 !text-admin-text-primary shadow-xl"
                align="start"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    inputRef.current?.focus();
                }}
            >
                <div className="border-b border-admin-border p-2">
                    <Input
                        ref={inputRef}
                        type="search"
                        role="combobox"
                        aria-expanded
                        aria-controls={listId}
                        aria-activedescendant={
                            activeValue
                                ? `${listId}-${activeValue}`
                                : undefined
                        }
                        value={search}
                        placeholder={searchPlaceholder}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setActive(0);
                        }}
                        onKeyDown={onInputKeyDown}
                    />
                </div>
                <ul
                    id={listId}
                    role="listbox"
                    className="max-h-64 overflow-auto p-1"
                >
                    {flat.length === 0 && (
                        <li className="px-2 py-3 text-center text-sm text-admin-text-tertiary">
                            {emptyText}
                        </li>
                    )}
                    {groups.map((group) => (
                        <li key={group.heading ?? '__all__'}>
                            {grouped && group.heading && (
                                <div className="px-2 pt-2 pb-1 text-xs font-semibold tracking-wide text-admin-text-tertiary uppercase">
                                    {group.heading}
                                </div>
                            )}
                            <ul role="group">
                                {group.options.map((option) => {
                                    const isActive =
                                        option.value === activeValue;
                                    const isSelected = option.value === value;

                                    return (
                                        <li
                                            key={option.value}
                                            id={`${listId}-${option.value}`}
                                            role="option"
                                            aria-selected={isSelected}
                                            aria-disabled={option.disabled}
                                            onMouseEnter={() =>
                                                setActive(
                                                    flat.findIndex(
                                                        (candidate) =>
                                                            candidate.value ===
                                                            option.value,
                                                    ),
                                                )
                                            }
                                            onClick={() => commit(option)}
                                            className={cn(
                                                'flex min-h-11 cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm',
                                                isActive &&
                                                    'bg-admin-selection text-admin-accent-text',
                                                option.disabled &&
                                                    'pointer-events-none opacity-50',
                                            )}
                                        >
                                            <Check
                                                className={cn(
                                                    'size-4 shrink-0',
                                                    isSelected
                                                        ? 'opacity-100'
                                                        : 'opacity-0',
                                                )}
                                            />
                                            <span className="flex min-w-0 flex-1 flex-col">
                                                <span className="truncate">
                                                    {option.label}
                                                </span>
                                                {option.description && (
                                                    <span className="truncate text-xs text-admin-text-tertiary">
                                                        {option.description}
                                                    </span>
                                                )}
                                            </span>
                                            {option.meta && (
                                                <span className="shrink-0 text-xs text-admin-text-secondary tabular-nums">
                                                    {option.meta}
                                                </span>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </li>
                    ))}
                </ul>
            </PopoverContent>
        </Popover>
    );
}
