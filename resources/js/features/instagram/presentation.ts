import type { InstagramPublicationStatus } from './types';

export const dayOptions = [
    { value: 1, shortLabel: 'Lun', label: 'Lunes' },
    { value: 2, shortLabel: 'Mar', label: 'Martes' },
    { value: 3, shortLabel: 'Mié', label: 'Miércoles' },
    { value: 4, shortLabel: 'Jue', label: 'Jueves' },
    { value: 5, shortLabel: 'Vie', label: 'Viernes' },
    { value: 6, shortLabel: 'Sáb', label: 'Sábado' },
    { value: 7, shortLabel: 'Dom', label: 'Domingo' },
] as const;

export const assetCategories = [
    { value: 'orders_open', label: 'Pedidos abiertos' },
    { value: 'menu', label: 'Menú' },
    { value: 'new_product', label: 'Nueva variedad' },
    { value: 'product', label: 'Producto' },
    { value: 'promotion', label: 'Promoción' },
    { value: 'other', label: 'Otro' },
] as const;

export const statusPresentation: Record<
    InstagramPublicationStatus,
    { label: string; className: string }
> = {
    pending: {
        label: 'Pendiente',
        className: 'border-warning/40 bg-warning-subtle text-warning',
    },
    processing: {
        label: 'Procesando',
        className: 'border-info/40 bg-info-subtle text-info',
    },
    published: {
        label: 'Publicada',
        className: 'border-success/40 bg-success-subtle text-success',
    },
    failed: {
        label: 'Error',
        className: 'border-danger/40 bg-danger-subtle text-danger',
    },
    cancelled: {
        label: 'Cancelada',
        className:
            'border-admin-border bg-admin-surface-raised text-admin-text-secondary',
    },
};

export function categoryLabel(value: string): string {
    return (
        assetCategories.find((category) => category.value === value)?.label ??
        value
    );
}

export function describeDays(days: number[]): string {
    if (days.length === 7) {
        return 'Todos los días';
    }

    if (days.length === 0) {
        return 'Sin días activos';
    }

    const weekdays = [1, 2, 3, 4, 5];
    const mondayThroughSaturday = [...weekdays, 6];
    const sorted = [...days].sort((a, b) => a - b);

    if (JSON.stringify(sorted) === JSON.stringify(weekdays)) {
        return 'Lun–Vie';
    }

    if (JSON.stringify(sorted) === JSON.stringify(mondayThroughSaturday)) {
        return 'Lun–Sáb';
    }

    return dayOptions
        .filter((day) => days.includes(day.value))
        .map((day) => day.shortLabel)
        .join(', ');
}

export function formatRelativeRun(
    value: string | null | undefined,
    timeZone: string,
): string | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    const calendarFormat = new Intl.DateTimeFormat('es-AR', {
        timeZone,
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
    });
    const calendarDay = (instant: Date) => {
        const parts = Object.fromEntries(
            calendarFormat
                .formatToParts(instant)
                .map(({ type, value }) => [type, Number(value)]),
        );

        return Date.UTC(parts.year, parts.month - 1, parts.day);
    };
    const days = (calendarDay(date) - calendarDay(new Date())) / 86_400_000;
    const day =
        days === 0
            ? 'hoy'
            : days === 1
              ? 'mañana'
              : new Intl.DateTimeFormat('es-AR', {
                    weekday: 'short',
                    timeZone,
                }).format(date);
    const time = new Intl.DateTimeFormat('es-AR', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone,
    }).format(date);

    return `${day} ${time}`;
}

export function isStoryRatio(width: number, height: number): boolean {
    if (width <= 0 || height <= 0) {
        return false;
    }

    return Math.abs(width / height - 9 / 16) <= 0.035;
}

export function formatPublicationDate(value: string): string {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('es-AR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}
