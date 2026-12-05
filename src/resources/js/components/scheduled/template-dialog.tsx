import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode, RefObject } from 'react';
import { useRef } from 'react';
import {
    AMOUNT_HINT,
    describedBy,
    Field,
    FieldError,
    FormError,
    formErrors,
    NativeSelect,
} from '@/components/finance/form-fields';
import { NumericInput } from '@/components/finance/numeric-input';
import { AccountCombobox } from '@/components/movements/account-combobox';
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
import { store, update } from '@/routes/scheduled/templates';
import type {
    PaymentKindValue,
    ScheduledOptions,
    TemplateFormValues,
} from '@/types/finance';

/** Create (empty or duplicated) or edit an existing template. */
export type TemplateDialogMode =
    | { kind: 'new'; values?: TemplateFormValues }
    | { kind: 'edit'; id: number; values: TemplateFormValues };

const KINDS: { value: PaymentKindValue; label: string }[] = [
    { value: 'expense', label: 'Gasto' },
    { value: 'income', label: 'Ingreso' },
    { value: 'contribution', label: 'Aporte a ahorro o inversión' },
];

const RECURRENCES: {
    value: TemplateFormValues['recurrence'];
    label: string;
}[] = [
    { value: 'monthly', label: 'Mensual' },
    { value: 'yearly', label: 'Anual' },
    { value: 'once', label: 'Pago único' },
];

const UNITS: { value: TemplateFormValues['duration_unit']; label: string }[] = [
    { value: 'days', label: 'Día(s)' },
    { value: 'months', label: 'Mes(es)' },
    { value: 'years', label: 'Año(s)' },
];

const LOCKED_HINT_ID = 'template-locked-hint';

/** Focus targets of the first field with a server error, in field order. */
const FIELD_IDS: Record<string, string> = {
    name: 'template-name',
    kind: 'template-kind-expense',
    recurrence: 'template-recurrence-monthly',
    starts_month: 'template-start-month',
    duration_mode: 'template-duration-permanent',
    duration_value: 'template-duration-value',
    duration_unit: 'template-duration-unit',
    amount_mode: 'template-amount-fixed',
    amount_min: 'template-amount-min',
    amount_max: 'template-amount-max',
    day_from: 'template-day-from',
    day_to: 'template-day-to',
    account_id: 'template-account',
    category_id: 'template-category',
    nature: 'template-nature',
    alert_days_before: 'template-alert-days',
    fee_amount: 'template-fee',
};

function emptyValues(currentMonth: string): TemplateFormValues {
    return {
        name: '',
        kind: 'expense',
        recurrence: 'monthly',
        starts_month: currentMonth,
        duration_mode: 'permanent',
        duration_value: '',
        duration_unit: 'months',
        amount_mode: 'fixed',
        amount_min: '',
        amount_max: '',
        day_from: '',
        day_to: '',
        account_id: null,
        category_id: null,
        nature: null,
        alert_days_before: '3',
        fee_amount: '',
    };
}

/**
 * Same shell as the movement modal: centered dialog on desktop, bottom sheet
 * on mobile (Radix: focus trap, Esc, focus return). Initial focus: name.
 */
