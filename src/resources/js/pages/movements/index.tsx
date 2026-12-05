import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Link2,
    Lock,
    Pencil,
    Plus,
    Trash2,
    Undo2,
} from 'lucide-react';
import type { RefObject } from 'react';
import { useRef, useState } from 'react';
import {
    FormError,
    formErrors,
    NativeSelect,
} from '@/components/finance/form-fields';
import { useMovementDialog } from '@/components/movements/movement-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { destroy, index } from '@/routes/movements';
import type { MovementKind, MovementRow } from '@/types/finance';

type Props = {
    month: {
        value: string;
        label: string;
        previous: string;
        previous_label: string;
        next: string | null;
        next_label: string | null;
    };
    filters: { account_id: number | null };
    accountOptions: { id: number; label: string }[];
    movements: MovementRow[];
};

/**
 * Amount color by kind; the sign and the «Tipo» column ("Reembolso",
 * "Transferencia") carry the meaning too.
 */
const AMOUNT_TONE: Record<MovementKind, string> = {
    income: 'text-success-fg',
    expense: 'text-danger-fg',
    transfer: 'text-foreground',
    refund: 'text-success-fg',
};

function query(month: string, accountId: number | null) {
    return accountId === null
        ? { mes: month }
        : { mes: month, cuenta: accountId };
}

function MonthNav({
    month,
    accountId,
}: {
    month: Props['month'];
    accountId: number | null;
}) {
    const linkClass =
        'inline-flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-md border border-input bg-card px-3 text-sm font-medium outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors';

    return (
        <nav aria-label="Cambiar de mes" className="flex items-center gap-2">
            <Link
                href={index.url({ query: query(month.previous, accountId) })}
                preserveScroll
                className={linkClass}
                aria-label={`Mes anterior: ${month.previous_label}`}
            >
                <ChevronLeft className="size-4" aria-hidden="true" />
                <span className="hidden sm:inline">Anterior</span>
            </Link>
            {month.next ? (
                <Link
                    href={index.url({ query: query(month.next, accountId) })}
                    preserveScroll
                    className={linkClass}
                    aria-label={`Mes siguiente: ${month.next_label}`}
                >
                    <span className="hidden sm:inline">Siguiente</span>
                    <ChevronRight className="size-4" aria-hidden="true" />
                </Link>
            ) : (
                <span
                    role="link"
                    aria-disabled="true"
                    aria-label="Mes siguiente: no disponible, es el mes actual"
                    className={cn(
                        linkClass,
                        'cursor-not-allowed text-muted-foreground opacity-60 hover:bg-card',
                    )}
                >
                    <span className="hidden sm:inline">Siguiente</span>
                    <ChevronRight className="size-4" aria-hidden="true" />
                </span>
            )}
        </nav>
    );
}

/**
 * Move focus to a movement row of the list (the visible one: table on
 * desktop, stacked list on mobile). Used to reach the parent of a fee row,
 * which always has the same date and so is on the same month.
 */
function goToMovement(id: number) {
    const target = Array.from(
        document.querySelectorAll<HTMLElement>(`[data-movement-id="${id}"]`),
    ).find((element) => element.offsetParent !== null);

    if (!target) {
        return;
    }

    const reduced = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    target.scrollIntoView({
        block: 'center',
        behavior: reduced ? 'auto' : 'smooth',
    });
    target.focus({ preventScroll: true });
}

/** Focus style of a row reached with goToMovement. */
const ROW_FOCUS = 'outline-none focus:bg-accent';

/**
 * A fee row has no actions of its own: it is locked and managed through its
 * parent, reachable with the button.
 */
function FeeRowActions({ movement }: { movement: MovementRow }) {
    if (!movement.fee_of) {
        return null;
    }

    const parentId = movement.fee_of.id;

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            <span className="inline-flex items-center gap-1 text-sm text-muted-foreground">
                <Lock aria-hidden="true" className="size-4" />
                Se edita desde su movimiento
            </span>
            <Button
                type="button"
                variant="outline"
                className="min-h-11 md:min-h-9"
                onClick={() => goToMovement(parentId)}
            >
                <Link2 aria-hidden="true" />
                Ver movimiento
                <span className="sr-only">
                    {' '}
                    principal: {movement.fee_of.label}
                </span>
            </Button>
        </div>
    );
}

function RowActions({
    movement,
    onEdit,
    onDelete,
    onRefund,
}: {
    movement: MovementRow;
    onEdit: () => void;
    onDelete: () => void;
    onRefund: () => void;
}) {
    if (movement.is_fee) {
        return <FeeRowActions movement={movement} />;
    }

    const what = `${movement.kind_label.toLowerCase()} del ${movement.date_label} por ${movement.amount_display}`;
    // Expenses with something left to refund (the server only sends it then).
    const refundable = movement.kind === 'expense' && movement.refund !== null;

    return (
        <div className="flex flex-wrap justify-end gap-2">
            {refundable && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onRefund}
                    aria-label={`Reembolsar ${what}`}
                >
                    <Undo2 aria-hidden="true" />
                    Reembolsar
                </Button>
            )}
            <Button
                type="button"
                variant="outline"
                className="min-h-11 min-w-11 md:min-h-9 md:min-w-9"
                onClick={onEdit}
            >
                <Pencil aria-hidden="true" />
                <span className="sr-only">Editar {what}</span>
            </Button>
            <Button
                type="button"
                variant="outline"
                className="min-h-11 min-w-11 md:min-h-9 md:min-w-9"
                onClick={onDelete}
            >
                <Trash2 aria-hidden="true" />
                <span className="sr-only">Dar de baja {what}</span>
            </Button>
        </div>
    );
}

