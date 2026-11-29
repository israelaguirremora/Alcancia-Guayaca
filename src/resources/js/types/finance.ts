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
