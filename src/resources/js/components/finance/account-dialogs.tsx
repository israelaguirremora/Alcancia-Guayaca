import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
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
import {
    AMOUNT_HINT,
    CheckboxField,
    describedBy,
    Field,
    FieldError,
    FormError,
    formErrors,
    NativeSelect,
} from '@/components/finance/form-fields';
import {
    NumericInput,
    sanitizeMoney,
} from '@/components/finance/numeric-input';
import { archive, store, update } from '@/routes/accounts';
import type { AccountRow, AccountTypeOption } from '@/types/finance';

const CARD = 'credit_card';
const CHECKING = 'checking';

/**
 * Whether the opening balance may start with "-": only checking accounts
 * (a card's field is the initial debt, typed as a positive number).
 */
function allowsNegativeOpening(type: string): boolean {
    return type === CHECKING;
}

/** Help for the opening balance, by account type (added to AMOUNT_HINT). */
function openingBalanceHint(type: string): string {
    if (type === CHECKING) {
        return 'Puede ser negativo (sobregiro).';
    }

    return 'No puede ser negativo.';
}

const CARD_SIDES = [
    { value: 'debt', label: 'Con deuda' },
    { value: 'credit', label: 'Con saldo a favor' },
] as const;

const CARD_HELP =
    'Con deuda: lo que ya debes en la tarjeta. Con saldo a favor: dinero que la tarjeta te debe a ti (por ejemplo, un pago de más o un reverso).';

/**
 * Opening balance of a credit card: debt (default) or credit in favour,
 * with an always positive amount. The help is linked to the group and to
 * the amount with aria-describedby.
 */
