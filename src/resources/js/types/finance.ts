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

export type MovementKind = 'expense' | 'income' | 'transfer';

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
    edit: MovementEditValues;
    accounts: MovementAccount[];
};
