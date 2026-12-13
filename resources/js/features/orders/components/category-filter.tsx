import type { SubcategoryOption } from '@/features/products/subcategory-filter';

/** A product category rendered as a tab, ordered by its manual sort_order. */
interface CategoryTab {
    id: number;
    name: string;
}

/**
 * Category tab bar ("Todas" + one tab per category) shared by the Vender grid and the order
 * full-form grid, so the two grids stay in sync. Visual chrome matches the Vender treatment.
 */
export function CategoryFilterTabs({
    categories,
    activeCategory,
    onSelect,
}: {
    categories: CategoryTab[];
    activeCategory: number | 'all';
    onSelect: (category: number | 'all') => void;
}) {
    return (
        <nav
            aria-label="Categorías de productos"
            className="mb-5 flex gap-5 overflow-x-auto border-b border-admin-border sm:mb-6 sm:gap-6"
        >
            <CategoryTabButton
                label="Todas"
                active={activeCategory === 'all'}
                onClick={() => onSelect('all')}
            />
            {categories.map((category) => (
                <CategoryTabButton
                    key={category.id}
                    label={category.name}
                    active={activeCategory === category.id}
                    onClick={() => onSelect(category.id)}
                />
            ))}
        </nav>
    );
}

function CategoryTabButton({
    label,
    active,
    onClick,
}: {
    label: string;
    active: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={`shrink-0 border-b-2 px-0.5 pb-3 text-sm font-medium ${
                active
                    ? 'border-admin-accent text-admin-accent-text'
                    : 'border-transparent text-admin-text-secondary'
            }`}
        >
            {label}
        </button>
    );
}

/**
 * Subcategory pill filter shown when the active category has subcategories. A leading "Todas"
 * pill clears the filter. Shared by both grids so the filter behaves identically.
 */
export function SubcategoryFilterPills({
    subcategories,
    activeSubcategory,
    onSelect,
}: {
    subcategories: SubcategoryOption<number>[];
    activeSubcategory: number | 'all';
    onSelect: (subcategory: number | 'all') => void;
}) {
    if (subcategories.length === 0) {
        return null;
    }

    return (
        <div
            role="group"
            aria-label="Subcategorías"
            className="-mt-2 mb-5 flex gap-2 overflow-x-auto pb-1 sm:-mt-3 sm:mb-6"
        >
            {[{ key: 'all' as const, name: 'Todas' }, ...subcategories].map(
                (subcategory) => (
                    <button
                        key={subcategory.key}
                        type="button"
                        aria-pressed={activeSubcategory === subcategory.key}
                        onClick={() => onSelect(subcategory.key)}
                        className="h-9 shrink-0 rounded-full border border-admin-border px-3.5 text-sm font-medium text-admin-text-secondary transition-colors aria-[pressed=true]:border-admin-accent aria-[pressed=true]:bg-admin-accent aria-[pressed=true]:text-admin-on-accent"
                    >
                        {subcategory.name}
                    </button>
                ),
            )}
        </div>
    );
}

/**
 * Category group heading with a product count, used above each grouped grid in "Todas".
 * Shared so the Vender and order full-form grids present groups identically.
 */
export function CategoryGroupHeading({
    name,
    count,
}: {
    name: string;
    count: number;
}) {
    return (
        <h3 className="mb-3 border-b border-admin-border pb-2 text-sm font-semibold text-admin-text-secondary">
            {name}
            <span className="ml-2 font-normal text-admin-text-tertiary tabular-nums">
                {count}
            </span>
        </h3>
    );
}
