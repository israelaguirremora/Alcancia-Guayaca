import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Archive,
    CircleAlert,
    CircleCheck,
    CircleHelp,
    CircleMinus,
    Clock,
    Copy,
    Pencil,
    Plus,
    SlidersHorizontal,
    SkipForward,
    Trash2,
    Undo2,
    Wallet,
} from 'lucide-react';
import type { FormEvent, KeyboardEvent as ReactKeyboardEvent } from 'react';
import { useRef, useState } from 'react';
import {
    AMOUNT_HINT,
    describedBy,
    Field,
    FormError,
    formErrors,
} from '@/components/finance/form-fields';
import { useMovementDialog } from '@/components/movements/movement-dialog';
import type { TemplateDialogMode } from '@/components/scheduled/template-dialog';
import { TemplateDialog } from '@/components/scheduled/template-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { adjust, skip, unskip } from '@/routes/scheduled/occurrences';
import { archive, destroy } from '@/routes/scheduled/templates';
import type {
    HistoryOccurrence,
    PendingOccurrence,
    ScheduledOptions,
    TemplateRow,
} from '@/types/finance';

type Props = {
    pending: PendingOccurrence[];
    templates: { active: TemplateRow[]; archived: TemplateRow[] };
    history: HistoryOccurrence[];
    options: ScheduledOptions;
};

type TabKey = 'pending' | 'templates' | 'history';

const TABS: { key: TabKey; label: string }[] = [
    { key: 'pending', label: 'Pendientes' },
    { key: 'templates', label: 'Plantillas' },
    { key: 'history', label: 'Historial' },
];

type BadgeTone = 'danger' | 'accent' | 'warning' | 'success' | 'muted';

const TONE_CLASS: Record<BadgeTone, string> = {
    danger: 'border-danger-line bg-danger-subtle text-danger-fg',
    accent: 'border-accent-line bg-accent-subtle text-accent-fg',
    warning: 'border-warning-line bg-warning-subtle text-warning-fg',
    success: 'border-success-line bg-success-subtle text-success-fg',
    muted: 'border-border bg-muted text-muted-foreground',
};

/**
 * Status as icon + text (the meaning never depends on color alone):
 * vencido, por pagar, esperado, sin confirmar, pagado/recibido, omitido.
 */
function statusBadge(
    status: string,
    kind: string,
): { tone: BadgeTone; icon: LucideIcon } {
    if (status === 'overdue') {
        return kind === 'income'
            ? { tone: 'warning', icon: CircleHelp }
            : { tone: 'danger', icon: CircleAlert };
    }

    if (status === 'paid') {
        return { tone: 'success', icon: CircleCheck };
    }

    if (status === 'skipped') {
        return { tone: 'muted', icon: CircleMinus };
    }

    return { tone: 'accent', icon: Clock };
}

function StatusBadge({
    status,
    kind,
    label,
}: {
    status: string;
    kind: string;
    label: string;
}) {
    const { tone, icon: Icon } = statusBadge(status, kind);

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-sm font-medium whitespace-nowrap',
                TONE_CLASS[tone],
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {label}
        </span>
    );
}

function EmptyState({ title, children }: { title: string; children: string }) {
    return (
        <div className="rounded-xl border border-dashed border-border bg-card p-8 text-center">
            <p className="font-medium">{title}</p>
            <p className="mt-1 text-sm text-muted-foreground">{children}</p>
        </div>
    );
}

const actionClass = 'min-h-11 md:min-h-9';

// --- Pending ---

