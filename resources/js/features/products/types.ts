export interface ProductSubcategory {
    id: number;
    name: string;
    slug: string;
    sort_order: number;
    is_active: boolean;
}

export type CategoryPriceType = 'simple' | 'empanada' | 'pizza';

export interface ProductCategory {
    id: number;
    name: string;
    slug: string;
    sort_order: number;
    is_active: boolean;
    price_type: CategoryPriceType;
    ingredients_enabled: boolean;
    description_enabled: boolean;
    enabled_tag_ids: number[];
    subcategories: ProductSubcategory[];
}

export interface ProductTag {
    id: number;
    name: string;
    slug: string;
}

export interface Product {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    long_description: string | null;
    public_ingredients: string | null;
    image_url: string | null;
    category_id: number;
    subcategory_id: number | null;
    pizza_whole_product_id: number | null;
    pricing_family: 'empanada' | 'unit' | 'pizza';
    tags: ProductTag[];
    unit_price: number;
    half_dozen_price: number;
    dozen_price: number;
    is_available: boolean;
    sort_order: number;
}

export interface ProductsPageProps {
    categories: ProductCategory[];
    products: Product[];
    tags: ProductTag[];
    empanadaUnitSurchargePercent: number;
}
