import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode, RefObject } from 'react';
import { useState } from 'react';
import {
    AMOUNT_HINT,
    describedBy,
    Field,
    FormError,
    formErrors,
} from '@/components/finance/form-fields';
import { NumericInput } from '@/components/finance/numeric-input';
import { AccountCombobox } from '@/components/movements/account-combobox';
import { ExpenseCombobox } from '@/components/movements/expense-combobox';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/refunds';
import type {
    MovementFormData,
    MovementRow,
    RefundExpense,
} from '@/types/finance';

export type RefundMode =
    | { kind: 'new'; expense: RefundExpense | null }
    | { kind: 'edit'; row: MovementRow };

type Values = {
    refund_of_id: number | null;
    account_id: number | null;
    amount: string;
    occurred_on: string;
    note: string;
};

type Share = 'total' | 'partial';

const FIELD_IDS: Record<string, string> = {
    refund_of_id: 'refund-expense',
    amount: 'refund-amount',
    account_id: 'refund-account',
    occurred_on: 'refund-date',
    note: 'refund-note',
};

/**
 * "Reembolso" tab of the movement modal. A new refund picks the expense (or
 * gets it preselected from a row); editing keeps the expense fixed and only
 * changes amount, destination, date and note. Every money text comes from
 * the server; the amount field only filters what is typed.
 */
