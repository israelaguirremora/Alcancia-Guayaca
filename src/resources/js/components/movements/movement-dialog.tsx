import { useForm, usePage } from '@inertiajs/react';
import type {
    FormEvent,
    KeyboardEvent as ReactKeyboardEvent,
    ReactNode,
    RefObject,
} from 'react';
import {
    createContext,
    useCallback,
    useContext,
    useMemo,
    useRef,
    useState,
} from 'react';
import {
    AMOUNT_HINT,
    describedBy,
    FEE_HINT,
    Field,
    FieldError,
    FieldPair,
    FormError,
    formErrors,
    NativeSelect,
    PAIRED_FIELD,
} from '@/components/finance/form-fields';
import { NumericInput } from '@/components/finance/numeric-input';
import { AccountCombobox } from '@/components/movements/account-combobox';
import { RefundForm } from '@/components/movements/refund-form';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';
import { store, update } from '@/routes/movements';
import { pay as payOccurrence } from '@/routes/scheduled/occurrences';
import type {
    MovementEditValues,
    MovementFormData,
    MovementKind,
    MovementRow,
    OccurrencePay,
    OccurrenceRef,
    RefundExpense,
} from '@/types/finance';

type Mode =
    | { kind: 'new' }
    | { kind: 'edit'; row: MovementRow }
    | { kind: 'pay'; occurrence: OccurrenceRef; pay: OccurrencePay }
    | { kind: 'refund'; expense: RefundExpense };

type MovementDialogApi = {
    openNew: () => void;
    openEdit: (row: MovementRow) => void;
    /** "Pay an occurrence" mode: type fixed by the template, prefilled values. */
    openPay: (occurrence: OccurrenceRef, pay: OccurrencePay) => void;
    /** "Reembolso" tab with the expense preselected (row button). */
    openRefund: (expense: RefundExpense) => void;
};

const MovementDialogContext = createContext<MovementDialogApi | null>(null);

/** Opens the global "Nuevo movimiento" modal (new, edit or pay an occurrence). */
export function useMovementDialog(): MovementDialogApi {
    const api = useContext(MovementDialogContext);

    if (!api) {
        throw new Error(
            'useMovementDialog must be used inside MovementDialogProvider.',
        );
    }

    return api;
}

/**
 * Hosts the movement modal once for the whole authenticated layout. Form data
 * (accounts, categories, today's date) comes from the shared prop movementForm.
 */
export function MovementDialogProvider({ children }: { children: ReactNode }) {
    const formData = usePage().props.movementForm;
    const [open, setOpen] = useState(false);
    const [mode, setMode] = useState<Mode>({ kind: 'new' });
    // A new key per opening resets the form state.
    const [session, setSession] = useState(0);

    const openNew = useCallback(() => {
        setMode({ kind: 'new' });
        setSession((value) => value + 1);
        setOpen(true);
    }, []);

    const openEdit = useCallback((row: MovementRow) => {
        setMode({ kind: 'edit', row });
        setSession((value) => value + 1);
        setOpen(true);
    }, []);

    const openPay = useCallback(
        (occurrence: OccurrenceRef, pay: OccurrencePay) => {
            setMode({ kind: 'pay', occurrence, pay });
            setSession((value) => value + 1);
            setOpen(true);
        },
        [],
    );

    const openRefund = useCallback((expense: RefundExpense) => {
        setMode({ kind: 'refund', expense });
        setSession((value) => value + 1);
        setOpen(true);
    }, []);

    const api = useMemo(
        () => ({ openNew, openEdit, openPay, openRefund }),
        [openNew, openEdit, openPay, openRefund],
    );

    return (
        <MovementDialogContext.Provider value={api}>
            {children}
            {formData && (
                <MovementDialog
                    key={session}
                    open={open}
                    onOpenChange={setOpen}
                    mode={mode}
                    data={formData}
                />
            )}
        </MovementDialogContext.Provider>
    );
}

const TYPES: { value: MovementKind; label: string }[] = [
    { value: 'expense', label: 'Gasto' },
    { value: 'income', label: 'Ingreso' },
    { value: 'transfer', label: 'Transferencia' },
    { value: 'refund', label: 'Reembolso' },
];

