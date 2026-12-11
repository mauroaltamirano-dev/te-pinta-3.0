import { router, useForm } from '@inertiajs/react';
import {
    ChevronRight,
    LoaderCircle,
    Plus,
    RotateCcw,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useId, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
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
import { cn } from '@/lib/utils';
import type {
    CategoryPriceType,
    ProductCategory,
    ProductSubcategory,
    ProductTag,
} from '../types';
import { filterByActive, HideInactiveToggle } from './hide-inactive-toggle';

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
    const [showInactive, setShowInactive] = useState(false);
    const [addingCategory, setAddingCategory] = useState(false);
    const toggleId = useId();

    const visibleCategories = filterByActive(categories, showInactive);
    const hiddenCount = categories.length - visibleCategories.length;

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
                        menú público. Usá “Quitar” para ocultar una categoría o
                        subcategoría sin borrarla; reaparece con “Ver
                        inactivos”. Usá “Eliminar” para borrarla junto con sus
                        subcategorías: solo se puede si la categoría no tiene
                        productos. Las subcategorías solo sirven para filtrar:
                        no cambian precios ni disponibilidad.
                    </DialogDescription>
                </DialogHeader>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <HideInactiveToggle
                        id={toggleId}
                        checked={showInactive}
                        onCheckedChange={setShowInactive}
                    />
                    <Button
                        type="button"
                        size="sm"
                        aria-expanded={addingCategory}
                        onClick={() => setAddingCategory((value) => !value)}
                    >
                        <Plus data-icon="inline-start" />
                        Agregar categoría
                    </Button>
                </div>

                {addingCategory && <CreateCategoryForm tags={tags} />}

                <div className="flex flex-col gap-2">
                    {visibleCategories.map((category) => (
                        <CategoryAccordion
                            key={category.id}
                            category={category}
                            tags={tags}
                            showInactive={showInactive}
                        />
                    ))}
                    {visibleCategories.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            No hay categorías para mostrar.
                            {hiddenCount > 0 &&
                                ' Activá “Ver inactivos” para ver las ocultas.'}
                        </p>
                    )}
                    {visibleCategories.length > 0 &&
                        !showInactive &&
                        hiddenCount > 0 && (
                            <p className="text-xs text-muted-foreground">
                                {hiddenCount}{' '}
                                {hiddenCount === 1 ? 'oculta' : 'ocultas'}.
                                Activá “Ver inactivos” para verlas.
                            </p>
                        )}
                </div>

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