export function RefundForm({
    mode,
    data,
    tabs,
    firstFieldRef,
    onDone,
}: {
    mode: RefundMode;
    data: MovementFormData;
    /** Tab list shown above the fields (new refunds only). */
    tabs?: ReactNode;
    firstFieldRef: RefObject<HTMLInputElement | null>;
    onDone: () => void;
}) {
    const editing = mode.kind === 'edit' ? mode.row : null;
    const [expense, setExpense] = useState<RefundExpense | null>(
        editing ? editing.refund : mode.kind === 'new' ? mode.expense : null,
    );

    // Default destination: the expense's account while it is active.
    const defaultAccount = (target: RefundExpense | null) =>
        target &&
        !target.account_archived &&
        data.accounts.some((account) => account.id === target.account_id)
            ? target.account_id
            : null;

    const [share, setShare] = useState<Share>(
        editing && editing.refund?.remaining !== editing.edit.amount
            ? 'partial'
            : 'total',
    );

    const form = useForm<Values>(
        editing
            ? {
                  refund_of_id: editing.refund?.id ?? null,
                  account_id: editing.edit.account_id,
                  amount: editing.edit.amount,
                  occurred_on: editing.edit.occurred_on,
                  note: editing.edit.note,
              }
            : {
                  refund_of_id: expense?.id ?? null,
                  account_id: defaultAccount(expense),
                  amount: expense?.remaining ?? '',
                  occurred_on: data.today,
                  note: '',
              },
    );
    const errors = formErrors(form.errors);
    const amount =
        share === 'total' ? (expense?.remaining ?? '') : form.data.amount;

    const chooseExpense = (next: RefundExpense) => {
        setExpense(next);
        form.setData((values) => ({
            ...values,
            refund_of_id: next.id,
            account_id: defaultAccount(next),
            amount: share === 'total' ? next.remaining : values.amount,
        }));
        form.clearErrors('refund_of_id');
    };

    const chooseShare = (next: Share) => {
        setShare(next);

        if (next === 'partial' && share === 'total') {
            form.setData('amount', '');
        }
    };

    const fallback = editing?.accounts.find(
        (account) => account.id === form.data.account_id,
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((values) => {
            const payload = {
                account_id: values.account_id,
                amount,
                occurred_on: values.occurred_on,
                note: values.note,
            };

            return editing
                ? payload
                : { refund_of_id: values.refund_of_id, ...payload };
        });

        const options = {
            preserveScroll: true,
            // Own error bag: the page behind keeps its own errors.
            errorBag: 'refund',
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
        } else {
            form.post(store.url(), options);
        }
    };

    const fields = (
        <>
            <FormError message={errors.form} />

            {editing ? (
                <div className="grid gap-1.5">
                    <p className="text-sm leading-none font-medium">
                        Gasto que se reembolsa
                    </p>
                    <p
                        id="refund-expense"
                        className="rounded-md border border-border bg-muted px-3 py-2 text-sm"
                    >
                        {expense
                            ? `${expense.label} · ${expense.date_label} · ${expense.account_name} · ${expense.amount_formatted}`
                            : '—'}
                    </p>
                </div>
            ) : (
                <ExpenseCombobox
                    id="refund-expense"
                    label="Gasto que se reembolsa"
                    value={expense}
                    onChange={chooseExpense}
                    error={errors.refund_of_id}
                    inputRef={firstFieldRef}
                />
            )}

            {expense && (
                <p className="text-sm text-muted-foreground">
                    Categoría: {expense.category_label} · Naturaleza:{' '}
                    {expense.nature_label} (se heredan del gasto).
                </p>
            )}

            <fieldset className="grid gap-1.5">
                <legend className="mb-1.5 text-sm leading-none font-medium">
                    ¿Cuánto se reembolsa?
                </legend>
                <div className="grid gap-2 sm:grid-cols-2">
                    {(
                        [
                            ['total', 'Reembolso total'],
                            ['partial', 'Reembolso parcial'],
                        ] as const
                    ).map(([value, text]) => (
                        <label
                            key={value}
                            className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-input bg-card px-3 text-sm has-checked:border-ring has-checked:bg-accent has-focus-visible:ring-2 has-focus-visible:ring-ring"
                        >
                            <input
                                ref={
                                    editing && value === 'total'
                                        ? firstFieldRef
                                        : undefined
                                }
                                id={`refund-share-${value}`}
                                type="radio"
                                name="refund-share"
                                value={value}
                                checked={share === value}
                                onChange={() => chooseShare(value)}
                                aria-controls="refund-amount"
                                className="size-4 accent-primary outline-none"
                            />
                            {text}
                        </label>
                    ))}
                </div>
            </fieldset>

            <Field
                id="refund-amount"
                label="Monto (USD)"
                error={errors.amount}
                hint={
                    <>
                        {expense
                            ? share === 'total'
                                ? `Se reembolsa todo lo reembolsable: ${expense.remaining_formatted}. `
                                : `Máximo reembolsable: ${expense.remaining_formatted}. `
                            : 'Elige primero el gasto. '}
                        {AMOUNT_HINT}
                    </>
                }
            >
                <NumericInput
                    id="refund-amount"
                    kind="money"
                    placeholder="0.00"
                    className="h-11 read-only:bg-muted md:h-10"
                    readOnly={share === 'total'}
                    value={amount}
                    onValueChange={(value) => form.setData('amount', value)}
                    {...describedBy('refund-amount', errors.amount, true)}
                />
            </Field>

            <AccountCombobox
                id="refund-account"
                label="Se devuelve a"
                options={data.accounts}
                value={form.data.account_id}
                selected={fallback}
                onChange={(id) => form.setData('account_id', id)}
                error={errors.account_id}
            />
            {expense?.account_archived && !editing && (
                <p className="text-sm text-muted-foreground">
                    La cuenta del gasto ({expense.account_name}) está archivada:
                    elige a qué cuenta vuelve el dinero.
                </p>
            )}

            <Field id="refund-date" label="Fecha" error={errors.occurred_on}>
                <Input
                    id="refund-date"
                    type="date"
                    min={expense?.occurred_on}
                    max={data.today}
                    className="h-11 md:h-10"
                    value={form.data.occurred_on}
                    onChange={(event) =>
                        form.setData('occurred_on', event.target.value)
                    }
                    {...describedBy('refund-date', errors.occurred_on)}
                />
            </Field>

            <Field id="refund-note" label="Nota (opcional)" error={errors.note}>
                <Input
                    id="refund-note"
                    className="h-11 md:h-10"
                    maxLength={500}
                    autoComplete="off"
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                    {...describedBy('refund-note', errors.note)}
                />
            </Field>
        </>
    );

    return (
        <form onSubmit={submit} className="grid gap-4" noValidate>
            {editing ? (
                <p className="rounded-lg border border-border bg-muted px-3 py-2 text-sm">
                    <strong>Tipo: Reembolso.</strong> El gasto no se cambia al
                    editar; para reembolsar otro gasto, da de baja este
                    reembolso y registra otro.
                </p>
            ) : (
                tabs
            )}

            {editing ? (
                fields
            ) : (
                <div
                    role="tabpanel"
                    id="movement-panel"
                    aria-labelledby="movement-tab-refund"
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
                    {editing ? 'Guardar cambios' : 'Guardar reembolso'}
                </Button>
            </div>
        </form>
    );
}