/**
 * Centered dialog on desktop, bottom sheet on mobile (both Radix dialogs:
 * focus trap, Esc and focus return). Initial focus goes to the first field
 * of the tab: the amount, or the expense of a refund (the first choice when
 * editing a refund, whose expense is fixed).
 */
function MovementDialog({
    open,
    onOpenChange,
    mode,
    data,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: Mode;
    data: MovementFormData;
}) {
    const isMobile = useIsMobile();
    const amountRef = useRef<HTMLInputElement>(null);
    const refundFirstRef = useRef<HTMLInputElement>(null);
    const editingRefund = mode.kind === 'edit' && mode.row.kind === 'refund';
    const title =
        mode.kind === 'pay'
            ? mode.pay.title
            : editingRefund
              ? 'Editar reembolso'
              : mode.kind === 'edit'
                ? 'Editar movimiento'
                : 'Nuevo movimiento';
    const description =
        mode.kind === 'pay'
            ? 'Registra el movimiento de este pago programado. El tipo lo fija la plantilla.'
            : editingRefund
              ? 'Corrige el monto, la cuenta, la fecha o la nota del reembolso.'
              : mode.kind === 'edit'
                ? 'Corrige los datos del movimiento.'
                : 'Registra un gasto, un ingreso, una transferencia o un reembolso.';

    // Only one form is mounted: whichever first field exists gets the focus.
    const focusAmount = (event: Event) => {
        event.preventDefault();
        (refundFirstRef.current ?? amountRef.current)?.focus();
    };

    // While an account list is open, Esc only closes that list.
    const onEscape = (event: KeyboardEvent) => {
        if (
            (event.target as HTMLElement | null)?.closest?.(
                '[data-combobox-open="true"]',
            )
        ) {
            event.preventDefault();
        }
    };

    const form = (
        <MovementForm
            mode={mode}
            data={data}
            amountRef={amountRef}
            refundFirstRef={refundFirstRef}
            onDone={() => onOpenChange(false)}
        />
    );

    if (isMobile) {
        return (
            <Sheet open={open} onOpenChange={onOpenChange}>
                <SheetContent
                    side="bottom"
                    onOpenAutoFocus={focusAmount}
                    onEscapeKeyDown={onEscape}
                    className="max-h-[92svh] gap-0 overflow-y-auto rounded-t-xl"
                >
                    <SheetHeader>
                        <SheetTitle>{title}</SheetTitle>
                        <SheetDescription>{description}</SheetDescription>
                    </SheetHeader>
                    <div className="px-4 pb-4">{form}</div>
                </SheetContent>
            </Sheet>
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={focusAmount}
                onEscapeKeyDown={onEscape}
                className="max-h-[90svh] overflow-y-auto sm:max-w-[40rem]"
            >
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                {form}
            </DialogContent>
        </Dialog>
    );
}

type Values = MovementEditValues;

const FIELD_IDS: Record<string, string> = {
    amount: 'movement-amount',
    account_id: 'movement-account',
    from_account_id: 'movement-from',
    to_account_id: 'movement-to',
    category_id: 'movement-category',
    nature: 'movement-nature-first',
    fee: 'movement-fee',
    occurred_on: 'movement-date',
    note: 'movement-note',
};

/** Whether a typed amount has a non-zero digit (no parsing: the server validates). */
function hasValue(amount: string): boolean {
    return /[1-9]/.test(amount);
}

function MovementForm({
    mode,
    data,
    amountRef,
    refundFirstRef,
    onDone,
}: {
    mode: Mode;
    data: MovementFormData;
    amountRef: RefObject<HTMLInputElement | null>;
    refundFirstRef: RefObject<HTMLInputElement | null>;
    onDone: () => void;
}) {
    const editing = mode.kind === 'edit' ? mode.row : null;
    const paying = mode.kind === 'pay' ? mode : null;
    const form = useForm<Values>(
        editing
            ? { ...editing.edit }
            : paying
              ? { ...paying.pay.values }
              : {
                    type: mode.kind === 'refund' ? 'refund' : 'expense',
                    amount: '',
                    occurred_on: data.today,
                    note: '',
                    account_id: null,
                    from_account_id: null,
                    to_account_id: null,
                    category_id: null,
                    nature: null,
                    fee: '',
                },
    );
    const errors = formErrors(form.errors);
    const type = form.data.type;
    const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const [otherAmount, setOtherAmount] = useState(false);
    const [amountStatus, setAmountStatus] = useState('');

    const nonCards = data.accounts.filter((account) => !account.is_credit_card);
    // Paying a contribution: only active investment accounts (the server
    // rejects any other).
    const allowedTo = paying?.pay.to_account_ids ?? null;
    const toOptions =
        allowedTo === null
            ? data.accounts
            : data.accounts.filter((account) => allowedTo.includes(account.id));
    const fallback = (id: number | null) =>
        editing?.accounts.find((account) => account.id === id);
    const accountName = (id: number | null) =>
        (data.accounts.find((account) => account.id === id) ?? fallback(id))
            ?.name;

    // Transfer fee: transfers, paying an occurrence (expense or contribution)
    // and editing an expense that paid one or has a fee. Never plain
    // expenses, incomes or refunds.
    const feeEnabled =
        type === 'transfer' ||
        (type === 'expense' &&
            (paying !== null || (editing?.fee_editable ?? false)));

    const changeType = (next: MovementKind) => {
        // Paying an occurrence: the template kind fixes the type.
        if (paying) {
            return;
        }

        form.setData((values) => {
            const current = data.accounts.find(
                (account) => account.id === values.account_id,
            );

            return {
                ...values,
                type: next,
                // An income never goes to a card; categories depend on the type.
                account_id:
                    next === 'income' && current?.is_credit_card
                        ? null
                        : values.account_id,
                category_id: null,
                nature: next === 'expense' ? values.nature : null,
            };
        });
        form.clearErrors();
    };

    const onTabKeyDown = (
        event: ReactKeyboardEvent<HTMLButtonElement>,
        index: number,
    ) => {
        const keys: Record<string, number> = {
            ArrowRight: (index + 1) % TYPES.length,
            ArrowLeft: (index - 1 + TYPES.length) % TYPES.length,
            Home: 0,
            End: TYPES.length - 1,
        };

        if (paying || !(event.key in keys)) {
            return;
        }

        event.preventDefault();
        const next = TYPES[keys[event.key]];
        changeType(next.value);
        tabRefs.current[next.value]?.focus();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((values) => ({
            ...(values.type === 'transfer'
                ? {
                      type: values.type,
                      amount: values.amount,
                      from_account_id: values.from_account_id,
                      to_account_id: values.to_account_id,
                      occurred_on: values.occurred_on,
                      note: values.note,
                  }
                : {
                      type: values.type,
                      amount: values.amount,
                      account_id: values.account_id,
                      category_id: values.category_id,
                      nature: values.type === 'expense' ? values.nature : null,
                      occurred_on: values.occurred_on,
                      note: values.note,
                  }),
            // Only where the field is shown; the server rejects it elsewhere.
            ...(feeEnabled ? { fee: values.fee } : {}),
        }));

        const options = {
            preserveScroll: true,
            // Own error bag: the page behind keeps its own errors.
            errorBag: 'movement',
            onSuccess: () => onDone(),
            onError: (received: Record<string, string>) => {
                const first = Object.keys(FIELD_IDS).find(
                    (key) => received[key],
                );

                if (first) {
                    document.getElementById(FIELD_IDS[first])?.focus();
                }
            },
        };

        if (editing) {
            form.put(update.url(editing.id), options);
        } else if (paying) {
            form.post(
                payOccurrence.url({
                    template: paying.occurrence.template_id,
                    period: paying.occurrence.period,
                }),
                options,
            );
        } else {
            form.post(store.url(), options);
        }
    };

    const categories =
        type === 'expense' || type === 'income' ? data.categories[type] : [];
    const categoryInTree =
        form.data.category_id === null ||
        categories.some(
            (root) =>
                root.id === form.data.category_id ||
                root.children.some(
                    (child) => child.id === form.data.category_id,
                ),
        );
    const typeLabel =
        TYPES.find((option) => option.value === type)?.label ?? '';

    // Paying a fixed amount: read-only (still submitted) until the user says
    // they paid another amount; going back restores the expected amount.
    const fixedAmount = paying?.pay.is_fixed ? paying.pay.values.amount : null;
    const amountLocked = fixedAmount !== null && !otherAmount;

    const toggleOtherAmount = () => {
        if (fixedAmount === null) {
            return;
        }

        if (otherAmount) {
            setOtherAmount(false);
            form.setData('amount', fixedAmount);
            setAmountStatus(`Se restauró el monto fijo: ${fixedAmount}.`);

            return;
        }

        setOtherAmount(true);
        setAmountStatus('Monto desbloqueado: escribe el monto que pagaste.');
        amountRef.current?.focus();
    };

    const amountField = (
        <Field
            id="movement-amount"
            className={feeEnabled ? PAIRED_FIELD : undefined}
            label="Monto (USD)"
            error={errors.amount}
            hint={
                fixedAmount !== null
                    ? `${paying?.pay.amount_hint} Monto fijo. Si pagaste otro monto (multa, recargo, descuento), usa «Pagué otro monto». ${AMOUNT_HINT}`
                    : paying
                      ? `${paying.pay.amount_hint} ${AMOUNT_HINT}`
                      : AMOUNT_HINT
            }
        >
            <NumericInput
                ref={amountRef}
                id="movement-amount"
                kind="money"
                placeholder="0.00"
                className="h-11 read-only:bg-muted md:h-10"
                readOnly={amountLocked}
                value={form.data.amount}
                onValueChange={(value) => form.setData('amount', value)}
                {...describedBy('movement-amount', errors.amount, true)}
            />
        </Field>
    );

    const fields = (
        <>
            <FormError message={errors.form} />

            {feeEnabled ? (
                <FieldPair>
                    {amountField}
                    <FeeField
                        value={form.data.fee}
                        error={errors.fee}
                        onChange={(value) => form.setData('fee', value)}
                    />
                </FieldPair>
            ) : (
                amountField
            )}

            {fixedAmount !== null && (
                <div className="grid gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 justify-self-start md:min-h-9"
                        aria-controls="movement-amount"
                        onClick={toggleOtherAmount}
                    >
                        {otherAmount
                            ? 'Volver al monto fijo'
                            : 'Pagué otro monto'}
                    </Button>
                    <p aria-live="polite" className="sr-only">
                        {amountStatus}
                    </p>
                </div>
            )}

            {feeEnabled && (
                <FeeSummary
                    summary={feeSummary({
                        amount: form.data.amount,
                        fee: form.data.fee,
                        source:
                            accountName(
                                type === 'transfer'
                                    ? form.data.from_account_id
                                    : form.data.account_id,
                            ) ?? null,
                        destination:
                            type === 'transfer'
                                ? (accountName(form.data.to_account_id) ?? null)
                                : undefined,
                    })}
                />
            )}

            {type === 'transfer' ? (
                <>
                    <AccountCombobox
                        id="movement-from"
                        label="Desde"
                        options={nonCards}
                        value={form.data.from_account_id}
                        selected={fallback(form.data.from_account_id)}
                        onChange={(id) => form.setData('from_account_id', id)}
                        error={errors.from_account_id}
                    />
                    <AccountCombobox
                        id="movement-to"
                        label="Hacia"
                        options={toOptions}
                        value={form.data.to_account_id}
                        selected={fallback(form.data.to_account_id)}
                        onChange={(id) => form.setData('to_account_id', id)}
                        error={errors.to_account_id}
                    />
                    {!paying && (
                        <p className="text-sm text-muted-foreground">
                            Para pagar una tarjeta, elige la tarjeta en «Hacia».
                            No cuenta como gasto.
                        </p>
                    )}
                </>
            ) : (
                <AccountCombobox
                    id="movement-account"
                    label={type === 'income' ? 'Depositado en' : 'Pagado con'}
                    options={type === 'income' ? nonCards : data.accounts}
                    value={form.data.account_id}
                    selected={fallback(form.data.account_id)}
                    onChange={(id) => form.setData('account_id', id)}
                    error={errors.account_id}
                />
            )}

            {type !== 'transfer' && (
                <Field
                    id="movement-category"
                    label="Categoría (opcional)"
                    error={errors.category_id}
                >
                    <NativeSelect
                        id="movement-category"
                        className="h-11 md:h-10"
                        value={form.data.category_id ?? ''}
                        onChange={(event) =>
                            form.setData(
                                'category_id',
                                event.target.value === ''
                                    ? null
                                    : Number(event.target.value),
                            )
                        }
                        {...describedBy(
                            'movement-category',
                            errors.category_id,
                        )}
                    >
                        <option value="">Sin categoría</option>
                        {!categoryInTree && editing && (
                            <option value={form.data.category_id ?? ''}>
                                {editing.category_label} (archivada)
                            </option>
                        )}
                        {categories.map((root) => (
                            <optgroup key={root.id} label={root.name}>
                                <option value={root.id}>{root.name}</option>
                                {root.children.map((child) => (
                                    <option key={child.id} value={child.id}>
                                        {root.name} › {child.name}
                                    </option>
                                ))}
                            </optgroup>
                        ))}
                    </NativeSelect>
                </Field>
            )}

            {type === 'expense' && (
                <fieldset
                    className="grid gap-1.5"
                    aria-describedby={
                        errors.nature ? 'movement-nature-error' : undefined
                    }
                >
                    <legend className="mb-1.5 text-sm leading-none font-medium">
                        Naturaleza
                    </legend>
                    <div className="grid gap-2 sm:grid-cols-3">
                        {data.natures.map((nature, index) => (
                            <label
                                key={nature.value}
                                className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-input bg-card px-3 text-sm has-checked:border-ring has-checked:bg-accent has-focus-visible:ring-2 has-focus-visible:ring-ring"
                            >
                                <input
                                    id={
                                        index === 0
                                            ? 'movement-nature-first'
                                            : undefined
                                    }
                                    type="radio"
                                    name="movement-nature"
                                    value={nature.value}
                                    checked={form.data.nature === nature.value}
                                    onChange={() =>
                                        form.setData('nature', nature.value)
                                    }
                                    aria-invalid={
                                        errors.nature ? true : undefined
                                    }
                                    className="size-4 accent-primary outline-none"
                                />
                                {nature.label}
                            </label>
                        ))}
                    </div>
                    <FieldError
                        id="movement-nature-error"
                        message={errors.nature}
                    />
                </fieldset>
            )}

            <Field id="movement-date" label="Fecha" error={errors.occurred_on}>
                <Input
                    id="movement-date"
                    type="date"
                    max={data.today}
                    className="h-11 md:h-10"
                    value={form.data.occurred_on}
                    onChange={(event) =>
                        form.setData('occurred_on', event.target.value)
                    }
                    {...describedBy('movement-date', errors.occurred_on)}
                />
            </Field>

            <Field
                id="movement-note"
                label="Nota (opcional)"
                error={errors.note}
            >
                <Input
                    id="movement-note"
                    className="h-11 md:h-10"
                    maxLength={500}
                    autoComplete="off"
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                    {...describedBy('movement-note', errors.note)}
                />
            </Field>
        </>
    );

    // Four tabs: two rows of two on narrow screens, one row from sm.
    const tablist = (
        <div
            role="tablist"
            aria-label="Tipo de movimiento"
            className="grid grid-cols-2 gap-1 rounded-xl border border-border bg-card p-1 sm:grid-cols-4"
        >
            {TYPES.map((option, index) => {
                const selected = option.value === type;
                // Paying an occurrence: only the template's type is usable.
                const locked = paying !== null && !selected;

                return (
                    <button
                        key={option.value}
                        ref={(element) => {
                            tabRefs.current[option.value] = element;
                        }}
                        type="button"
                        role="tab"
                        id={`movement-tab-${option.value}`}
                        aria-selected={selected}
                        aria-controls="movement-panel"
                        aria-disabled={locked || undefined}
                        disabled={locked}
                        tabIndex={selected ? 0 : -1}
                        onClick={() => changeType(option.value)}
                        onKeyDown={(event) => onTabKeyDown(event, index)}
                        className={cn(
                            'min-h-11 rounded-lg px-2 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors',
                            selected
                                ? 'bg-accent text-accent-foreground'
                                : locked
                                  ? 'cursor-not-allowed text-muted-foreground opacity-60'
                                  : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );

    // A refund has its own form: new (with the tabs) or edited (expense fixed).
    if (editing?.kind === 'refund') {
        return (
            <RefundForm
                mode={{ kind: 'edit', row: editing }}
                data={data}
                firstFieldRef={refundFirstRef}
                onDone={onDone}
            />
        );
    }

    if (type === 'refund') {
        return (
            <RefundForm
                mode={{
                    kind: 'new',
                    expense: mode.kind === 'refund' ? mode.expense : null,
                }}
                data={data}
                tabs={tablist}
                firstFieldRef={refundFirstRef}
                onDone={onDone}
            />
        );
    }

    return (
        <form onSubmit={submit} className="grid gap-4" noValidate>
            {editing ? (
                <p className="rounded-lg border border-border bg-muted px-3 py-2 text-sm">
                    <strong>Tipo: {typeLabel}.</strong> El tipo no se cambia al
                    editar; para cambiarlo, da de baja este movimiento y
                    registra otro.
                </p>
            ) : (
                tablist
            )}

            {editing ? (
                fields
            ) : (
                <div
                    role="tabpanel"
                    id="movement-panel"
                    aria-labelledby={`movement-tab-${type}`}
                    className="grid gap-4"
                >
                    {fields}
                </div>
            )}

            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={onDone}
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={form.processing}
                >
                    {editing
                        ? 'Guardar cambios'
                        : paying
                          ? 'Registrar pago'
                          : 'Guardar'}
                </Button>
            </div>
        </form>
    );
}

/**
 * Live summary of a payment with a fee. It repeats the typed amounts as they
 * are (the frontend never adds or formats money): the server stores the fee
 * as its own expense and Movimientos shows both rows after saving.
 */
function feeSummary({
    amount,
    fee,
    source,
    destination,
}: {
    amount: string;
    fee: string;
    source: string | null;
    /** undefined: the movement has no destination account (an expense). */
    destination?: string | null;
}): string | null {
    if (!hasValue(fee) || !hasValue(amount)) {
        return null;
    }

    const from = source ?? 'la cuenta de origen';
    const leaves = `Saldrán de ${from}: ${amount} + ${fee} de comisión.`;

    if (destination === undefined) {
        return `${leaves} La comisión se registra como un gasto aparte en «Comisiones bancarias».`;
    }

    return `${leaves} Llegarán a ${destination ?? 'la cuenta de destino'}: ${amount}.`;
}

/** Optional fixed transfer fee, with the same money input as the amount. */
function FeeField({
    value,
    error,
    onChange,
}: {
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field
            id="movement-fee"
            className={PAIRED_FIELD}
            label="Comisión de transferencia (opcional)"
            error={error}
            hint={FEE_HINT}
        >
            <NumericInput
                id="movement-fee"
                kind="money"
                placeholder="0.00"
                className="h-11 md:h-10"
                value={value}
                onValueChange={onChange}
                {...describedBy('movement-fee', error, true)}
            />
        </Field>
    );
}

/** Live summary of amount + fee, full width below the amount/fee row. */
function FeeSummary({ summary }: { summary: string | null }) {
    return (
        <p
            aria-live="polite"
            className={cn(
                'text-sm',
                summary
                    ? 'rounded-lg border border-border bg-muted px-3 py-2'
                    : 'sr-only',
            )}
        >
            {summary ?? ''}
        </p>
    );
}
