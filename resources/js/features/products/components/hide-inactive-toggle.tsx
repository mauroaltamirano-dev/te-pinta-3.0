import { Checkbox } from '@/components/ui/checkbox';

/** Anything with the shared `is_active` flag (categories, subcategories, ...). */
export interface Activatable {
    is_active: boolean;
}

/**
 * Hide-inactive filter: by default inactive items are dropped from the view;
 * when `showInactive` is true every item is kept. Reused for categories and
 * subcategories so the "Quitar" (hide) action behaves the same at every level.
 */
export function filterByActive<T extends Activatable>(
    items: T[],
    showInactive: boolean,
): T[] {
    return showInactive ? items : items.filter((item) => item.is_active);
}

interface HideInactiveToggleProps {
    id: string;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    label?: string;
}

/** Checkbox that reveals hidden (inactive) items. Default label "Ver inactivos". */
export function HideInactiveToggle({
    id,
    checked,
    onCheckedChange,
    label = 'Ver inactivos',
}: HideInactiveToggleProps) {
    return (
        <label
            htmlFor={id}
            className="flex min-h-11 cursor-pointer items-center gap-2 text-sm text-muted-foreground sm:min-h-9"
        >
            <Checkbox
                id={id}
                checked={checked}
                onCheckedChange={(value) => onCheckedChange(value === true)}
            />
            {label}
        </label>
    );
}