export function TemplateDialog({
    open,
    onOpenChange,
    mode,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: TemplateDialogMode;
    options: ScheduledOptions;
}) {
    const isMobile = useIsMobile();
    const nameRef = useRef<HTMLInputElement>(null);
    const title = mode.kind === 'edit' ? 'Editar plantilla' : 'Nueva plantilla';
    const description =
        mode.kind === 'edit'
            ? 'Los cambios rigen desde este mes; los meses anteriores conservan sus valores.'
            : 'Define qué esperas, cada cuánto, por cuánto tiempo y por cuánto dinero.';

    const focusName = (event: Event) => {
        event.preventDefault();
        nameRef.current?.focus();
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
        <TemplateForm
            mode={mode}
            options={options}
            nameRef={nameRef}
            onDone={() => onOpenChange(false)}
        />
    );

    if (isMobile) {
        return (
            <Sheet open={open} onOpenChange={onOpenChange}>
                <SheetContent
                    side="bottom"
                    onOpenAutoFocus={focusName}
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
                onOpenAutoFocus={focusName}
                onEscapeKeyDown={onEscape}
                className="max-h-[90svh] overflow-y-auto sm:max-w-xl"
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

/**
 * Group of native radios with a legend; the error is linked to the
 * fieldset with aria-describedby. 44px targets.
 */
function RadioGroup<T extends string>({
    name,
    legend,
    options,
    value,
    onChange,
    error,
    disabled,
    describedById,
    columns = 3,
    children,
}: {
    name: string;
    legend: string;
    options: { value: T; label: string }[];
    value: T;
    onChange: (value: T) => void;
    error?: string;
    disabled?: boolean;
    describedById?: string;
    columns?: 2 | 3;
    children?: ReactNode;
}) {
    const errorId = `template-${name}-error`;
    const described = [disabled ? describedById : null, error ? errorId : null]
        .filter(Boolean)
        .join(' ');

    return (
        <fieldset
            className="grid gap-1.5"
            aria-describedby={described || undefined}
            disabled={disabled}
        >
            <legend className="mb-1.5 text-sm leading-none font-medium">
                {legend}
            </legend>
            <div
                className={
                    columns === 3
                        ? 'grid gap-2 sm:grid-cols-3'
                        : 'grid gap-2 sm:grid-cols-2'
                }
            >
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-input bg-card px-3 text-sm has-checked:border-ring has-checked:bg-accent has-focus-visible:ring-2 has-focus-visible:ring-ring has-disabled:cursor-not-allowed has-disabled:opacity-70"
                    >
                        <input
                            id={`template-${name}-${option.value}`}
                            type="radio"
                            name={`template-${name}`}
                            value={option.value}
                            checked={value === option.value}
                            onChange={() => onChange(option.value)}
                            aria-invalid={error ? true : undefined}
                            className="size-4 shrink-0 accent-primary outline-none"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            {children}
            <FieldError id={errorId} message={error} />
        </fieldset>
    );
}

const MONTHS = [
    'Enero',
    'Febrero',
    'Marzo',
    'Abril',
    'Mayo',
    'Junio',
    'Julio',
    'Agosto',
    'Septiembre',
    'Octubre',
    'Noviembre',
    'Diciembre',
];

/** Years offered after the current one. */
const YEARS_AHEAD = 5;

/**
 * First month of the series as two native selects (month and year). The
 * value sent to the server keeps its contract: starts_month = "YYYY-MM".
 * "Today" comes from the server (currentMonth, FinanceClock). Months before
 * the current one are disabled in the current year; when editing, both
 * selects are disabled and show the stored value even if it is past.
 */
function StartDateFields({
    value,
    currentMonth,
    editing,
    error,
    onChange,
}: {
    value: string;
    currentMonth: string;
    editing: boolean;
    error?: string;
    onChange: (value: string) => void;
}) {
    const [currentYear, currentMonthNumber] = currentMonth
        .split('-')
        .map(Number);
    const [year, month] = value.split('-').map(Number);
    const years = Array.from(
        { length: YEARS_AHEAD + 1 },
        (_, index) => currentYear + index,
    );

    // When editing, the stored year is always offered (even a past one).
    if (!years.includes(year)) {
        years.push(year);
        years.sort((a, b) => a - b);
    }

    const compose = (nextYear: number, nextMonth: number) =>
        `${nextYear}-${String(nextMonth).padStart(2, '0')}`;

    const changeYear = (nextYear: number) => {
        // A past month in the current year jumps to the current month.
        const nextMonth =
            nextYear === currentYear && month < currentMonthNumber
                ? currentMonthNumber
                : month;
        onChange(compose(nextYear, nextMonth));
    };

    const helpId = 'template-start-help';
    const errorId = 'template-start-error';
    const described = [
        helpId,
        editing ? LOCKED_HINT_ID : null,
        error ? errorId : null,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <fieldset className="grid gap-1.5" aria-describedby={described}>
            <legend className="mb-1.5 text-sm leading-none font-medium">
                Fecha de inicio de este pago programado
            </legend>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="template-start-month" label="Mes">
                    <NativeSelect
                        id="template-start-month"
                        className="h-11 md:h-10"
                        disabled={editing}
                        value={month}
                        onChange={(event) =>
                            onChange(compose(year, Number(event.target.value)))
                        }
                        aria-invalid={error ? true : undefined}
                        aria-describedby={described}
                    >
                        {MONTHS.map((name, index) => (
                            <option
                                key={name}
                                value={index + 1}
                                disabled={
                                    !editing &&
                                    year === currentYear &&
                                    index + 1 < currentMonthNumber
                                }
                            >
                                {name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field id="template-start-year" label="Año">
                    <NativeSelect
                        id="template-start-year"
                        className="h-11 md:h-10"
                        disabled={editing}
                        value={year}
                        onChange={(event) =>
                            changeYear(Number(event.target.value))
                        }
                        aria-invalid={error ? true : undefined}
                        aria-describedby={described}
                    >
                        {years.map((option) => (
                            <option key={option} value={option}>
                                {option}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <p id={helpId} className="text-sm text-muted-foreground">
                Es el primer mes en que se genera este pago. Empieza en{' '}
                {MONTHS[month - 1]} de {year} y sigue según la frecuencia y la
                duración.
            </p>
            <FieldError id={errorId} message={error} />
        </fieldset>
    );
}

function TemplateForm({
    mode,
    options,
    nameRef,
    onDone,
}: {
    mode: TemplateDialogMode;
    options: ScheduledOptions;
    nameRef: RefObject<HTMLInputElement | null>;
    onDone: () => void;
}) {
    const movementForm = usePage().props.movementForm;
    const editing = mode.kind === 'edit';
    const form = useForm<TemplateFormValues>(
        mode.values ?? emptyValues(options.current_month),
    );
    const errors = formErrors(form.errors);
    const data = form.data;
    const isIncome = data.kind === 'income';
    const isContribution = data.kind === 'contribution';
    const isOnce = data.recurrence === 'once';
    const daysDescribedBy = [
        'template-days-hint',
        errors.day_from || errors.day_to ? 'template-days-error' : null,
    ]
        .filter(Boolean)
        .join(' ');

    const accounts = movementForm?.accounts ?? [];
    const prefillAccounts = isIncome
        ? accounts.filter((account) => !account.is_credit_card)
        : accounts;
    const categories =
        data.kind === 'contribution' || !movementForm
            ? []
            : movementForm.categories[data.kind];

    const changeKind = (kind: PaymentKindValue) => {
        form.setData((values) => ({
            ...values,
            kind,
            // Account, category and nature depend on the kind.
            account_id: null,
            category_id: null,
            nature: kind === 'expense' ? values.nature : null,
            day_from: kind === 'income' ? values.day_from : values.day_to,
        }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((values) => ({
            ...values,
            // Expenses and contributions have a single due day.
            day_from:
                values.kind === 'income' ? values.day_from : values.day_to,
            duration_mode:
                values.recurrence === 'once'
                    ? 'permanent'
                    : values.duration_mode,
            amount_max: values.amount_mode === 'range' ? values.amount_max : '',
            category_id:
                values.kind === 'contribution' ? null : values.category_id,
            nature: values.kind === 'expense' ? values.nature : null,
            // Incomes have no transfer fee.
            fee_amount: values.kind === 'income' ? '' : values.fee_amount,
        }));

        const submitOptions = {
            preserveScroll: true,
            // Own error bag: the page behind keeps its own errors.
            errorBag: 'template',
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

        if (mode.kind === 'edit') {
            form.put(update.url(mode.id), submitOptions);
        } else {
            form.post(store.url(), submitOptions);
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-4" noValidate>
            <FormError message={errors.form} />

            {editing && (
                <p
                    id={LOCKED_HINT_ID}
                    className="rounded-lg border border-border bg-muted px-3 py-2 text-sm"
                >
                    El tipo, la frecuencia y el primer mes no se pueden cambiar
                    después de crear la plantilla. Para cambiarlos, archívala y
                    crea otra.
                </p>
            )}

            {/* 1. Name */}
            <Field id="template-name" label="Nombre" error={errors.name}>
                <Input
                    ref={nameRef}
                    id="template-name"
                    className="h-11 md:h-10"
                    autoComplete="off"
                    maxLength={100}
                    value={data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    {...describedBy('template-name', errors.name)}
                />
            </Field>

            {/* 2. Kind (and the investment account of a contribution) */}
            <RadioGroup
                name="kind"
                legend="¿Qué tipo de pago es?"
                options={KINDS}
                value={data.kind}
                onChange={changeKind}
                error={errors.kind}
                disabled={editing}
                describedById={LOCKED_HINT_ID}
            />
            {isContribution && (
                <AccountCombobox
                    id="template-account"
                    label="Cuenta de inversión (destino)"
                    options={options.investment_accounts}
                    value={data.account_id}
                    onChange={(id) => form.setData('account_id', id)}
                    error={errors.account_id}
                />
            )}

            {/* 3. Recurrence */}
            <RadioGroup
                name="recurrence"
                legend="Frecuencia"
                options={RECURRENCES}
                value={data.recurrence}
                onChange={(value) => form.setData('recurrence', value)}
                error={errors.recurrence}
                disabled={editing}
                describedById={LOCKED_HINT_ID}
            />

            {/* 4. Start date (month and year) */}
            <StartDateFields
                value={data.starts_month}
                currentMonth={options.current_month}
                editing={editing}
                error={errors.starts_month}
                onChange={(value) => form.setData('starts_month', value)}
            />

            {/* 5. Duration (not for a one-time payment) */}
            {!isOnce && (
                <RadioGroup
                    name="duration"
                    legend="Cuánto dura"
                    columns={2}
                    options={[
                        { value: 'permanent', label: 'Permanente' },
                        { value: 'limited', label: 'Por tiempo limitado' },
                    ]}
                    value={data.duration_mode}
                    onChange={(value) => form.setData('duration_mode', value)}
                    error={errors.duration_mode}
                >
                    {data.duration_mode === 'limited' && (
                        <div className="mt-2 grid gap-4 sm:grid-cols-2">
                            <Field
                                id="template-duration-value"
                                label="Duración"
                                error={errors.duration_value}
                            >
                                <NumericInput
                                    id="template-duration-value"
                                    kind="integer"
                                    maxDigits={3}
                                    className="h-11 md:h-10"
                                    value={data.duration_value}
                                    onValueChange={(value) =>
                                        form.setData('duration_value', value)
                                    }
                                    {...describedBy(
                                        'template-duration-value',
                                        errors.duration_value,
                                    )}
                                />
                            </Field>
                            <Field
                                id="template-duration-unit"
                                label="Unidad de tiempo"
                                error={errors.duration_unit}
                            >
                                <NativeSelect
                                    id="template-duration-unit"
                                    className="h-11 md:h-10"
                                    value={data.duration_unit}
                                    onChange={(event) =>
                                        form.setData(
                                            'duration_unit',
                                            event.target
                                                .value as TemplateFormValues['duration_unit'],
                                        )
                                    }
                                    {...describedBy(
                                        'template-duration-unit',
                                        errors.duration_unit,
                                    )}
                                >
                                    {UNITS.map((unit) => (
                                        <option
                                            key={unit.value}
                                            value={unit.value}
                                        >
                                            {unit.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <p className="text-sm text-muted-foreground sm:col-span-2">
                                Se incluyen las fechas que caen antes de que se
                                cumpla ese tiempo desde el primer mes.
                            </p>
                        </div>
                    )}
                </RadioGroup>
            )}

            {/* 6. Amount */}
            <RadioGroup
                name="amount"
                legend="Monto"
                columns={2}
                options={[
                    { value: 'fixed', label: 'Monto fijo' },
                    {
                        value: 'range',
                        label: 'Monto variable (entre un mínimo y un máximo)',
                    },
                ]}
                value={data.amount_mode}
                onChange={(value) => form.setData('amount_mode', value)}
                error={errors.amount_mode}
            >
                <div className="mt-2 grid gap-4 sm:grid-cols-2">
                    <Field
                        id="template-amount-min"
                        label={
                            data.amount_mode === 'range'
                                ? 'Monto mínimo'
                                : 'Monto (USD)'
                        }
                        error={errors.amount_min}
                    >
                        <NumericInput
                            id="template-amount-min"
                            kind="money"
                            placeholder="0.00"
                            className="h-11 md:h-10"
                            value={data.amount_min}
                            onValueChange={(value) =>
                                form.setData('amount_min', value)
                            }
                            aria-invalid={errors.amount_min ? true : undefined}
                            aria-describedby={[
                                'template-amount-hint',
                                errors.amount_min
                                    ? 'template-amount-min-error'
                                    : null,
                            ]
                                .filter(Boolean)
                                .join(' ')}
                        />
                    </Field>
                    {data.amount_mode === 'range' && (
                        <Field
                            id="template-amount-max"
                            label="Monto máximo"
                            error={errors.amount_max}
                        >
                            <NumericInput
                                id="template-amount-max"
                                kind="money"
                                placeholder="0.00"
                                className="h-11 md:h-10"
                                value={data.amount_max}
                                onValueChange={(value) =>
                                    form.setData('amount_max', value)
                                }
                                aria-invalid={
                                    errors.amount_max ? true : undefined
                                }
                                aria-describedby={[
                                    'template-amount-hint',
                                    errors.amount_max
                                        ? 'template-amount-max-error'
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                            />
                        </Field>
                    )}
                </div>
                <p
                    id="template-amount-hint"
                    className="text-sm text-muted-foreground"
                >
                    {data.amount_mode === 'range'
                        ? 'Un pago fuera del rango solo genera un aviso. '
                        : ''}
                    {AMOUNT_HINT}
                </p>
            </RadioGroup>

            {/* 7. Date */}
            {isIncome ? (
                <fieldset
                    className="grid gap-1.5"
                    aria-describedby={
                        errors.day_from || errors.day_to
                            ? 'template-days-error'
                            : undefined
                    }
                >
                    <legend className="mb-1.5 text-sm leading-none font-medium">
                        Días del mes en que se espera
                    </legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="template-day-from" label="Día inicial">
                            <NumericInput
                                id="template-day-from"
                                kind="integer"
                                maxDigits={2}
                                className="h-11 md:h-10"
                                value={data.day_from}
                                onValueChange={(value) =>
                                    form.setData('day_from', value)
                                }
                                aria-invalid={
                                    errors.day_from ? true : undefined
                                }
                                aria-describedby={daysDescribedBy}
                            />
                        </Field>
                        <Field id="template-day-to" label="Día final">
                            <NumericInput
                                id="template-day-to"
                                kind="integer"
                                maxDigits={2}
                                className="h-11 md:h-10"
                                value={data.day_to}
                                onValueChange={(value) =>
                                    form.setData('day_to', value)
                                }
                                aria-invalid={errors.day_to ? true : undefined}
                                aria-describedby={daysDescribedBy}
                            />
                        </Field>
                    </div>
                    <p
                        id="template-days-hint"
                        className="text-sm text-muted-foreground"
                    >
                        Se espera que llegue entre estos dos días del mes. Un
                        día 31 en un mes más corto se toma como el último día
                        del mes.
                    </p>
                    <FieldError
                        id="template-days-error"
                        message={[errors.day_from, errors.day_to]
                            .filter(Boolean)
                            .join(' ')}
                    />
                </fieldset>
            ) : (
                <Field
                    id="template-day-to"
                    label="Fecha límite de pago (día del mes)"
                    error={errors.day_to ?? errors.day_from}
                    hint="Un día 31 en un mes más corto se toma como el último día del mes."
                >
                    <NumericInput
                        id="template-day-to"
                        kind="integer"
                        maxDigits={2}
                        className="h-11 md:h-10"
                        value={data.day_to}
                        onValueChange={(value) => form.setData('day_to', value)}
                        {...describedBy(
                            'template-day-to',
                            errors.day_to ?? errors.day_from,
                            true,
                        )}
                    />
                </Field>
            )}

            {/* Advance alert (expenses and contributions; incomes have none) */}
            {!isIncome && (
                <Field
                    id="template-alert-days"
                    label="Avisar con anticipación (días)"
                    error={errors.alert_days_before}
                    hint="Cuántos días antes de la fecha límite aparece una alerta en el panel. 0 = solo avisar si ya venció."
                >
                    <NumericInput
                        id="template-alert-days"
                        kind="integer"
                        maxDigits={2}
                        className="h-11 md:h-10"
                        value={data.alert_days_before}
                        onValueChange={(value) =>
                            form.setData('alert_days_before', value)
                        }
                        {...describedBy(
                            'template-alert-days',
                            errors.alert_days_before,
                            true,
                        )}
                    />
                </Field>
            )}

            {/* Default transfer fee (expenses and contributions; incomes have none) */}
            {!isIncome && (
                <Field
                    id="template-fee"
                    label="Comisión de transferencia (opcional)"
                    error={errors.fee_amount}
                    hint={`Lo que el banco cobra aparte en cada pago. Se propone al registrar el pago y se puede cambiar en cada uno. Vacío o 0: sin comisión. ${AMOUNT_HINT}`}
                >
                    <NumericInput
                        id="template-fee"
                        kind="money"
                        placeholder="0.00"
                        className="h-11 md:h-10"
                        value={data.fee_amount}
                        onValueChange={(value) =>
                            form.setData('fee_amount', value)
                        }
                        {...describedBy(
                            'template-fee',
                            errors.fee_amount,
                            true,
                        )}
                    />
                </Field>
            )}

            {/* 8. Optional prefill of the payment */}
            {!isContribution && (
                <fieldset className="grid gap-4 rounded-xl border border-border p-4">
                    <legend className="px-1 text-sm font-semibold">
                        Para prellenar el pago (opcional)
                    </legend>
                    <div className="grid gap-2">
                        <AccountCombobox
                            id="template-account"
                            // Expenses: «Pagado con»; incomes: «Depositado en» (a
                            // contribution has no prefill section).
                            label={isIncome ? 'Depositado en' : 'Pagado con'}
                            options={prefillAccounts}
                            value={data.account_id}
                            onChange={(id) => form.setData('account_id', id)}
                            error={errors.account_id}
                        />
                        {data.account_id !== null && (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 justify-self-start"
                                onClick={() => form.setData('account_id', null)}
                            >
                                Quitar cuenta
                            </Button>
                        )}
                    </div>

                    <Field
                        id="template-category"
                        label="Categoría"
                        error={errors.category_id}
                    >
                        <NativeSelect
                            id="template-category"
                            className="h-11 md:h-10"
                            value={data.category_id ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    'category_id',
                                    event.target.value === ''
                                        ? null
                                        : Number(event.target.value),
                                )
                            }
                            {...describedBy(
                                'template-category',
                                errors.category_id,
                            )}
                        >
                            <option value="">Sin categoría</option>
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

                    {data.kind === 'expense' && (
                        <Field
                            id="template-nature"
                            label="Naturaleza"
                            error={errors.nature}
                        >
                            <NativeSelect
                                id="template-nature"
                                className="h-11 md:h-10"
                                value={data.nature ?? ''}
                                onChange={(event) =>
                                    form.setData(
                                        'nature',
                                        event.target.value === ''
                                            ? null
                                            : event.target.value,
                                    )
                                }
                                {...describedBy(
                                    'template-nature',
                                    errors.nature,
                                )}
                            >
                                <option value="">Sin definir</option>
                                {(movementForm?.natures ?? []).map((nature) => (
                                    <option
                                        key={nature.value}
                                        value={nature.value}
                                    >
                                        {nature.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                </fieldset>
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
                    {editing ? 'Guardar cambios' : 'Crear plantilla'}
                </Button>
            </div>
        </form>
    );
}