function CardOpeningBalance({
    side,
    onSideChange,
    amount,
    onAmountChange,
    errors,
}: {
    side: 'debt' | 'credit';
    onSideChange: (side: 'debt' | 'credit') => void;
    amount: string;
    onAmountChange: (value: string) => void;
    errors: Record<string, string | undefined>;
}) {
    const sideError = errors.card_balance_side;
    const groupDescribedBy = [
        'account-card-side-help',
        sideError ? 'account-card-side-error' : null,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <fieldset className="grid gap-3" aria-describedby={groupDescribedBy}>
            <legend className="mb-1 text-sm leading-none font-medium">
                Saldo inicial de la tarjeta
            </legend>
            <div className="grid gap-2 sm:grid-cols-2">
                {CARD_SIDES.map((option) => (
                    <label
                        key={option.value}
                        className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-input bg-card px-3 text-sm has-checked:border-ring has-checked:bg-accent has-focus-visible:ring-2 has-focus-visible:ring-ring"
                    >
                        <input
                            id={`account-card-side-${option.value}`}
                            type="radio"
                            name="account-card-side"
                            value={option.value}
                            checked={side === option.value}
                            onChange={() => onSideChange(option.value)}
                            aria-invalid={sideError ? true : undefined}
                            className="size-4 shrink-0 accent-primary outline-none"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            <p
                id="account-card-side-help"
                className="text-sm text-muted-foreground"
            >
                {CARD_HELP}
            </p>
            <FieldError id="account-card-side-error" message={sideError} />
            <Field
                id="account-opening"
                label={side === 'credit' ? 'Saldo a favor' : 'Deuda inicial'}
                error={errors.opening_balance}
                hint={AMOUNT_HINT}
            >
                <NumericInput
                    kind="money"
                    id="account-opening"
                    className="min-h-11"
                    placeholder="0.00"
                    value={amount}
                    onValueChange={onAmountChange}
                    aria-invalid={errors.opening_balance ? true : undefined}
                    aria-describedby={[
                        'account-card-side-help',
                        'account-opening-hint',
                        errors.opening_balance ? 'account-opening-error' : null,
                    ]
                        .filter(Boolean)
                        .join(' ')}
                />
            </Field>
        </fieldset>
    );
}

type DialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

type BillingFields = {
    cutoff_day: string;
    payment_due_day: string;
    alert_days_before: string;
};

function BillingInputs({
    data,
    errors,
    setData,
}: {
    data: BillingFields;
    errors: Record<string, string | undefined>;
    setData: (key: keyof BillingFields, value: string) => void;
}) {
    const fields: {
        key: keyof BillingFields;
        label: string;
    }[] = [
        { key: 'cutoff_day', label: 'Día de corte' },
        {
            key: 'payment_due_day',
            label: 'Día límite de pago',
        },
        {
            key: 'alert_days_before',
            label: 'Avisar N días antes',
        },
    ];

    return (
        <div className="grid gap-4 sm:grid-cols-3">
            {fields.map((field) => (
                <Field
                    key={field.key}
                    id={`account-${field.key}`}
                    label={field.label}
                    error={errors[field.key]}
                >
                    <NumericInput
                        kind="integer"
                        maxDigits={2}
                        id={`account-${field.key}`}
                        className="min-h-11"
                        value={data[field.key]}
                        onValueChange={(value) => setData(field.key, value)}
                        {...describedBy(
                            `account-${field.key}`,
                            errors[field.key],
                        )}
                    />
                </Field>
            ))}
        </div>
    );
}

export function CreateAccountDialog({
    open,
    onOpenChange,
    accountTypes,
}: DialogProps & { accountTypes: AccountTypeOption[] }) {
    const defaultType = accountTypes[0];
    const form = useForm({
        name: '',
        type: defaultType.value,
        opening_balance: '',
        counts_as_available: defaultType.counts_as_available_default,
        cutoff_day: '',
        payment_due_day: '',
        alert_days_before: '5',
        card_balance_side: 'debt' as 'debt' | 'credit',
    });
    const errors = formErrors(form.errors);
    const isCard = form.data.type === CARD;

    const changeType = (value: string) => {
        const option = accountTypes.find((type) => type.value === value);
        form.setData((data) => ({
            ...data,
            type: value,
            counts_as_available: option?.counts_as_available_default ?? true,
            // Drop a "-" the new type does not allow.
            opening_balance: sanitizeMoney(
                data.opening_balance,
                allowsNegativeOpening(value),
            ),
        }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) =>
            data.type === CARD
                ? {
                      name: data.name,
                      type: data.type,
                      opening_balance: data.opening_balance,
                      card_balance_side: data.card_balance_side,
                      cutoff_day: data.cutoff_day,
                      payment_due_day: data.payment_due_day,
                      alert_days_before: data.alert_days_before,
                  }
                : {
                      name: data.name,
                      type: data.type,
                      opening_balance: data.opening_balance,
                      counts_as_available: data.counts_as_available,
                  },
        );
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    const close = (value: boolean) => {
        if (!value) {
            form.reset();
            form.clearErrors();
        }
        onOpenChange(value);
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Nueva cuenta</DialogTitle>
                    <DialogDescription>
                        Registra una cuenta, efectivo, inversión o tarjeta de
                        crédito.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError message={errors.form} />

                    <Field id="account-name" label="Nombre" error={errors.name}>
                        <Input
                            id="account-name"
                            className="min-h-11"
                            autoComplete="off"
                            maxLength={100}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            {...describedBy('account-name', errors.name)}
                        />
                    </Field>

                    <Field id="account-type" label="Tipo" error={errors.type}>
                        <NativeSelect
                            id="account-type"
                            className="min-h-11"
                            value={form.data.type}
                            onChange={(event) => changeType(event.target.value)}
                            {...describedBy('account-type', errors.type)}
                        >
                            {accountTypes.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>

                    {isCard ? (
                        <CardOpeningBalance
                            side={form.data.card_balance_side}
                            onSideChange={(side) =>
                                form.setData('card_balance_side', side)
                            }
                            amount={form.data.opening_balance}
                            onAmountChange={(value) =>
                                form.setData('opening_balance', value)
                            }
                            errors={errors}
                        />
                    ) : (
                        <Field
                            id="account-opening"
                            label="Saldo inicial"
                            error={errors.opening_balance}
                            hint={`${openingBalanceHint(form.data.type)} ${AMOUNT_HINT}`}
                        >
                            <NumericInput
                                kind="money"
                                allowNegative={allowsNegativeOpening(
                                    form.data.type,
                                )}
                                id="account-opening"
                                className="min-h-11"
                                placeholder="0.00"
                                value={form.data.opening_balance}
                                onValueChange={(value) =>
                                    form.setData('opening_balance', value)
                                }
                                {...describedBy(
                                    'account-opening',
                                    errors.opening_balance,
                                    true,
                                )}
                            />
                        </Field>
                    )}

                    <CheckboxField
                        id="account-available"
                        label="Cuenta para el dinero disponible"
                        checked={isCard ? false : form.data.counts_as_available}
                        disabled={isCard}
                        onChange={(checked) =>
                            form.setData('counts_as_available', checked)
                        }
                        error={errors.counts_as_available}
                        hint={
                            isCard
                                ? 'Una tarjeta de crédito nunca cuenta como dinero disponible.'
                                : undefined
                        }
                    />

                    {isCard && (
                        <fieldset className="grid gap-3 rounded-xl border border-border p-4">
                            <legend className="px-1 text-sm font-semibold">
                                Calendario de la tarjeta
                            </legend>
                            <BillingInputs
                                data={form.data}
                                errors={errors}
                                setData={(key, value) =>
                                    form.setData(key, value)
                                }
                            />
                            <p className="text-sm text-muted-foreground">
                                Los cambios futuros regirán desde el mes
                                siguiente.
                            </p>
                        </fieldset>
                    )}

                    <DialogFooter>
                        <Button
                            className="max-sm:min-h-11"
                            type="button"
                            variant="outline"
                            onClick={() => close(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            className="max-sm:min-h-11"
                            type="submit"
                            disabled={form.processing}
                        >
                            Crear cuenta
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function EditAccountDialog({
    open,
    onOpenChange,
    account,
    nextChangeEffectiveLabel,
}: DialogProps & { account: AccountRow; nextChangeEffectiveLabel: string }) {
    const card = account.card;
    const rule = card?.pending_rule ?? card?.current_rule ?? null;
    const form = useForm({
        name: account.name,
        counts_as_available: account.counts_as_available,
        cutoff_day: rule ? String(rule.cutoff_day) : '',
        payment_due_day: rule ? String(rule.payment_due_day) : '',
        alert_days_before: rule ? String(rule.alert_days_before) : '5',
    });
    const errors = formErrors(form.errors);
    const billingChanged =
        card !== null &&
        rule !== null &&
        (form.data.cutoff_day !== String(rule.cutoff_day) ||
            form.data.payment_due_day !== String(rule.payment_due_day) ||
            form.data.alert_days_before !== String(rule.alert_days_before));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) =>
            account.is_credit_card
                ? {
                      name: data.name,
                      cutoff_day: data.cutoff_day,
                      payment_due_day: data.payment_due_day,
                      alert_days_before: data.alert_days_before,
                  }
                : {
                      name: data.name,
                      counts_as_available: data.counts_as_available,
                  },
        );
        form.put(update.url(account.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Editar cuenta</DialogTitle>
                    <DialogDescription>
                        Tipo: <strong>{account.type_label}</strong> (no se puede
                        cambiar).
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError message={errors.form} />

                    <Field
                        id="account-edit-name"
                        label="Nombre"
                        error={errors.name}
                    >
                        <Input
                            id="account-edit-name"
                            className="min-h-11"
                            autoComplete="off"
                            maxLength={100}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            {...describedBy('account-edit-name', errors.name)}
                        />
                    </Field>

                    {account.is_credit_card ? (
                        <fieldset className="grid gap-3 rounded-xl border border-border p-4">
                            <legend className="px-1 text-sm font-semibold">
                                Calendario de la tarjeta
                            </legend>
                            <BillingInputs
                                data={form.data}
                                errors={errors}
                                setData={(key, value) =>
                                    form.setData(key, value)
                                }
                            />
                            <p
                                className="text-sm text-muted-foreground"
                                aria-live="polite"
                            >
                                {billingChanged
                                    ? `Este cambio regirá desde el ${nextChangeEffectiveLabel}.`
                                    : `Los cambios regirán desde el ${nextChangeEffectiveLabel}.`}
                            </p>
                        </fieldset>
                    ) : (
                        <CheckboxField
                            id="account-edit-available"
                            label="Cuenta para el dinero disponible"
                            checked={form.data.counts_as_available}
                            onChange={(checked) =>
                                form.setData('counts_as_available', checked)
                            }
                            error={errors.counts_as_available}
                        />
                    )}

                    <DialogFooter>
                        <Button
                            className="max-sm:min-h-11"
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            className="max-sm:min-h-11"
                            type="submit"
                            disabled={form.processing}
                        >
                            Guardar cambios
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ArchiveAccountDialog({
    open,
    onOpenChange,
    account,
}: DialogProps & { account: AccountRow }) {
    const form = useForm({});
    const errors = formErrors(form.errors);
    const nonZero = account.balance_cents !== 0;
    const amount = account.card
        ? `${account.card.debt_label}: ${account.card.debt_formatted}`
        : `Saldo: ${account.balance_formatted}`;

    const confirm = () => {
        form.post(archive.url(account.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>¿Archivar «{account.name}»?</DialogTitle>
                    <DialogDescription>
                        La cuenta dejará de aparecer al registrar nuevos
                        movimientos. Su historial se conserva y puedes
                        desarchivarla cuando quieras.
                    </DialogDescription>
                </DialogHeader>

                <FormError message={errors.form} />

                {nonZero && (
                    <div className="rounded-lg border border-warning-line bg-warning-subtle px-3 py-2 text-sm text-warning-fg">
                        <strong>Atención:</strong> esta cuenta no está en cero (
                        {amount}).
                    </div>
                )}

                <DialogFooter>
                    <Button
                        className="max-sm:min-h-11"
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancelar
                    </Button>
                    <Button
                        className="max-sm:min-h-11"
                        type="button"
                        variant="destructive"
                        disabled={form.processing}
                        onClick={confirm}
                    >
                        Archivar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