function PendingList({
    pending,
    onSkip,
    onAdjust,
}: {
    pending: PendingOccurrence[];
    onSkip: (occurrence: PendingOccurrence) => void;
    onAdjust: (occurrence: PendingOccurrence) => void;
}) {
    const { openPay } = useMovementDialog();

    if (pending.length === 0) {
        return (
            <EmptyState title="No tienes pagos pendientes.">
                Aquí aparecen los vencidos y los que empiezan en los próximos 30
                días.
            </EmptyState>
        );
    }

    return (
        <ul aria-label="Pagos pendientes" className="grid gap-3">
            {pending.map((occurrence) => (
                <li
                    key={occurrence.key}
                    className="grid gap-3 rounded-xl border border-border bg-card p-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-center"
                >
                    <div className="grid min-w-0 gap-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-semibold">{occurrence.name}</h3>
                            <StatusBadge
                                status={occurrence.status}
                                kind={occurrence.kind}
                                label={occurrence.status_label}
                            />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {occurrence.kind_label} · {occurrence.date_label}
                        </p>
                        <p className="text-sm">
                            <span className="text-muted-foreground">
                                Monto:{' '}
                            </span>
                            <span className="font-medium tabular-nums">
                                {occurrence.amount_label}
                            </span>
                        </p>
                        {occurrence.note && (
                            <p className="text-sm text-muted-foreground">
                                Nota: {occurrence.note}
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2 md:justify-end">
                        <Button
                            type="button"
                            className={actionClass}
                            onClick={() => openPay(occurrence, occurrence.pay)}
                        >
                            <Wallet aria-hidden="true" />
                            Registrar pago
                            <span className="sr-only">
                                {' '}
                                de {occurrence.name}, {occurrence.period_label}
                            </span>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => onSkip(occurrence)}
                        >
                            <SkipForward aria-hidden="true" />
                            Omitir
                            <span className="sr-only">
                                {' '}
                                {occurrence.name}, {occurrence.period_label}
                            </span>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => onAdjust(occurrence)}
                        >
                            <SlidersHorizontal aria-hidden="true" />
                            Ajustar
                            <span className="sr-only">
                                {' '}
                                {occurrence.name}, {occurrence.period_label}
                            </span>
                        </Button>
                    </div>
                </li>
            ))}
        </ul>
    );
}

// --- Templates ---

function TemplateCard({
    template,
    onEdit,
    onDuplicate,
    onArchive,
    onDelete,
}: {
    template: TemplateRow;
    onEdit?: () => void;
    onDuplicate?: () => void;
    onArchive?: () => void;
    onDelete?: () => void;
}) {
    return (
        <li className="grid gap-3 rounded-xl border border-border bg-card p-4">
            <div className="grid gap-1">
                <h3 className="font-semibold">{template.name}</h3>
                <p className="text-sm text-muted-foreground">
                    {template.kind_label} · {template.day_label}
                </p>
                <p className="text-sm">{template.summary}</p>
                <p className="text-sm">
                    <span className="text-muted-foreground">Monto: </span>
                    <span className="font-medium tabular-nums">
                        {template.amount_label}
                    </span>
                </p>
                {template.account_label && (
                    <p className="text-sm text-muted-foreground">
                        Cuenta: {template.account_label}
                    </p>
                )}
                {template.archived_label && (
                    <p className="text-sm text-muted-foreground">
                        {template.archived_label}
                    </p>
                )}
            </div>
            {(onEdit || onDuplicate || onArchive || onDelete) && (
                <div className="flex flex-wrap gap-2">
                    {onEdit && (
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={onEdit}
                        >
                            <Pencil aria-hidden="true" />
                            Editar
                            <span className="sr-only"> {template.name}</span>
                        </Button>
                    )}
                    {onDuplicate && (
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={onDuplicate}
                        >
                            <Copy aria-hidden="true" />
                            Duplicar
                            <span className="sr-only"> {template.name}</span>
                        </Button>
                    )}
                    {onArchive && (
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={onArchive}
                        >
                            <Archive aria-hidden="true" />
                            Archivar
                            <span className="sr-only"> {template.name}</span>
                        </Button>
                    )}
                    {onDelete && (
                        <Button
                            type="button"
                            variant="outline"
                            className={cn(actionClass, 'text-danger-fg')}
                            onClick={onDelete}
                        >
                            <Trash2 aria-hidden="true" />
                            Borrar
                            <span className="sr-only"> {template.name}</span>
                        </Button>
                    )}
                </div>
            )}
        </li>
    );
}

