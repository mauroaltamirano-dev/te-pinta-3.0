import { SearchableSelect } from '@/components/shared/searchable-select';
import type { SearchableSelectOption } from '@/components/shared/searchable-select';
import {
    formatInventoryQuantity,
    inventoryItemKindLabel,
} from '@/features/inventory/presentation';
import type { InventoryUnit } from '@/features/inventory/types';

/** Minimal shape every insumo picker shares; current stock is in the base unit. */
export type InsumoSelectItem = {
    id: number;
    name: string;
    kind?: string | null;
    category: { name: string };
    base_unit: Pick<InventoryUnit, 'code' | 'symbol'>;
    stock_quantity: string;
};

type InsumoSelectProps = {
    id?: string;
    items: InsumoSelectItem[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    required?: boolean;
    'aria-label'?: string;
};

/** Maps an inventory item to a grouped option; stock is formatted, never computed. */
export function insumoOption(item: InsumoSelectItem): SearchableSelectOption {
    return {
        value: String(item.id),
        label: item.name,
        group: item.category.name,
        meta: formatInventoryQuantity(item.stock_quantity, item.base_unit),
        keywords: `${item.category.name} ${item.kind ? inventoryItemKindLabel(item.kind) : ''}`,
    };
}

/** Searchable select grouped by inventory category, each option showing current stock. */
export function InsumoSelect({
    id,
    items,
    value,
    onChange,
    placeholder = 'Seleccionar insumo',
    required,
    'aria-label': ariaLabel,
}: InsumoSelectProps) {
    return (
        <SearchableSelect
            id={id}
            grouped
            value={value}
            onChange={onChange}
            options={items.map(insumoOption)}
            placeholder={placeholder}
            searchPlaceholder="Buscar por nombre, categoría o clasificación"
            emptyText="No hay insumos que coincidan"
            required={required}
            aria-label={ariaLabel}
        />
    );
}
