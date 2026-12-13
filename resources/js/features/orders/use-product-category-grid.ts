import { useState } from 'react';
import {
    filterBySubcategory,
    subcategoriesOf,
} from '@/features/products/subcategory-filter';
import type { SubcategoryOption } from '@/features/products/subcategory-filter';
import type { AdminProductOption } from './admin-order-types';

/** A product category used as a grid grouping/tab, ordered by its manual sort_order. */
type ProductCategory = AdminProductOption['category'];

/** One category group: the category and its products in their incoming (product) order. */
export interface ProductCategoryGroup {
    category: ProductCategory;
    products: AdminProductOption[];
}

function subcategoryOption(
    product: AdminProductOption,
): SubcategoryOption<number> | null {
    return (
        product.subcategory && {
            ...product.subcategory,
            key: product.subcategory.id,
        }
    );
}

// Group by category and order the groups by category sort_order; products keep
// their incoming order (product sort_order) within each group.
function groupByCategory(
    products: AdminProductOption[],
): ProductCategoryGroup[] {
    return Array.from(
        products
            .reduce((groups, product) => {
                const existing = groups.get(product.category.id);

                if (existing) {
                    existing.push(product);
                } else {
                    groups.set(product.category.id, [product]);
                }

                return groups;
            }, new Map<number, AdminProductOption[]>())
            .values(),
    )
        .map((list) => ({ category: list[0].category, products: list }))
        .sort(
            (a, b) =>
                a.category.sort_order - b.category.sort_order ||
                a.category.id - b.category.id,
        );
}

/**
 * Category tab + subcategory filter state and the derived product views shared by the
 * Vender grid (`quick-order-catalog`) and the order full-form grid (`admin-product-selector`).
 *
 * In "Todas" (`activeCategory === 'all'`) `groupedProducts` holds every category group in
 * sort_order; otherwise `visibleProducts` holds the active category narrowed by the
 * subcategory filter. Subcategories only narrow one category; "Todas" offers none.
 */
export function useProductCategoryGrid(products: AdminProductOption[]) {
    // The React Compiler memoizes these derivations automatically.
    const categories = Array.from(
        new Map(
            products.map((product) => [product.category.id, product.category]),
        ).values(),
    ).sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);

    const [activeCategory, setActiveCategory] = useState<number | 'all'>('all');
    const [activeSubcategory, setActiveSubcategory] = useState<number | 'all'>(
        'all',
    );

    const categoryProducts =
        activeCategory === 'all'
            ? products
            : products.filter(
                  (product) => product.category.id === activeCategory,
              );
    const subcategories =
        activeCategory === 'all'
            ? []
            : subcategoriesOf(categoryProducts, subcategoryOption);
    const visibleProducts = filterBySubcategory(
        categoryProducts,
        subcategoryOption,
        activeSubcategory,
    );
    const groupedProducts =
        activeCategory === 'all' ? groupByCategory(products) : [];

    const selectCategory = (category: number | 'all') => {
        setActiveCategory(category);
        setActiveSubcategory('all');
    };

    return {
        categories,
        activeCategory,
        activeSubcategory,
        setActiveSubcategory,
        selectCategory,
        subcategories,
        visibleProducts,
        groupedProducts,
        isGrouped: activeCategory === 'all',
    };
}
