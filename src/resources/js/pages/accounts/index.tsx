import { Head, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    CreditCard,
    Landmark,
    Pencil,
    Plus,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import {
    ArchiveAccountDialog,
    CreateAccountDialog,
    EditAccountDialog,
} from '@/components/finance/account-dialogs';
import { Button } from '@/components/ui/button';
import { unarchive } from '@/routes/accounts';
import type { AccountRow, AccountTypeOption } from '@/types/finance';

type Props = {
    accounts: AccountRow[];
    totals: {
        available_cents: number;
        available_formatted: string;
        card_debt_cents: number;
        card_debt_formatted: string;
    };
    accountTypes: AccountTypeOption[];
    nextChangeEffectiveLabel: string;
};

function SummaryCard({
    title,
    amount,
    description,
    tone,
    icon: Icon,
}: {
    title: string;
    amount: string;
    description: string;
    tone: 'accent' | 'danger';
    icon: typeof Wallet;
}) {
    // Neutral surface; the role color is only on the icon and the figure.
    const toneClass = tone === 'accent' ? 'text-accent-fg' : 'text-danger-fg';

    return (
        <section
            aria-label={title}
            className="flex items-start gap-4 rounded-xl border border-border bg-card p-5"
        >
            <Icon
                className={`mt-0.5 size-6 shrink-0 ${toneClass}`}
                aria-hidden="true"
            />
            <div>
                <h2 className="text-sm font-semibold">{title}</h2>
                <p
                    className={`mt-1 text-2xl font-semibold tabular-nums ${toneClass}`}
                >
                    {amount}
                </p>
                <p className="mt-1 text-sm text-muted-foreground">
                    {description}
                </p>
            </div>
        </section>
    );
}

function AccountItem({
    account,
    onEdit,
    onArchive,
}: {
    account: AccountRow;
    onEdit: (account: AccountRow) => void;
    onArchive: (account: AccountRow) => void;
}) {
    const card = account.card;

    return (
        <li className="flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-4">
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 className="truncate font-semibold">{account.name}</h3>
                    {account.counts_as_available && !account.archived && (
                        <span className="rounded-full border border-accent-line bg-accent-subtle px-2 py-0.5 text-xs font-medium text-accent-fg">
                            Disponible
                        </span>
                    )}
                    {account.archived && (
                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">
                            Archivada
                        </span>
                    )}
                </div>
                <p className="text-sm text-muted-foreground">
                    {account.type_label}
                </p>
                {card ? (
                    <>
                        <p
                            className={`text-base font-semibold tabular-nums ${card.debt_cents > 0 ? 'text-danger-fg' : 'text-success-fg'}`}
                        >
                            {card.debt_label}: {card.debt_formatted}
                        </p>
                        {card.current_rule && (
                            <p className="text-sm text-muted-foreground">
                                Corte: día {card.current_rule.cutoff_day} ·
                                Límite de pago: día{' '}
                                {card.current_rule.payment_due_day}
                                {card.next_payment_label && (
                                    <>
                                        {' '}
                                        · Próximo pago:{' '}
                                        {card.next_payment_label}
                                        {card.days_until_payment !== null &&
                                            (card.days_until_payment === 0
                                                ? ' (hoy)'
                                                : ` (en ${card.days_until_payment} ${card.days_until_payment === 1 ? 'día' : 'días'})`)}
                                    </>
                                )}
                            </p>
                        )}
                        {card.pending_rule && (
                            <p className="rounded-lg border border-warning-line bg-warning-subtle px-2 py-1 text-sm text-warning-fg">
                                Cambio programado desde el{' '}
                                {card.pending_rule.effective_from_label}: corte
                                día {card.pending_rule.cutoff_day}, límite día{' '}
                                {card.pending_rule.payment_due_day}, aviso{' '}
                                {card.pending_rule.alert_days_before} días
                                antes.
                            </p>
                        )}
                    </>
                ) : (
                    <p className="text-base font-semibold tabular-nums">
                        Saldo: {account.balance_formatted}
                    </p>
                )}
            </div>

            <div className="flex flex-wrap gap-2">
                {account.archived ? (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={() =>
                            router.post(
                                unarchive.url(account.id),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <ArchiveRestore aria-hidden="true" />
                        Desarchivar
                        <span className="sr-only"> {account.name}</span>
                    </Button>
                ) : (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            onClick={() => onEdit(account)}
                        >
                            <Pencil aria-hidden="true" />
                            Editar
                            <span className="sr-only"> {account.name}</span>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            onClick={() => onArchive(account)}
                        >
                            <Archive aria-hidden="true" />
                            Archivar
                            <span className="sr-only"> {account.name}</span>
                        </Button>
                    </>
                )}
            </div>
        </li>
    );
}

function AccountList({
    items,
    empty,
    onEdit,
    onArchive,
}: {
    items: AccountRow[];
    empty: string;
    onEdit: (account: AccountRow) => void;
    onArchive: (account: AccountRow) => void;
}) {
    if (items.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {items.map((account) => (
                <AccountItem
                    key={account.id}
                    account={account}
                    onEdit={onEdit}
                    onArchive={onArchive}
                />
            ))}
        </ul>
    );
}

export default function AccountsIndex({
    accounts,
    totals,
    accountTypes,
    nextChangeEffectiveLabel,
}: Props) {
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState<AccountRow | null>(null);
    const [archiving, setArchiving] = useState<AccountRow | null>(null);

    const active = accounts.filter((account) => !account.archived);
    const regular = active.filter((account) => !account.is_credit_card);
    const cards = active.filter((account) => account.is_credit_card);
    const archived = accounts.filter((account) => account.archived);

    return (
        <>
            <Head title="Cuentas y tarjetas" />

            <div className="space-y-8">
                <div className="flex justify-end">
                    <Button
                        type="button"
                        className="min-h-11"
                        onClick={() => setCreating(true)}
                    >
                        <Plus aria-hidden="true" />
                        Nueva cuenta
                    </Button>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <SummaryCard
                        title="Dinero disponible"
                        amount={totals.available_formatted}
                        description="Suma de las cuentas activas que cuentan como disponibles."
                        tone="accent"
                        icon={Wallet}
                    />
                    <SummaryCard
                        title="Deuda de tarjetas"
                        amount={totals.card_debt_formatted}
                        description="Suma de las deudas de las tarjetas activas."
                        tone="danger"
                        icon={CreditCard}
                    />
                </div>

                <section
                    aria-labelledby="accounts-heading"
                    className="space-y-3"
                >
                    <h2
                        id="accounts-heading"
                        className="flex items-center gap-2 text-base font-semibold"
                    >
                        <Landmark className="size-5" aria-hidden="true" />
                        Cuentas
                    </h2>
                    <AccountList
                        items={regular}
                        empty="Todavía no tienes cuentas."
                        onEdit={setEditing}
                        onArchive={setArchiving}
                    />
                </section>

                <section aria-labelledby="cards-heading" className="space-y-3">
                    <h2
                        id="cards-heading"
                        className="flex items-center gap-2 text-base font-semibold"
                    >
                        <CreditCard className="size-5" aria-hidden="true" />
                        Tarjetas de crédito
                    </h2>
                    <AccountList
                        items={cards}
                        empty="Todavía no tienes tarjetas de crédito."
                        onEdit={setEditing}
                        onArchive={setArchiving}
                    />
                </section>

                <details className="group rounded-xl border border-border bg-card">
                    <summary className="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl px-4 text-base font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring">
                        <Archive className="size-5" aria-hidden="true" />
                        Archivadas ({archived.length})
                    </summary>
                    <div className="px-4 pb-4">
                        <AccountList
                            items={archived}
                            empty="No hay cuentas archivadas."
                            onEdit={setEditing}
                            onArchive={setArchiving}
                        />
                    </div>
                </details>
            </div>

            <CreateAccountDialog
                open={creating}
                onOpenChange={setCreating}
                accountTypes={accountTypes}
            />

            {editing && (
                <EditAccountDialog
                    key={editing.id}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    account={editing}
                    nextChangeEffectiveLabel={nextChangeEffectiveLabel}
                />
            )}

            {archiving && (
                <ArchiveAccountDialog
                    key={archiving.id}
                    open
                    onOpenChange={(open) => !open && setArchiving(null)}
                    account={archiving}
                />
            )}
        </>
    );
}

AccountsIndex.layout = {
    title: 'Cuentas y tarjetas',
    showNewMovement: true,
};