// --- History ---

function HistoryList({
    history,
    onUnskip,
}: {
    history: HistoryOccurrence[];
    onUnskip: (occurrence: HistoryOccurrence) => void;
}) {
    if (history.length === 0) {
        return (
            <EmptyState title="Todavía no hay historial.">
                Aquí aparecen los pagos registrados y los omitidos de los
                últimos tres meses.
            </EmptyState>
        );
    }

    return (
        <ul aria-label="Historial de pagos" className="grid gap-3">
            {history.map((occurrence) => (
                <li
                    key={occurrence.key}
                    className="grid gap-3 rounded-xl border border-border bg-card p-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-center"
                >
                    <div className="grid min-w-0 gap-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-semibold">{occurrence.name}</h3>
                            <StatusBadge
                                status={occurrence.status}
                                kind={occurrence.kind}
                                label={occurrence.status_label}
                            />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {occurrence.kind_label} · {occurrence.period_label}{' '}
                            · {occurrence.date_label}
                        </p>
                        <p className="text-sm">
                            <span className="text-muted-foreground">
                                Monto:{' '}
                            </span>
                            <span className="font-medium tabular-nums">
                                {occurrence.amount_label}
                            </span>
                        </p>
                        {occurrence.verdict && (
                            <p
                                className={cn(
                                    'flex items-start gap-1.5 text-sm',
                                    occurrence.verdict_outcome === 'above' ||
                                        occurrence.verdict_outcome === 'below'
                                        ? 'text-warning-fg'
                                        : 'text-success-fg',
                                )}
                            >
                                {occurrence.verdict_outcome === 'above' ||
                                occurrence.verdict_outcome === 'below' ? (
                                    <CircleAlert
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CircleCheck
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                )}
                                {occurrence.verdict}
                            </p>
                        )}
                        {occurrence.note && (
                            <p className="text-sm text-muted-foreground">
                                Nota: {occurrence.note}
                            </p>
                        )}
                    </div>
                    {occurrence.can_unskip && (
                        <div className="flex md:justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                className={actionClass}
                                onClick={() => onUnskip(occurrence)}
                            >
                                <Undo2 aria-hidden="true" />
                                Reactivar
                                <span className="sr-only">
                                    {' '}
                                    {occurrence.name}, {occurrence.period_label}
                                </span>
                            </Button>
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}

// --- Dialogs ---

function SkipDialog({
    occurrence,
    onOpenChange,
}: {
    occurrence: PendingOccurrence;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({ note: '' });
    const errors = formErrors(form.errors);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(
            skip.url({
                template: occurrence.template_id,
                period: occurrence.period,
            }),
            {
                preserveScroll: true,
                errorBag: 'occurrence',
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        ¿Omitir {occurrence.name} de{' '}
                        {occurrence.period_label.toLowerCase()}?
                    </DialogTitle>
                    <DialogDescription>
                        Dejará de aparecer como pendiente y quedará en el
                        historial como omitido. Puedes reactivarlo desde el
                        historial.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError message={errors.form} />
                    <Field
                        id="skip-note"
                        label="Nota (opcional)"
                        error={errors.note}
                    >
                        <Input
                            id="skip-note"
                            className="h-11 md:h-10"
                            maxLength={500}
                            autoComplete="off"
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            {...describedBy('skip-note', errors.note)}
                        />
                    </Field>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            className="min-h-11"
                            disabled={form.processing}
                        >
                            Omitir
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function AdjustDialog({
    occurrence,
    onOpenChange,
}: {
    occurrence: PendingOccurrence;
    onOpenChange: (open: boolean) => void;
}) {
    const values = occurrence.adjust;
    const form = useForm({
        due_on: values.due_on,
        amount_min: values.amount_min,
        amount_max: values.amount_max,
        note: values.note,
    });
    const errors = formErrors(form.errors);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) =>
            values.is_range
                ? data
                : {
                      due_on: data.due_on,
                      amount_min: data.amount_min,
                      note: data.note,
                  },
        );
        form.put(
            adjust.url({
                template: occurrence.template_id,
                period: occurrence.period,
            }),
            {
                preserveScroll: true,
                errorBag: 'occurrence',
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        Ajustar {occurrence.name} de{' '}
                        {occurrence.period_label.toLowerCase()}
                    </DialogTitle>
                    <DialogDescription>
                        El ajuste solo cambia este mes; la plantilla sigue
                        igual.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError message={errors.form} />
                    <Field
                        id="adjust-due"
                        label={
                            occurrence.kind === 'income'
                                ? 'Fecha esperada (último día)'
                                : 'Fecha límite'
                        }
                        error={errors.due_on}
                    >
                        <Input
                            id="adjust-due"
                            type="date"
                            className="h-11 md:h-10"
                            value={form.data.due_on}
                            onChange={(event) =>
                                form.setData('due_on', event.target.value)
                            }
                            {...describedBy('adjust-due', errors.due_on)}
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="adjust-min"
                            label={
                                values.is_range ? 'Desde (USD)' : 'Monto (USD)'
                            }
                            error={errors.amount_min}
                        >
                            <Input
                                id="adjust-min"
                                type="text"
                                inputMode="decimal"
                                autoComplete="off"
                                className="h-11 md:h-10"
                                value={form.data.amount_min}
                                onChange={(event) =>
                                    form.setData(
                                        'amount_min',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    errors.amount_min ? true : undefined
                                }
                                aria-describedby={[
                                    'adjust-amount-hint',
                                    errors.amount_min ? 'adjust-min-error' : '',
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                            />
                        </Field>
                        {values.is_range && (
                            <Field
                                id="adjust-max"
                                label="Hasta (USD)"
                                error={errors.amount_max}
                            >
                                <Input
                                    id="adjust-max"
                                    type="text"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    className="h-11 md:h-10"
                                    value={form.data.amount_max}
                                    onChange={(event) =>
                                        form.setData(
                                            'amount_max',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        errors.amount_max ? true : undefined
                                    }
                                    aria-describedby={[
                                        'adjust-amount-hint',
                                        errors.amount_max
                                            ? 'adjust-max-error'
                                            : '',
                                    ]
                                        .filter(Boolean)
                                        .join(' ')}
                                />
                            </Field>
                        )}
                    </div>
                    <p
                        id="adjust-amount-hint"
                        className="text-sm text-muted-foreground"
                    >
                        {AMOUNT_HINT}
                    </p>
                    <Field
                        id="adjust-note"
                        label="Nota (opcional)"
                        error={errors.note}
                    >
                        <Input
                            id="adjust-note"
                            className="h-11 md:h-10"
                            maxLength={500}
                            autoComplete="off"
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            {...describedBy('adjust-note', errors.note)}
                        />
                    </Field>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            className="min-h-11"
                            disabled={form.processing}
                        >
                            Guardar ajuste
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

type Confirm =
    | { kind: 'unskip'; occurrence: HistoryOccurrence }
    | { kind: 'archive'; template: TemplateRow }
    | { kind: 'delete'; template: TemplateRow };

function ConfirmDialog({
    confirm,
    onOpenChange,
}: {
    confirm: Confirm;
    onOpenChange: (open: boolean) => void;
}) {
    const [processing, setProcessing] = useState(false);
    const errors = formErrors(usePage().props.errors);

    const texts = {
        unskip: {
            heading: `¿Reactivar ${confirm.kind === 'unskip' ? confirm.occurrence.name : ''}?`,
            body: 'Volverá a la lista de pendientes según su fecha.',
            action: 'Reactivar',
        },
        archive: {
            heading: `¿Archivar «${confirm.kind !== 'unskip' ? confirm.template.name : ''}»?`,
            body: 'Deja de generar pagos desde ahora. Su historial se conserva. Una plantilla archivada no se puede restaurar: si la necesitas otra vez, crea una nueva.',
            action: 'Archivar',
        },
        delete: {
            heading: `¿Borrar «${confirm.kind !== 'unskip' ? confirm.template.name : ''}»?`,
            body: 'La plantilla y sus ajustes se borran para siempre. No tiene pagos ni omisiones registrados, así que no se pierde historial.',
            action: 'Borrar',
        },
    }[confirm.kind];

    const run = () => {
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onOpenChange(false),
        };

        if (confirm.kind === 'unskip') {
            router.post(
                unskip.url({
                    template: confirm.occurrence.template_id,
                    period: confirm.occurrence.period,
                }),
                {},
                options,
            );
        } else if (confirm.kind === 'archive') {
            router.post(archive.url(confirm.template.id), {}, options);
        } else {
            router.delete(destroy.url(confirm.template.id), options);
        }
    };

    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{texts.heading}</DialogTitle>
                    <DialogDescription>{texts.body}</DialogDescription>
                </DialogHeader>
                <FormError message={errors.form} />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant={
                            confirm.kind === 'unskip'
                                ? 'default'
                                : 'destructive'
                        }
                        className="min-h-11"
                        disabled={processing}
                        onClick={run}
                    >
                        {texts.action}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

// --- Page ---

export default function ScheduledIndex({
    pending,
    templates,
    history,
    options,
}: Props) {
    const [tab, setTab] = useState<TabKey>('pending');
    const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const [templateDialog, setTemplateDialog] = useState<{
        open: boolean;
        mode: TemplateDialogMode;
        session: number;
    }>({ open: false, mode: { kind: 'new' }, session: 0 });
    const [skipping, setSkipping] = useState<PendingOccurrence | null>(null);
    const [adjusting, setAdjusting] = useState<PendingOccurrence | null>(null);
    const [confirm, setConfirm] = useState<Confirm | null>(null);

    const openTemplate = (mode: TemplateDialogMode) =>
        setTemplateDialog((current) => ({
            open: true,
            mode,
            session: current.session + 1,
        }));

    const onTabKeyDown = (
        event: ReactKeyboardEvent<HTMLButtonElement>,
        index: number,
    ) => {
        const keys: Record<string, number> = {
            ArrowRight: (index + 1) % TABS.length,
            ArrowLeft: (index - 1 + TABS.length) % TABS.length,
            Home: 0,
            End: TABS.length - 1,
        };

        if (!(event.key in keys)) {
            return;
        }

        event.preventDefault();
        const next = TABS[keys[event.key]];
        setTab(next.key);
        tabRefs.current[next.key]?.focus();
    };

    const counts: Record<TabKey, number> = {
        pending: pending.length,
        templates: templates.active.length,
        history: history.length,
    };

    return (
        <>
            <Head title="Pagos programados" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <p className="max-w-prose text-sm text-muted-foreground">
                        Gastos, ingresos y aportes que esperas cada mes, cada
                        año o una sola vez.
                    </p>
                    <Button
                        type="button"
                        className="min-h-11"
                        onClick={() => openTemplate({ kind: 'new' })}
                    >
                        <Plus aria-hidden="true" />
                        Nueva plantilla
                    </Button>
                </div>

                <div
                    role="tablist"
                    aria-label="Secciones de pagos programados"
                    className="grid grid-cols-3 rounded-xl border border-border bg-card p-1 sm:inline-grid sm:w-auto"
                >
                    {TABS.map((option, index) => {
                        const selected = option.key === tab;

                        return (
                            <button
                                key={option.key}
                                ref={(element) => {
                                    tabRefs.current[option.key] = element;
                                }}
                                type="button"
                                role="tab"
                                id={`scheduled-tab-${option.key}`}
                                aria-selected={selected}
                                aria-controls={`scheduled-panel-${option.key}`}
                                tabIndex={selected ? 0 : -1}
                                onClick={() => setTab(option.key)}
                                onKeyDown={(event) =>
                                    onTabKeyDown(event, index)
                                }
                                className={cn(
                                    'min-h-11 rounded-lg px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors',
                                    selected
                                        ? 'bg-accent text-accent-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                {option.label}{' '}
                                <span className="tabular-nums">
                                    ({counts[option.key]})
                                </span>
                            </button>
                        );
                    })}
                </div>

                <div
                    role="tabpanel"
                    id={`scheduled-panel-${tab}`}
                    aria-labelledby={`scheduled-tab-${tab}`}
                    tabIndex={0}
                    className="rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    {tab === 'pending' && (
                        <PendingList
                            pending={pending}
                            onSkip={setSkipping}
                            onAdjust={setAdjusting}
                        />
                    )}

                    {tab === 'templates' && (
                        <div className="space-y-6">
                            <section aria-labelledby="templates-active">
                                <h2
                                    id="templates-active"
                                    className="mb-3 text-lg font-semibold"
                                >
                                    Activas
                                </h2>
                                {templates.active.length === 0 ? (
                                    <EmptyState title="No tienes plantillas activas.">
                                        Crea una con «Nueva plantilla» para ver
                                        aquí lo que esperas pagar o recibir.
                                    </EmptyState>
                                ) : (
                                    <ul className="grid gap-3 lg:grid-cols-2">
                                        {templates.active.map((template) => (
                                            <TemplateCard
                                                key={template.id}
                                                template={template}
                                                onEdit={() =>
                                                    openTemplate({
                                                        kind: 'edit',
                                                        id: template.id,
                                                        values: template.values,
                                                    })
                                                }
                                                onDuplicate={() =>
                                                    openTemplate({
                                                        kind: 'new',
                                                        values: {
                                                            ...template.values,
                                                            starts_month:
                                                                options.current_month,
                                                        },
                                                    })
                                                }
                                                onArchive={() =>
                                                    setConfirm({
                                                        kind: 'archive',
                                                        template,
                                                    })
                                                }
                                                onDelete={
                                                    template.can_delete
                                                        ? () =>
                                                              setConfirm({
                                                                  kind: 'delete',
                                                                  template,
                                                              })
                                                        : undefined
                                                }
                                            />
                                        ))}
                                    </ul>
                                )}
                            </section>

                            {templates.archived.length > 0 && (
                                <section aria-labelledby="templates-archived">
                                    <h2
                                        id="templates-archived"
                                        className="mb-3 text-lg font-semibold"
                                    >
                                        Archivadas
                                    </h2>
                                    <ul className="grid gap-3 lg:grid-cols-2">
                                        {templates.archived.map((template) => (
                                            <TemplateCard
                                                key={template.id}
                                                template={template}
                                            />
                                        ))}
                                    </ul>
                                </section>
                            )}
                        </div>
                    )}

                    {tab === 'history' && (
                        <HistoryList
                            history={history}
                            onUnskip={(occurrence) =>
                                setConfirm({ kind: 'unskip', occurrence })
                            }
                        />
                    )}
                </div>
            </div>

            <TemplateDialog
                key={templateDialog.session}
                open={templateDialog.open}
                onOpenChange={(open) =>
                    setTemplateDialog((current) => ({ ...current, open }))
                }
                mode={templateDialog.mode}
                options={options}
            />

            {skipping && (
                <SkipDialog
                    occurrence={skipping}
                    onOpenChange={(open) => !open && setSkipping(null)}
                />
            )}

            {adjusting && (
                <AdjustDialog
                    occurrence={adjusting}
                    onOpenChange={(open) => !open && setAdjusting(null)}
                />
            )}

            {confirm && (
                <ConfirmDialog
                    confirm={confirm}
                    onOpenChange={(open) => !open && setConfirm(null)}
                />
            )}
        </>
    );
}

ScheduledIndex.layout = { title: 'Pagos programados' };