function Amount({ movement }: { movement: MovementRow }) {
    return (
        <span
            className={cn(
                'font-semibold tabular-nums',
                AMOUNT_TONE[movement.kind],
            )}
        >
            {movement.amount_display}
        </span>
    );
}

/**
 * Line color under the kind label (3:1 against the card). The text is always
 * there: income and refund share a color and only the text tells them apart.
 */
const KIND_LINE: Record<MovementKind, string> = {
    expense: 'border-danger-fg',
    income: 'border-success-fg',
    refund: 'border-success-fg',
    transfer: 'border-line-emphasis',
};

function KindLabel({ movement }: { movement: MovementRow }) {
    return (
        <span
            className={cn(
                'inline-block border-b-2 pb-0.5 whitespace-nowrap text-foreground',
                KIND_LINE[movement.kind],
            )}
        >
            {movement.kind_label}
        </span>
    );
}

function Description({ movement }: { movement: MovementRow }) {
    return (
        <div className="min-w-0">
            <span className="font-medium">
                {movement.category_label ??
                    (movement.kind === 'transfer'
                        ? 'Transferencia'
                        : 'Sin categoría')}
            </span>
            {movement.note && (
                <p className="truncate text-sm text-muted-foreground">
                    {movement.note}
                </p>
            )}
            {movement.refund_hint && (
                <p className="text-sm text-muted-foreground">
                    {movement.refund_hint}
                </p>
            )}
            {movement.refunded_label && (
                <p className="text-sm text-muted-foreground">
                    {movement.refunded_label}
                </p>
            )}
            {movement.fee_of && (
                <p className="inline-flex items-center gap-1 text-sm text-muted-foreground">
                    <Link2 aria-hidden="true" className="size-4 shrink-0" />
                    {movement.fee_of.label}
                </p>
            )}
            {movement.fee_label && (
                <p className="inline-flex items-center gap-1 text-sm text-muted-foreground">
                    <Link2 aria-hidden="true" className="size-4 shrink-0" />
                    {movement.fee_label} (gasto aparte)
                </p>
            )}
        </div>
    );
}