function CategoryAccordion({
    category,
    tags,
    showInactive,
}: {
    category: ProductCategory;
    tags: ProductTag[];
    showInactive: boolean;
}) {
    const [open, setOpen] = useState(false);
    const nameId = `category-name-${category.id}`;
    const orderId = `category-order-${category.id}`;
    const form = useForm<CategoryFormData>({
        name: category.name,
        sort_order: category.sort_order.toString(),
        is_active: category.is_active,
        price_type: category.price_type,
        ingredients_enabled: category.ingredients_enabled,
        description_enabled: category.description_enabled,
        enabled_tags: category.enabled_tag_ids,
    });

    const [deleting, setDeleting] = useState(false);

    const putWith = (isActive: boolean) => {
        form.transform((data) => ({ ...data, is_active: isActive }));
        form.put(`/admin/settings/categories/${category.id}`, {
            preserveScroll: true,
            onFinish: () => form.transform((data) => data),
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        putWith(category.is_active);
    };

    const deleteCategory = () => {
        if (
            !window.confirm(
                `¿Eliminar la categoría ${category.name}? Se eliminará junto con sus subcategorías. Solo se puede eliminar si no tiene productos.`,
            )
        ) {
            return;
        }

        setDeleting(true);
        router.delete(`/admin/settings/categories/${category.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Categoría eliminada.'),
            onError: (errors) =>
                toast.error(
                    Object.values(errors).find(
                        (value): value is string => typeof value === 'string',
                    ) ?? 'No se pudo eliminar la categoría.',
                ),
            onFinish: () => setDeleting(false),
        });
    };

    const subcategoryCount = category.subcategories.filter(
        (subcategory) => subcategory.is_active,
    ).length;

    return (
        <section
            aria-label={`Categoría ${category.name}`}
            className="rounded-lg border border-border/80 bg-card/45"
        >
            <Collapsible open={open} onOpenChange={setOpen}>
                <div className="flex items-center gap-2 p-3">
                    <CollapsibleTrigger className="flex flex-1 items-center gap-2 rounded-md text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        <ChevronRight
                            className={cn(
                                'size-4 shrink-0 text-muted-foreground transition-transform',
                                open && 'rotate-90',
                            )}
                        />
                        <span className="font-medium">{category.name}</span>
                        {!category.is_active && (
                            <Badge variant="secondary">Inactiva</Badge>
                        )}
                        {subcategoryCount > 0 && (
                            <span
                                aria-hidden="true"
                                className="text-xs text-muted-foreground"
                            >
                                {subcategoryCount}{' '}
                                {subcategoryCount === 1
                                    ? 'subcategoría'
                                    : 'subcategorías'}
                            </span>
                        )}
                    </CollapsibleTrigger>
                    {category.is_active ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => putWith(false)}
                            disabled={form.processing || deleting}
                        >
                            Quitar
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => putWith(true)}
                            disabled={form.processing || deleting}
                        >
                            <RotateCcw data-icon="inline-start" />
                            Restaurar
                        </Button>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="destructive"
                        aria-label={`Eliminar categoría ${category.name}`}
                        onClick={deleteCategory}
                        disabled={form.processing || deleting}
                    >
                        <Trash2 data-icon="inline-start" />
                        Eliminar
                    </Button>
                </div>
                <CollapsibleContent className="flex flex-col gap-3 px-3 pb-3">
                    <form
                        onSubmit={submit}
                        className="grid gap-3 sm:grid-cols-[1fr_7rem_auto] sm:items-end"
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
                                    form.errors.name
                                        ? `${nameId}-error`
                                        : undefined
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
                                    form.setData(
                                        'sort_order',
                                        event.target.value,
                                    )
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
                    <SubcategoryList
                        category={category}
                        showInactive={showInactive}
                    />
                </CollapsibleContent>
            </Collapsible>
        </section>
    );
}

function SubcategoryList({
    category,
    showInactive,
}: {
    category: ProductCategory;
    showInactive: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const visible = filterByActive(category.subcategories, showInactive);
    const hiddenCount = category.subcategories.length - visible.length;

    return (
        <div className="flex flex-col gap-2 border-l-2 border-admin-border pl-3 sm:ml-1">
            <div className="flex items-center justify-between gap-2">
                <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    Subcategorías de {category.name}
                </h3>
                <Button
                    type="button"
                    size="sm"
                    aria-label={`Agregar subcategoría a ${category.name}`}
                    aria-expanded={adding}
                    onClick={() => setAdding((value) => !value)}
                >
                    <Plus />
                </Button>
            </div>
            {adding && <CreateSubcategoryForm category={category} />}
            {visible.length === 0 && !adding && (
                <p className="text-xs text-muted-foreground">
                    {category.subcategories.length === 0
                        ? 'Sin subcategorías: los productos se filtran solo por categoría.'
                        : 'Todas las subcategorías están ocultas.'}
                </p>
            )}
            {visible.map((subcategory) => (
                <SubcategoryRow
                    key={subcategory.id}
                    subcategory={subcategory}
                />
            ))}
            {!showInactive && hiddenCount > 0 && (
                <p className="text-xs text-muted-foreground">
                    {hiddenCount} {hiddenCount === 1 ? 'oculta' : 'ocultas'}.
                </p>
            )}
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
        </>
    );
}

function SubcategoryRow({ subcategory }: { subcategory: ProductSubcategory }) {
    const form = useForm({
        name: subcategory.name,
        sort_order: subcategory.sort_order.toString(),
        is_active: subcategory.is_active,
    });

    const putWith = (isActive: boolean) => {
        form.transform((data) => ({ ...data, is_active: isActive }));
        form.put(`/admin/settings/subcategories/${subcategory.id}`, {
            preserveScroll: true,
            onFinish: () => form.transform((data) => data),
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        putWith(subcategory.is_active);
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
            {subcategory.is_active ? (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => putWith(false)}
                    disabled={form.processing}
                >
                    Quitar
                </Button>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => putWith(true)}
                    disabled={form.processing}
                >
                    <RotateCcw data-icon="inline-start" />
                    Restaurar
                </Button>
            )}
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
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={submit}
            aria-label={`Agregar subcategoría a ${category.name}`}
            className="grid gap-2 rounded-md bg-admin-surface-raised/60 p-2 sm:grid-cols-[1fr_5rem_auto] sm:items-start"
        >
            <SubcategoryFields
                idPrefix={`new-subcategory-${category.id}`}
                form={form}
            />
            <Button
                type="submit"
                size="sm"
                variant="secondary"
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
        <form
            onSubmit={submit}
            aria-label="Agregar categoría"
            className="flex flex-col gap-4 rounded-lg border border-border/80 bg-admin-surface-raised/60 p-4"
        >
            <p className="text-xs text-muted-foreground">
                El servidor genera los slugs de forma segura.
            </p>
            <div className="grid gap-3 sm:grid-cols-[1fr_7rem_auto] sm:items-end">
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
        form.post('/admin/settings/tags', {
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
