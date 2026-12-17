import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { OperationalClosePageProps } from '../types';

const closeUrl = '/admin/management/operational-close';
const dateLabel = (value: string) => value.split('-').reverse().join('/');
const timestampLabel = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('es-AR', {
              dateStyle: 'short',
              timeStyle: 'short',
              timeZone: 'America/Argentina/Buenos_Aires',
          }).format(new Date(value))
        : '—';

export function OperationalClosePanels({
    overview,
    business_today: businessToday,
    canManage,
}: OperationalClosePageProps & { canManage: boolean }) {
    const [closing, setClosing] = useState(false);
    const [reopening, setReopening] = useState(false);
    const [cutoff, setCutoff] = useState(businessToday);
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(event: FormEvent, reopen: boolean) {
        event.preventDefault();

        if (processing) {
            return;
        }

        setProcessing(true);
        setErrors({});
        router.post(
            reopen ? `${closeUrl}/reopen` : closeUrl,
            reopen ? {} : { cutoff_date: cutoff, note },
            {
                preserveScroll: true,
                onError: setErrors,
                onSuccess: () => {
                    setClosing(false);
                    setReopening(false);
                    setNote('');
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <Card className="admin-ui admin-panel">
                <h2 className="text-xl font-semibold">Período abierto</h2>
                <p className="text-lg">{overview.open_period.label}</p>
                <p className="text-sm text-admin-text-secondary">
                    El cierre solo marca desde qué fecha se cuentan los
                    reportes. Conserva todo el historial, no cambia saldos ni
                    bloquea operaciones anteriores.
                </p>
                {canManage && (
                    <Dialog
                        open={closing}
                        onOpenChange={(open) => {
                            if (!processing) {
                                setClosing(open);
                                setErrors({});

                                if (open) {
                                    setCutoff(businessToday);
                                }
                            }
                        }}
                    >
                        <DialogTrigger asChild>
                            <Button className="w-full sm:w-fit">
                                Cerrar período
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="admin-ui admin-shell max-h-[90dvh] overflow-y-auto">
                            <DialogHeader>
                                <DialogTitle>
                                    Confirmar cierre de período
                                </DialogTitle>
                                <DialogDescription>
                                    La fecha elegida es el primer día del
                                    período abierto (inclusive). Las fechas
                                    anteriores quedan fuera del reporte por
                                    defecto. Podés reabrir el cierre; no se
                                    mueve dinero.
                                </DialogDescription>
                            </DialogHeader>
                            <form
                                onSubmit={(event) => submit(event, false)}
                                className="grid gap-4"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="close-cutoff">
                                        Inicio del período abierto
                                    </Label>
                                    <Input
                                        id="close-cutoff"
                                        type="date"
                                        lang="es-AR"
                                        required
                                        max={businessToday}
                                        value={cutoff}
                                        onChange={(event) =>
                                            setCutoff(event.target.value)
                                        }
                                        aria-invalid={!!errors.cutoff_date}
                                        aria-describedby={
                                            errors.cutoff_date
                                                ? 'close-cutoff-error'
                                                : undefined
                                        }
                                    />
                                    {errors.cutoff_date && (
                                        <p
                                            id="close-cutoff-error"
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {errors.cutoff_date}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="close-note">
                                        Nota (opcional)
                                    </Label>
                                    <Textarea
                                        id="close-note"
                                        maxLength={500}
                                        value={note}
                                        onChange={(event) =>
                                            setNote(event.target.value)
                                        }
                                        aria-invalid={!!errors.note}
                                        aria-describedby={
                                            errors.note
                                                ? 'close-note-error'
                                                : undefined
                                        }
                                    />
                                    {errors.note && (
                                        <p
                                            id="close-note-error"
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {errors.note}
                                        </p>
                                    )}
                                </div>
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() => setClosing(false)}
                                    >
                                        Cancelar
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? 'Guardando…'
                                            : 'Confirmar cierre'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                )}
            </Card>
            <Card className="admin-ui admin-panel">
                <h2 className="text-xl font-semibold">Historial de cierres</h2>
                {overview.closes.length === 0 ? (
                    <p className="text-sm text-admin-text-secondary">
                        Todavía no hay cierres. Los reportes incluyen todo el
                        historial.
                    </p>
                ) : (
                    <ul className="grid min-w-0 gap-4">
                        {overview.closes.map((close) => (
                            <li
                                key={close.id}
                                className="min-w-0 rounded-lg border border-admin-border p-4"
                            >
                                <article className="grid min-w-0 gap-3 sm:grid-cols-[1fr_auto]">
                                    <div className="grid min-w-0 gap-2 break-words">
                                        <h3 className="font-semibold">
                                            Desde el{' '}
                                            {dateLabel(close.cutoff_date)}
                                        </h3>
                                        <p className="text-sm">
                                            Estado:{' '}
                                            {close.reopened_at
                                                ? 'Reabierto'
                                                : close.is_active
                                                  ? 'Activo'
                                                  : 'Histórico'}
                                        </p>
                                        <p className="text-sm text-admin-text-secondary">
                                            Cerrado por{' '}
                                            {close.closed_by_name ??
                                                'Usuario no disponible'}{' '}
                                            · {timestampLabel(close.closed_at)}
                                        </p>
                                        {close.note && (
                                            <p className="text-sm whitespace-pre-wrap">
                                                {close.note}
                                            </p>
                                        )}
                                        {close.reopened_at && (
                                            <p className="text-sm text-admin-text-secondary">
                                                Reabierto por{' '}
                                                {close.reopened_by_name ??
                                                    'Usuario no disponible'}{' '}
                                                ·{' '}
                                                {timestampLabel(
                                                    close.reopened_at,
                                                )}
                                            </p>
                                        )}
                                    </div>
                                    {canManage &&
                                        overview.can_reopen &&
                                        close.is_active && (
                                            <Dialog
                                                open={reopening}
                                                onOpenChange={(open) => {
                                                    if (!processing) {
                                                        setReopening(open);
                                                        setErrors({});
                                                    }
                                                }}
                                            >
                                                <DialogTrigger asChild>
                                                    <Button
                                                        variant="outline"
                                                        className="sm:self-start"
                                                    >
                                                        Reabrir
                                                    </Button>
                                                </DialogTrigger>
                                                <DialogContent className="admin-ui admin-shell">
                                                    <DialogHeader>
                                                        <DialogTitle>
                                                            ¿Reabrir el último
                                                            cierre?
                                                        </DialogTitle>
                                                        <DialogDescription>
                                                            Los reportes
                                                            volverán a contar
                                                            desde el cierre
                                                            anterior, o desde
                                                            siempre si no queda
                                                            ninguno. Se conserva
                                                            este cierre y se
                                                            registra quién lo
                                                            reabrió y cuándo.
                                                            Los saldos no
                                                            cambian.
                                                        </DialogDescription>
                                                    </DialogHeader>
                                                    <form
                                                        onSubmit={(event) =>
                                                            submit(event, true)
                                                        }
                                                        className="grid gap-4"
                                                    >
                                                        {errors.close && (
                                                            <p
                                                                role="alert"
                                                                className="text-sm text-destructive"
                                                            >
                                                                {errors.close}
                                                            </p>
                                                        )}
                                                        <DialogFooter>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                disabled={
                                                                    processing
                                                                }
                                                                onClick={() =>
                                                                    setReopening(
                                                                        false,
                                                                    )
                                                                }
                                                            >
                                                                Cancelar
                                                            </Button>
                                                            <Button
                                                                type="submit"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                {processing
                                                                    ? 'Guardando…'
                                                                    : 'Confirmar reapertura'}
                                                            </Button>
                                                        </DialogFooter>
                                                    </form>
                                                </DialogContent>
                                            </Dialog>
                                        )}
                                </article>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </>
    );
}
