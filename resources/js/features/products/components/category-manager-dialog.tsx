import { useForm } from '@inertiajs/react';
import { LoaderCircle, SlidersHorizontal } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import type {
    CategoryPriceType,
    ProductCategory,
    ProductSubcategory,
    ProductTag,
} from '../types';

const PRICE_TYPE_LABELS: Record<CategoryPriceType, string> = {
    simple: 'Simple (precio por unidad)',
    empanada: 'Empanada (unidad / media docena / docena)',
    pizza: 'Pizza (entera y media)',
};

interface CategoryFormData {
    name: string;
    sort_order: string;
    is_active: boolean;
    price_type: CategoryPriceType;
    ingredients_enabled: boolean;
    description_enabled: boolean;
    enabled_tags: number[];
}

type CategoryForm = ReturnType<typeof useForm<CategoryFormData>>;

interface CategoryManagerDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    categories: ProductCategory[];
    tags: ProductTag[];
}

export function CategoryManagerDialog({
    open,
    onOpenChange,
    categories,
    tags,
}: CategoryManagerDialogProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="admin-shell products-workspace max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <SlidersHorizontal />
                        Gestionar categorías
                    </DialogTitle>
                    <DialogDescription>
                        Las categorías inactivas no se venden ni aparecen en el
                        menú público. Si no tienen productos, tampoco aparecen
                        en las pestañas del catálogo; podés reactivarlas acá.
                        Las subcategorías solo sirven para filtrar: no cambian
                        precios ni disponibilidad.
                    </DialogDescription>
                </DialogHeader>

                <div className="flex flex-col gap-3">
                    {categories.map((category) => (
                        <CategoryRow
                            key={category.id}
                            category={category}
                            tags={tags}
                        />
                    ))}
                </div>

                <Separator />
                <CreateCategoryForm tags={tags} />

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cerrar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function CategoryRow({
    category,
    tags,
}: {
    category: ProductCategory;
    tags: ProductTag[];
}) {
    const nameId = `category-name-${category.id}`;
    const orderId = `category-order-${category.id}`;
    const activeId = `category-active-${category.id}`;
    const form = useForm<CategoryFormData>({
        name: category.name,
        sort_order: category.sort_order.toString(),
        is_active: category.is_active,
        price_type: category.price_type,
        ingredients_enabled: category.ingredients_enabled,
        description_enabled: category.description_enabled,
        enabled_tags: category.enabled_tag_ids,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put(`/admin/settings/categories/${category.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <section
            aria-label={`Categoría ${category.name}`}
            className="flex flex-col gap-3 rounded-lg border border-border/80 bg-card/45 p-4"
        >
            <form
                onSubmit={submit}
                className="grid gap-3 sm:grid-cols-[1fr_7rem_auto_auto] sm:items-end"
            >
                <div className="flex flex-col gap-2">
                    <Label htmlFor={nameId}>Nombre</Label>
                    <Input
                        id={nameId}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        aria-invalid={Boolean(form.errors.name)}
                        aria-describedby={
                            form.errors.name ? `${nameId}-error` : undefined
                        }
                        required
                    />
                    <FieldError
                        id={`${nameId}-error`}
                        message={form.errors.name}
                    />
                </div>
                <div className="flex flex-col gap-2">
                    <Label htmlFor={orderId}>Orden</Label>
                    <Input
                        id={orderId}
                        type="number"
                        min="0"
                        step="1"
                        value={form.data.sort_order}
                        onChange={(event) =>
                            form.setData('sort_order', event.target.value)
                        }
                        aria-invalid={Boolean(form.errors.sort_order)}
                        aria-describedby={
                            form.errors.sort_order
                                ? `${orderId}-error`
                                : undefined
                        }
                        required
                    />
                    <FieldError
                        id={`${orderId}-error`}
                        message={form.errors.sort_order}
                    />
                </div>
                <div className="flex flex-col gap-1">
                    <label className="flex h-9 items-center gap-2 text-sm">
                        <Checkbox
                            id={activeId}
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                            aria-invalid={Boolean(form.errors.is_active)}
                            aria-describedby={
                                form.errors.is_active
                                    ? `${activeId}-error`
                                    : undefined
                            }
                            aria-required="true"
                        />
                        Activa
                    </label>
                    <FieldError
                        id={`${activeId}-error`}
                        message={form.errors.is_active}
                    />
                </div>
                <Button
                    type="submit"
                    variant="secondary"
                    disabled={form.processing}
                >
                    {form.processing && (
                        <LoaderCircle
                            data-icon="inline-start"
                            className="animate-spin"
                        />
                    )}
                    Actualizar
                </Button>
            </form>
            <CapabilityFields
                idPrefix={`category-${category.id}`}
                form={form}
                tags={tags}
            />
            <SubcategoryList category={category} />
        </section>
    );
}

function SubcategoryList({ category }: { category: ProductCategory }) {
    return (
        <div className="flex flex-col gap-2 border-l-2 border-admin-border pl-3 sm:ml-1">
            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                Subcategorías de {category.name}
            </h3>
            {category.subcategories.length === 0 && (
                <p className="text-xs text-muted-foreground">
                    Sin subcategorías: los productos se filtran solo por
                    categoría.
                </p>
            )}
            {category.subcategories.map((subcategory) => (
                <SubcategoryRow
                    key={subcategory.id}
                    subcategory={subcategory}
                />
            ))}
            <CreateSubcategoryForm category={category} />
        </div>
    );
}

function SubcategoryFields({
    idPrefix,
    form,
}: {
    idPrefix: string;
    form: ReturnType<
        typeof useForm<{ name: string; sort_order: string; is_active: boolean }>
    >;
}) {
    return (
        <>
            <div className="flex flex-col gap-1">
                <Input
                    id={`${idPrefix}-name`}
                    aria-label="Nombre de la subcategoría"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={Boolean(form.errors.name)}
                    aria-describedby={
                        form.errors.name ? `${idPrefix}-name-error` : undefined
                    }
                    placeholder="Nombre de la subcategoría"
                    required
                    className="h-8"
                />
                <FieldError
                    id={`${idPrefix}-name-error`}
                    message={form.errors.name}
                />
            </div>
            <div className="flex flex-col gap-1">
                <Input
                    id={`${idPrefix}-order`}
                    aria-label="Orden de la subcategoría"
                    type="number"
                    min="0"
                    step="1"
                    value={form.data.sort_order}
                    onChange={(event) =>
                        form.setData('sort_order', event.target.value)
                    }
                    aria-invalid={Boolean(form.errors.sort_order)}
                    aria-describedby={
                        form.errors.sort_order
                            ? `${idPrefix}-order-error`
                            : undefined
                    }
                    required
                    className="h-8"
                />
                <FieldError
                    id={`${idPrefix}-order-error`}
                    message={form.errors.sort_order}
                />
            </div>
            <label className="flex h-8 items-center gap-2 text-xs">
                <Checkbox
                    checked={form.data.is_active}
                    onCheckedChange={(checked) =>
                        form.setData('is_active', checked === true)
                    }
                    aria-label="Subcategoría activa"
                />
                Activa
            </label>
        </>
    );
}

function SubcategoryRow({ subcategory }: { subcategory: ProductSubcategory }) {
    const form = useForm({
        name: subcategory.name,
        sort_order: subcategory.sort_order.toString(),
        is_active: subcategory.is_active,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put(`/admin/settings/subcategories/${subcategory.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <form
            onSubmit={submit}
            aria-label={`Subcategoría ${subcategory.name}`}
            className="grid gap-2 sm:grid-cols-[1fr_5rem_auto_auto] sm:items-start"
        >
            <SubcategoryFields
                idPrefix={`subcategory-${subcategory.id}`}
                form={form}
            />
            <Button
                type="submit"
                size="sm"
                variant="secondary"
                disabled={form.processing}
            >
                Guardar
            </Button>
        </form>
    );
}

function CreateSubcategoryForm({ category }: { category: ProductCategory }) {
    const form = useForm({
        name: '',
        sort_order: (category.subcategories.length + 1).toString(),
        is_active: true,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(`/admin/settings/categories/${category.id}/subcategories`, {
            preserveScroll: true,
            onSuccess: () =>
                form.setData({
                    name: '',
                    sort_order: (category.subcategories.length + 2).toString(),
                    is_active: true,
                }),
        });
    };

    return (
        <form
            onSubmit={submit}
            aria-label={`Agregar subcategoría a ${category.name}`}
            className="grid gap-2 sm:grid-cols-[1fr_5rem_auto_auto] sm:items-start"
        >
            <SubcategoryFields
                idPrefix={`new-subcategory-${category.id}`}
                form={form}
            />
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={form.processing}
            >
                Agregar subcategoría
            </Button>
        </form>
    );
}

function CreateCategoryForm({ tags }: { tags: ProductTag[] }) {
    const form = useForm<CategoryFormData>({
        name: '',
        sort_order: '0',
        is_active: true,
        price_type: 'simple',
        ingredients_enabled: false,
        description_enabled: true,
        enabled_tags: [],
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/admin/settings/categories', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <div>
                <h3 className="text-sm font-semibold">Agregar categoría</h3>
                <p className="mt-1 text-xs text-muted-foreground">
                    El servidor genera los slugs de forma segura.
                </p>
            </div>
            <div className="grid gap-3 sm:grid-cols-[1fr_7rem_auto_auto] sm:items-end">
                <div className="flex flex-col gap-2">
                    <Label htmlFor="new-category-name">Nombre</Label>
                    <Input
                        id="new-category-name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        aria-invalid={Boolean(form.errors.name)}
                        aria-describedby={
                            form.errors.name
                                ? 'new-category-name-error'
                                : undefined
                        }
                        required
                        placeholder="Nombre de la categoría"
                    />
                    <FieldError
                        id="new-category-name-error"
                        message={form.errors.name}
                    />
                </div>
                <div className="flex flex-col gap-2">
                    <Label htmlFor="new-category-order">Orden</Label>
                    <Input
                        id="new-category-order"
                        type="number"
                        min="0"
                        step="1"
                        value={form.data.sort_order}
                        onChange={(event) =>
                            form.setData('sort_order', event.target.value)
                        }
                        aria-invalid={Boolean(form.errors.sort_order)}
                        aria-describedby={
                            form.errors.sort_order
                                ? 'new-category-order-error'
                                : undefined
                        }
                        required
                    />
                    <FieldError
                        id="new-category-order-error"
                        message={form.errors.sort_order}
                    />
                </div>
                <div className="flex flex-col gap-1">
                    <label className="flex h-9 items-center gap-2 text-sm">
                        <Checkbox
                            id="new-category-active"
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                            aria-invalid={Boolean(form.errors.is_active)}
                            aria-describedby={
                                form.errors.is_active
                                    ? 'new-category-active-error'
                                    : undefined
                            }
                            aria-required="true"
                        />
                        Activa
                    </label>
                    <FieldError
                        id="new-category-active-error"
                        message={form.errors.is_active}
                    />
                </div>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && (
                        <LoaderCircle
                            data-icon="inline-start"
                            className="animate-spin"
                        />
                    )}
                    Agregar
                </Button>
            </div>
            <CapabilityFields idPrefix="new-category" form={form} tags={tags} />
        </form>
    );
}

function CapabilityFields({
    idPrefix,
    form,
    tags,
}: {
    idPrefix: string;
    form: CategoryForm;
    tags: ProductTag[];
}) {
    const priceTypeId = `${idPrefix}-price-type`;
    const toggleTag = (tagId: number, checked: boolean) => {
        form.setData(
            'enabled_tags',
            checked
                ? [...form.data.enabled_tags, tagId]
                : form.data.enabled_tags.filter((id) => id !== tagId),
        );
    };
    const tagError = Object.entries(form.errors).find(([key]) =>
        key.startsWith('enabled_tags'),
    )?.[1];

    return (
        <div className="flex flex-col gap-3 border-l-2 border-admin-border pl-3 sm:ml-1">
            <div className="grid gap-3 sm:grid-cols-[minmax(0,18rem)_auto_auto] sm:items-end">
                <div className="flex flex-col gap-2">
                    <Label htmlFor={priceTypeId}>Tipo de precio</Label>
                    <Select
                        value={form.data.price_type}
                        onValueChange={(value) =>
                            form.setData(
                                'price_type',
                                value as CategoryPriceType,
                            )
                        }
                    >
                        <SelectTrigger id={priceTypeId}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {(
                                Object.keys(
                                    PRICE_TYPE_LABELS,
                                ) as CategoryPriceType[]
                            ).map((value) => (
                                <SelectItem key={value} value={value}>
                                    {PRICE_TYPE_LABELS[value]}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <FieldError
                        id={`${priceTypeId}-error`}
                        message={form.errors.price_type}
                    />
                </div>
                <label className="flex h-9 items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.description_enabled}
                        onCheckedChange={(checked) =>
                            form.setData(
                                'description_enabled',
                                checked === true,
                            )
                        }
                    />
                    Descripción
                </label>
                <label className="flex h-9 items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.ingredients_enabled}
                        onCheckedChange={(checked) =>
                            form.setData(
                                'ingredients_enabled',
                                checked === true,
                            )
                        }
                    />
                    Ingredientes
                </label>
            </div>
            <fieldset className="flex flex-col gap-2">
                <legend className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    Etiquetas habilitadas
                </legend>
                {tags.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        Todavía no hay etiquetas. Creá una con “Gestionar
                        etiquetas”.
                    </p>
                ) : (
                    <div className="flex flex-wrap gap-x-4 gap-y-2">
                        {tags.map((tag) => (
                            <label
                                key={tag.id}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={form.data.enabled_tags.includes(
                                        tag.id,
                                    )}
                                    onCheckedChange={(checked) =>
                                        toggleTag(tag.id, checked === true)
                                    }
                                />
                                {tag.name}
                            </label>
                        ))}
                    </div>
                )}
                <FieldError
                    id={`${idPrefix}-enabled-tags-error`}
                    message={tagError}
                />
                <InlineTagCreator idPrefix={idPrefix} />
            </fieldset>
        </div>
    );
}

function InlineTagCreator({ idPrefix }: { idPrefix: string }) {
    const form = useForm({ name: '', slug: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/admin/product-tags', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={submit}
            aria-label="Crear etiqueta"
            className="flex items-start gap-2"
        >
            <div className="flex flex-1 flex-col gap-1">
                <Input
                    id={`${idPrefix}-new-tag`}
                    aria-label="Nombre de la nueva etiqueta"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    placeholder="Nueva etiqueta"
                    className="h-8"
                />
                <FieldError
                    id={`${idPrefix}-new-tag-error`}
                    message={form.errors.name}
                />
            </div>
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={form.processing || form.data.name.trim() === ''}
            >
                Crear etiqueta
            </Button>
        </form>
    );
}

function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-xs text-destructive">
            {message}
        </p>
    ) : null;
}
