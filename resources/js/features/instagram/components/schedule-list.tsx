import { CalendarClock, EllipsisVertical, ImagePlus, Plus } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { describeDays, formatRelativeRun } from '../presentation';
import type { InstagramStoryAsset, InstagramStorySchedule } from '../types';

const filters = [
    { id: 'ready', label: 'En uso' },
    { id: 'missing', label: 'Sin imagen' },
    { id: 'inactive', label: 'Inactivas' },
    { id: 'all', label: 'Todas' },
] as const;

type Filter = (typeof filters)[number]['id'];

const emptyMessages: Record<Filter, string> = {
    ready: 'No hay programaciones en uso',
    missing: 'No hay programaciones sin imagen',
    inactive: 'No hay programaciones inactivas',
    all: 'Todavía no hay programaciones',
};

const visibilityEvent = 'instagram-schedule-visibility';

function subscribeToVisibility(listener: () => void) {
    window.addEventListener('storage', listener);
    window.addEventListener(visibilityEvent, listener);

    return () => {
        window.removeEventListener('storage', listener);
        window.removeEventListener(visibilityEvent, listener);
    };
}

function storedVisibility(key: string) {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function hiddenScheduleIds(raw: string | null): number[] {
    try {
        const ids: unknown = raw ? JSON.parse(raw) : [];

        return Array.isArray(ids) ? ids.filter(Number.isSafeInteger) : [];
    } catch {
        return [];
    }
}

function isReady(schedule: InstagramStorySchedule) {
    return schedule.is_active && schedule.asset?.is_active === true;
}

function nextRun(schedule: InstagramStorySchedule) {
    return schedule.next_run_at
        ? Date.parse(schedule.next_run_at)
        : Number.MAX_SAFE_INTEGER;
}

export function ScheduleList({
    userId,
    timezone,
    schedules,
    onAdd,
    onEdit,
    onPreview,
}: {
    userId: number;
    timezone: string;
    schedules: InstagramStorySchedule[];
    onAdd: () => void;
    onEdit: (schedule: InstagramStorySchedule) => void;
    onPreview: (asset: InstagramStoryAsset) => void;
}) {
    const [filter, setFilter] = useState<Filter>('ready');
    const [temporaryHidden, setTemporaryHidden] = useState<number[]>();
    const storageKey = `instagram:schedule-visibility:${userId}`;
    const stored = useSyncExternalStore(
        subscribeToVisibility,
        () => storedVisibility(storageKey),
        () => null,
    );
    const hidden = new Set(temporaryHidden ?? hiddenScheduleIds(stored));
    const ready = schedules.filter(isReady);
    const unhidden = schedules.filter((schedule) => !hidden.has(schedule.id));
    const groups: Record<Filter, InstagramStorySchedule[]> = {
        ready: ready
            .filter((schedule) => !hidden.has(schedule.id))
            .sort((a, b) => nextRun(a) - nextRun(b)),
        missing: unhidden.filter((schedule) => !schedule.asset),
        inactive: unhidden.filter((schedule) => !schedule.is_active),
        all: schedules,
    };
    const visible = groups[filter];

    // Queue positions still include hidden schedules: hiding only affects display.
    const batches = new Map<string, InstagramStorySchedule[]>();

    for (const schedule of ready) {
        const batch = batches.get(schedule.time) ?? [];
        batch.push(schedule);
        batches.set(schedule.time, batch);
    }

    const visibleTimes = new Set(
        visible.filter(isReady).map(({ time }) => time),
    );
    const toggleHidden = (id: number) => {
        const wasHidden = hidden.has(id);
        const next = wasHidden
            ? [...hidden].filter((value) => value !== id)
            : [...hidden, id];

        try {
            window.localStorage.setItem(storageKey, JSON.stringify(next));
            setTemporaryHidden(undefined);
            window.dispatchEvent(new Event(visibilityEvent));
        } catch {
            setTemporaryHidden(next);
        }

        toast.success(
            wasHidden
                ? 'Programación visible de nuevo'
                : 'Programación oculta de tu vista',
            { description: 'El estado de publicación no cambió.' },
        );
    };

    return (
        <section aria-labelledby="schedules-title" className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="schedules-title"
                    className="text-xl font-semibold text-admin-text-primary"
                >
                    Programaciones
                </h2>
                <Button type="button" className="h-11" onClick={onAdd}>
                    <Plus /> Agregar
                </Button>
            </div>

            <div
                role="group"
                aria-label="Filtrar programaciones"
                className="hidden flex-wrap items-center gap-2 sm:flex"
            >
                {filters.map(({ id, label }) => (
                    <Button
                        key={id}
                        type="button"
                        variant={filter === id ? 'secondary' : 'outline'}
                        aria-pressed={filter === id}
                        className="h-10"
                        onClick={() => setFilter(id)}
                    >
                        {label}{' '}
                        <span className="text-admin-text-secondary tabular-nums">
                            {groups[id].length}
                        </span>
                    </Button>
                ))}
            </div>
            <label className="flex items-center gap-3 text-sm font-medium sm:hidden">
                <span>Ver</span>
                <select
                    aria-label="Filtrar programaciones"
                    className="h-11 min-w-0 flex-1 rounded-lg border border-admin-border bg-admin-surface px-3 text-admin-text-primary"
                    value={filter}
                    onChange={(event) => {
                        const option = filters.find(
                            ({ id }) => id === event.target.value,
                        );

                        if (option) {
                            setFilter(option.id);
                        }
                    }}
                >
                    {filters.map(({ id, label }) => (
                        <option key={id} value={id}>
                            {label} ({groups[id].length})
                        </option>
                    ))}
                </select>
            </label>

            {visible.length === 0 ? (
                <div className="grid justify-items-center gap-2 rounded-xl border border-dashed border-admin-border p-5 text-center">
                    <CalendarClock
                        aria-hidden="true"
                        className="size-5 text-admin-text-tertiary"
                    />
                    <h3 className="font-semibold text-admin-text-primary">
                        {emptyMessages[filter]}
                    </h3>
                    {schedules.length === 0 ? (
                        <Button type="button" variant="outline" onClick={onAdd}>
                            Crear programación
                        </Button>
                    ) : filter === 'ready' && groups.missing.length > 0 ? (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setFilter('missing')}
                        >
                            Ver programaciones sin imagen
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setFilter('all')}
                        >
                            Ver todas
                        </Button>
                    )}
                </div>
            ) : (
                <ul
                    role="list"
                    className="divide-y divide-admin-border rounded-xl border border-admin-border bg-admin-surface"
                >
                    {visible.map((schedule) => {
                        const asset = schedule.asset;
                        const next = formatRelativeRun(
                            schedule.next_run_at,
                            timezone,
                        );
                        const batch = batches.get(schedule.time) ?? [];
                        const position = batch.findIndex(
                            ({ id }) => id === schedule.id,
                        );
                        const isHidden = hidden.has(schedule.id);

                        return (
                            <li
                                key={schedule.id}
                                className="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-2 px-2 py-2 sm:gap-x-4 sm:px-3"
                            >
                                {asset ? (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Ver imagen de ${schedule.name}`}
                                        className="h-11 w-11"
                                        onClick={() => onPreview(asset)}
                                    >
                                        <img
                                            src={asset.preview_url}
                                            alt=""
                                            loading="lazy"
                                            className="h-11 w-7 rounded-md object-cover"
                                        />
                                    </Button>
                                ) : (
                                    <span className="grid size-11 place-items-center rounded-md bg-admin-surface-raised text-admin-text-tertiary">
                                        <ImagePlus
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </span>
                                )}
                                <div className="grid min-w-0 gap-x-4 gap-y-0.5 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] md:items-center">
                                    <div className="min-w-0">
                                        <button
                                            type="button"
                                            className="min-h-6 text-left font-semibold break-words text-admin-text-primary hover:underline focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-admin-accent"
                                            onClick={() => onEdit(schedule)}
                                        >
                                            {schedule.name}
                                        </button>
                                        <p className="text-xs text-admin-text-secondary">
                                            {schedule.time} ·{' '}
                                            {describeDays(
                                                schedule.days_of_week,
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-admin-text-secondary">
                                        {isReady(schedule) && next && (
                                            <span>
                                                Próxima: {next}
                                                {batch.length > 1 &&
                                                    position >= 0 &&
                                                    ` · Orden ${position + 1}`}
                                            </span>
                                        )}
                                        {filter !== 'ready' && (
                                            <Badge variant="outline">
                                                {schedule.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </Badge>
                                        )}
                                        {!asset && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                aria-label={`Asignar imagen a ${schedule.name}`}
                                                className="min-h-10 px-1.5 text-xs text-admin-accent-text"
                                                onClick={() => onEdit(schedule)}
                                            >
                                                Asignar imagen
                                            </Button>
                                        )}
                                        {isHidden && (
                                            <span>Oculta en tu vista</span>
                                        )}
                                    </div>
                                </div>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-11"
                                            aria-label={`Acciones para ${schedule.name}`}
                                        >
                                            <EllipsisVertical />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            onSelect={() => onEdit(schedule)}
                                        >
                                            Editar programación
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            onSelect={() =>
                                                toggleHidden(schedule.id)
                                            }
                                        >
                                            {isHidden
                                                ? 'Volver a mostrar'
                                                : 'Ocultar de mi vista'}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </li>
                        );
                    })}
                </ul>
            )}

            {[...batches]
                .filter(
                    ([time, batch]) =>
                        batch.length > 1 && visibleTimes.has(time),
                )
                .map(([time, batch]) => (
                    <p
                        key={time}
                        className="px-1 text-sm text-admin-text-secondary"
                    >
                        <strong>
                            {batch.length} historias programadas a las {time}.
                        </strong>{' '}
                        Se publicarán en cola según su orden.
                    </p>
                ))}
        </section>
    );
}