function DeleteMovementDialog({
    movement,
    onOpenChange,
    returnFocusTo,
}: {
    movement: MovementRow;
    onOpenChange: (open: boolean) => void;
    returnFocusTo: RefObject<HTMLHeadingElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const isTransfer = movement.kind === 'transfer';
    const isRefund = movement.kind === 'refund';
    // The server rejects it too; the dialog only explains why.
    const blocked = movement.kind === 'expense' && movement.has_refunds;
    const amount = movement.amount_display.replace(/^[+-]/, '');
    const title = blocked
        ? 'Este gasto no se puede dar de baja todavía'
        : isTransfer
          ? '¿Dar de baja esta transferencia?'
          : isRefund
            ? '¿Dar de baja este reembolso?'
            : '¿Dar de baja este movimiento?';
    const text = blocked
        ? `Tiene reembolsos activos (${movement.refunded_label}). Da de baja primero sus reembolsos y después podrás dar de baja el gasto.`
        : isTransfer
          ? `Se eliminará la transferencia completa (${movement.account_label}), con sus dos partes. Los saldos de ambas cuentas volverán a calcularse sin ella.`
          : isRefund
            ? `Al dar de baja este reembolso, el monto vuelve a ser reembolsable y el saldo de «${movement.account_label}» baja en ${amount}.`
            : `El ${movement.kind_label.toLowerCase()} de ${movement.amount_display} del ${movement.date_label} dejará de aparecer en la lista y el saldo de ${movement.account_label} se recalculará sin él.`;
    // The fee row goes with its parent.
    const feeText =
        !blocked && movement.fee_label
            ? ` También se dará de baja la comisión vinculada (${movement.fee_label}).`
            : '';

    const confirm = () => {
        router.delete(destroy.url(movement.id), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    // The row may be gone: return focus to the month heading.
                    event.preventDefault();
                    returnFocusTo.current?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {text}
                        {feeText}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={() => onOpenChange(false)}
                    >
                        {blocked ? 'Entendido' : 'Cancelar'}
                    </Button>
                    {!blocked && (
                        <Button
                            type="button"
                            variant="destructive"
                            className="min-h-11"
                            disabled={processing}
                            onClick={confirm}
                        >
                            Dar de baja
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function MovementsIndex({
    month,
    filters,
    accountOptions,
    movements,
}: Props) {
    const { openNew, openEdit, openRefund } = useMovementDialog();
    const pageErrors = formErrors(usePage().props.errors);
    const [deleting, setDeleting] = useState<MovementRow | null>(null);
    const headingRef = useRef<HTMLHeadingElement>(null);

    const filterByAccount = (value: string) => {
        router.get(
            index.url({
                query: query(month.value, value === '' ? null : Number(value)),
            }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <>
            <Head title="Movimientos" />

            <div className="space-y-6">
                <FormError message={pageErrors.form} />

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <h2
                            ref={headingRef}
                            tabIndex={-1}
                            className="text-xl font-semibold outline-none"
                        >
                            {month.label}
                        </h2>
                        <MonthNav
                            month={month}
                            accountId={filters.account_id}
                        />
                    </div>

                    <div className="grid w-full gap-1.5 sm:w-72">
                        <Label htmlFor="movements-account">Cuenta</Label>
                        <NativeSelect
                            id="movements-account"
                            className="h-11 md:h-10"
                            value={filters.account_id ?? ''}
                            onChange={(event) =>
                                filterByAccount(event.target.value)
                            }
                        >
                            <option value="">Todas las cuentas</option>
                            {accountOptions.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </div>

                {movements.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border bg-card p-8 text-center">
                        <p className="font-medium">
                            No hay movimientos en {month.label}.
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filters.account_id === null
                                ? 'Registra tu primer gasto, ingreso o transferencia.'
                                : 'Prueba con otra cuenta u otro mes.'}
                        </p>
                        <Button
                            type="button"
                            className="mt-4 min-h-11"
                            onClick={openNew}
                        >
                            <Plus aria-hidden="true" />
                            Nuevo movimiento
                        </Button>
                    </div>
                ) : (
                    <>
                        {/* Desktop: table. */}
                        <div className="hidden overflow-x-auto rounded-xl border border-border bg-card md:block">
                            <table className="w-full text-sm">
                                <caption className="sr-only">
                                    Movimientos de {month.label}
                                </caption>
                                <thead className="border-b border-border text-left text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-medium"
                                        >
                                            Fecha
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-medium"
                                        >
                                            Tipo
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-medium"
                                        >
                                            Categoría / nota
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-medium"
                                        >
                                            Cuenta
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-medium"
                                        >
                                            Naturaleza
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right font-medium"
                                        >
                                            Monto (USD)
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right font-medium"
                                        >
                                            <span className="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.map((movement) => (
                                        <tr
                                            key={movement.id}
                                            data-movement-id={movement.id}
                                            tabIndex={-1}
                                            className={cn(
                                                'border-b border-border last:border-0',
                                                ROW_FOCUS,
                                            )}
                                        >
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {movement.date_label}
                                            </td>
                                            <td className="px-4 py-3">
                                                <KindLabel
                                                    movement={movement}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <Description
                                                    movement={movement}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                {movement.account_label}
                                            </td>
                                            <td className="px-4 py-3">
                                                {movement.nature_label ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <Amount movement={movement} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <RowActions
                                                    movement={movement}
                                                    onEdit={() =>
                                                        openEdit(movement)
                                                    }
                                                    onDelete={() =>
                                                        setDeleting(movement)
                                                    }
                                                    onRefund={() =>
                                                        movement.refund &&
                                                        openRefund(
                                                            movement.refund,
                                                        )
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Mobile: stacked rows. */}
                        <ul
                            aria-label={`Movimientos de ${month.label}`}
                            className="grid gap-3 md:hidden"
                        >
                            {movements.map((movement) => (
                                <li
                                    key={movement.id}
                                    data-movement-id={movement.id}
                                    tabIndex={-1}
                                    className={cn(
                                        'rounded-xl border border-border bg-card p-4',
                                        ROW_FOCUS,
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <Description movement={movement} />
                                        <Amount movement={movement} />
                                    </div>
                                    <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                                        <dt className="text-muted-foreground">
                                            Tipo
                                        </dt>
                                        <dd>
                                            <KindLabel movement={movement} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Fecha
                                        </dt>
                                        <dd>{movement.date_label}</dd>
                                        <dt className="text-muted-foreground">
                                            Cuenta
                                        </dt>
                                        <dd>{movement.account_label}</dd>
                                        {movement.nature_label && (
                                            <>
                                                <dt className="text-muted-foreground">
                                                    Naturaleza
                                                </dt>
                                                <dd>{movement.nature_label}</dd>
                                            </>
                                        )}
                                    </dl>
                                    <div className="mt-3">
                                        <RowActions
                                            movement={movement}
                                            onEdit={() => openEdit(movement)}
                                            onDelete={() =>
                                                setDeleting(movement)
                                            }
                                            onRefund={() =>
                                                movement.refund &&
                                                openRefund(movement.refund)
                                            }
                                        />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>

            {deleting && (
                <DeleteMovementDialog
                    key={deleting.id}
                    movement={deleting}
                    onOpenChange={(open) => !open && setDeleting(null)}
                    returnFocusTo={headingRef}
                />
            )}
        </>
    );
}

MovementsIndex.layout = { title: 'Movimientos', showNewMovement: true };
