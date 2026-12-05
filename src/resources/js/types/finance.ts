export type BillingRule = {
    cutoff_day: number;
    payment_due_day: number;
    alert_days_before: number;
};

export type CardInfo = {
    debt_cents: number;
    debt_label: 'Deuda' | 'Saldo a favor';
    debt_formatted: string;
    current_rule: BillingRule | null;
    pending_rule: (BillingRule & { effective_from_label: string }) | null;
    next_payment_label: string | null;
    days_until_payment: number | null;
};

export type AccountRow = {
    id: number;
    name: string;
    type: string;
    type_label: string;
    is_credit_card: boolean;
    counts_as_available: boolean;
    archived: boolean;
    balance_cents: number;
    balance_formatted: string;
    card: CardInfo | null;
};

export type AccountTypeOption = {
    value: string;
    label: string;
    is_credit_card: boolean;
    counts_as_available_default: boolean;
};

export type CategoryKindValue = 'expense' | 'income';

export type CategoryChild = {
    id: number;
    name: string;
    archived: boolean;
};

export type CategoryRow = CategoryChild & {
    kind: CategoryKindValue;
    children: CategoryChild[];
};

export type MovementKind = 'expense' | 'income' | 'transfer' | 'refund';

/** An expense as the "Reembolso" tab shows it (all text formatted by the server). */
export type RefundExpense = {
    id: number;
    occurred_on: string;
    date_label: string;
    label: string;
    category_label: string;
    nature_label: string;
    note: string | null;
    account_id: number;
    account_name: string;
    account_archived: boolean;
    amount_formatted: string;
    remaining_formatted: string;
    /** Refundable remaining amount, plain (no thousands separator), for the "total" field. */
    remaining: string;
};

/** Account as offered by the movement form (balance already formatted). */
export type MovementAccount = {
    id: number;
    name: string;
    type_label: string;
    is_credit_card: boolean;
    archived: boolean;
    balance_formatted?: string;
};

export type MovementCategoryNode = {
    id: number;
    name: string;
    children: { id: number; name: string }[];
};

/** Shared prop "movementForm" (global "Nuevo movimiento" modal). */
export type MovementFormData = {
    today: string;
    today_label: string;
    accounts: MovementAccount[];
    categories: Record<'expense' | 'income', MovementCategoryNode[]>;
    natures: { value: string; label: string }[];
};

export type MovementEditValues = {
    type: MovementKind;
    amount: string;
    occurred_on: string;
    note: string;
    account_id: number | null;
    from_account_id: number | null;
    to_account_id: number | null;
    category_id: number | null;
    nature: string | null;
    /** Transfer fee as typed ('' = none). Sent only where the form shows it. */
    fee: string;
};

export type MovementRow = {
    id: number;
    kind: MovementKind;
    kind_label: string;
    date_label: string;
    category_label: string | null;
    note: string | null;
    account_label: string;
    nature_label: string | null;
    amount_display: string;
    /** Refund dated in another month than its expense. */
    refund_hint: string | null;
    /** Expense with active refunds: "Reembolsado: …". */
    refunded_label: string | null;
    has_refunds: boolean;
    /** Transfer fee row: locked, managed only through its parent. */
    is_fee: boolean;
    /** Fee row: its parent movement (same month) and a description of it. */
    fee_of: { id: number; label: string } | null;
    /** Parent with a fee: "Comisión: …". */
    fee_label: string | null;
    /** Whether the edit form shows the fee field. */
    fee_editable: boolean;
    /** Expense still refundable, or the expense of a refund row (without that refund). */
    refund: RefundExpense | null;
    edit: MovementEditValues;
    accounts: MovementAccount[];
};

export type PaymentKindValue = 'expense' | 'income' | 'contribution';

export type OccurrenceStatusValue = 'paid' | 'skipped' | 'pending' | 'overdue';

/** Movement modal in "pay an occurrence" mode (prefilled by the server). */
export type OccurrencePay = {
    title: string;
    /** Fixed amount: the field is read-only until "Pagué otro monto". */
    is_fixed: boolean;
    amount_hint: string;
    /** Contributions: the only accounts allowed in "Hacia" (active investment). */
    to_account_ids: number[] | null;
    values: MovementEditValues;
};

export type OccurrenceRef = {
    template_id: number;
    period: string;
};

export type PendingOccurrence = OccurrenceRef & {
    key: string;
    period_label: string;
    name: string;
    kind: PaymentKindValue;
    kind_label: string;
    status: 'pending' | 'overdue';
    status_label: string;
    date_label: string;
    due_on: string;
    days_overdue: number;
    amount_label: string;
    note: string | null;
    pay: OccurrencePay;
    adjust: {
        due_on: string;
        amount_min: string;
        amount_max: string;
        note: string;
        is_range: boolean;
    };
};

export type TemplateFormValues = {
    name: string;
    kind: PaymentKindValue;
    recurrence: 'monthly' | 'yearly' | 'once';
    starts_month: string;
    duration_mode: 'permanent' | 'limited';
    duration_value: string;
    duration_unit: 'days' | 'months' | 'years';
    amount_mode: 'fixed' | 'range';
    amount_min: string;
    amount_max: string;
    day_from: string;
    day_to: string;
    account_id: number | null;
    category_id: number | null;
    nature: string | null;
    alert_days_before: string;
    /** Default transfer fee ('' = none); expenses and contributions. */
    fee_amount: string;
};

export type TemplateRow = {
    id: number;
    name: string;
    kind: PaymentKindValue;
    kind_label: string;
    recurrence_label: string;
    summary: string;
    day_label: string;
    amount_label: string;
    account_label: string | null;
    category_label: string | null;
    archived: boolean;
    archived_label: string | null;
    can_delete: boolean;
    values: TemplateFormValues;
};

export type HistoryOccurrence = OccurrenceRef & {
    key: string;
    period_label: string;
    name: string;
    kind: PaymentKindValue;
    kind_label: string;
    status: 'paid' | 'skipped';
    status_label: string;
    date_label: string;
    amount_label: string;
    verdict: string | null;
    verdict_outcome: 'equal' | 'within' | 'above' | 'below' | null;
    note: string | null;
    can_unskip: boolean;
};

export type ScheduledOptions = {
    current_month: string;
    current_month_label: string;
    investment_accounts: MovementAccount[];
};
