import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    CalendarClock,
    CircleAlert,
    CircleHelp,
    Clock,
    CreditCard,
    PiggyBank,
    TriangleAlert,
    Wallet,
} from 'lucide-react';
import type {
    ChartMonth,
    ChartPoint,
    ChartSeries,
    InvestmentPoint,
} from '@/components/dashboard/charts';
import {
    DashboardCard,
    InvestmentLineChart,
    MonthlyBarChart,
} from '@/components/dashboard/charts';
import { cn } from '@/lib/utils';
import { useMovementDialog } from '@/components/movements/movement-dialog';
import { Button } from '@/components/ui/button';
import { index as accountsIndex } from '@/routes/accounts';
import { index as scheduledIndex } from '@/routes/scheduled';
import type { OccurrencePay, PaymentKindValue } from '@/types/finance';

type CardPayment = {
    type: 'card';
    key: string;
    account_id: number;
    name: string;
    has_rule: boolean;
    has_debt: boolean;
    due_date: string | null;
    due_label: string | null;
    days: number | null;
    days_label: string | null;
    debt_label: string;
    debt_formatted: string;
};

/** Occurrence of a scheduled payment (pending list of "Pagos programados"). */
type OccurrencePayment = {
    type: 'occurrence';
    key: string;
    name: string;
    due_date: string;
    kind_label: string;
    status: 'pending' | 'overdue';
    status_label: string;
    date_label: string;
    amount_label: string;
    is_income: boolean;
    kind: PaymentKindValue;
    template_id: number;
    period: string;
    pay: OccurrencePay;
};

/** Button text by kind of scheduled payment. */
const PAY_LABEL: Record<PaymentKindValue, string> = {
    expense: 'Registrar pago',
    income: 'Registrar ingreso',
    contribution: 'Registrar aporte',
};

type Payment = CardPayment | OccurrencePayment;

/** Status as icon + text; the color never carries the meaning alone. */
function OccurrenceStatus({ payment }: { payment: OccurrencePayment }) {
    const overdue = payment.status === 'overdue';
    const Icon = overdue
        ? payment.is_income
            ? CircleHelp
            : CircleAlert
        : Clock;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-sm font-medium whitespace-nowrap',
                overdue
                    ? payment.is_income
                        ? 'border-warning-line bg-warning-subtle text-warning-fg'
                        : 'border-danger-line bg-danger-subtle text-danger-fg'
                    : 'border-accent-line bg-accent-subtle text-accent-fg',
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {payment.status_label}
        </span>
    );
}

function OccurrenceItem({ payment }: { payment: OccurrencePayment }) {
    const { openPay } = useMovementDialog();
    const label = PAY_LABEL[payment.kind];

    return (
        <li className="flex items-start gap-3 rounded-lg border border-border p-3">
            <CalendarClock
                className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <p className="font-medium">{payment.name}</p>
                    <OccurrenceStatus payment={payment} />
                </div>
                <p className="text-sm">
                    {payment.kind_label} · {payment.date_label}
                </p>
                <p className="text-sm text-muted-foreground">
                    Monto:{' '}
                    <span className="font-semibold text-foreground tabular-nums">
                        {payment.amount_label}
                    </span>
                </p>
                <Button
                    type="button"
                    variant="outline"
                    className="mt-2 min-h-11 md:min-h-9"
                    aria-label={`${label}: ${payment.name}`}
                    onClick={() =>
                        openPay(
                            {
                                template_id: payment.template_id,
                                period: payment.period,
                            },
                            payment.pay,
                        )
                    }
                >
                    <Wallet aria-hidden="true" />
                    {label}
                </Button>
            </div>
        </li>
    );
}

type Alert = {
    key: string;
    level: 'warning' | 'danger';
    title: string;
    message: string;
};

type Props = {
    months: ChartMonth[];
    expenses: {
        series: ChartSeries[];
        totals: ChartPoint[];
        has_data: boolean;
    };
    income: { totals: ChartPoint[]; has_data: boolean };
    payments: Payment[];
    alerts: Alert[];
    savings: {
        accounts: { id: number; name: string; balance_formatted: string }[];
        total_formatted: string;
        history: InvestmentPoint[];
    };
};

/** A card without billing rule: link to configure it. */
function NoRuleNotice() {
    return (
        <p className="text-sm text-muted-foreground">
            Sin calendario de pago.{' '}
            <Link
                href={accountsIndex()}
                className="inline-flex min-h-11 items-center font-medium text-accent-fg underline underline-offset-4 md:min-h-0"
            >
                Configurarlo en Cuentas y tarjetas
            </Link>
        </p>
    );
}

/**
 * Scrollable region with a maximum height: focusable (tabindex) so it can
 * be scrolled with the keyboard, named, and with a visible focus ring.
 */
function ScrollRegion({
    label,
    className,
    children,
}: {
    label: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            className={cn(
                'max-h-96 overflow-y-auto rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card',
                className,
            )}
        >
            {children}
        </div>
    );
}

function EmptyState({ children }: { children: string }) {
    return <p className="text-sm text-muted-foreground">{children}</p>;
}

const ALERT_STYLE = {
    warning: {
        icon: TriangleAlert,
        label: 'Aviso',
        className: 'border-warning-line bg-warning-subtle text-warning-fg',
    },
    danger: {
        icon: CircleAlert,
        label: 'Importante',
        className: 'border-danger-line bg-danger-subtle text-danger-fg',
    },
} as const;

export default function Dashboard({
    months,
    expenses,
    income,
    payments,
    alerts,
    savings,
}: Props) {
    const range = `${months[0].long_label} a ${months[months.length - 1].long_label}`;

    return (
        <>
            <Head title="General" />

            <div className="grid gap-4">
                {/* Row 1: the three charts, same height among them. */}
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <DashboardCard title="Gastos por mes y naturaleza">
                        <p className="-mt-2 text-sm text-muted-foreground">
                            Gastos netos de reembolsos.
                        </p>
                        {expenses.has_data ? (
                            <MonthlyBarChart
                                title="Gastos por mes y naturaleza"
                                description={`Barras apiladas de ${range}: cada barra es el total de gastos del mes, neto de reembolsos (un reembolso resta en el mes y la naturaleza del gasto original), dividido en necesario, gusto, imprevisto y, si existe, sin clasificar. Incluye compras con tarjeta; no incluye transferencias.`}
                                months={months}
                                series={expenses.series}
                                totals={expenses.totals}
                            />
                        ) : (
                            <EmptyState>
                                Aún no hay gastos en los últimos tres meses.
                            </EmptyState>
                        )}
                    </DashboardCard>
                    <DashboardCard title="Ingresos por mes">
                        {income.has_data ? (
                            <MonthlyBarChart
                                title="Ingresos por mes"
                                description={`Barras con el total de ingresos de cada mes, de ${range}. No incluye transferencias.`}
                                months={months}
                                series={[
                                    {
                                        key: 'income',
                                        label: 'Ingresos',
                                        values: income.totals,
                                    },
                                ]}
                                totals={income.totals}
                            />
                        ) : (
                            <EmptyState>
                                Aún no hay ingresos en los últimos tres meses.
                            </EmptyState>
                        )}
                    </DashboardCard>
                    <div className="grid md:col-span-2 xl:col-span-1">
                        <DashboardCard title="Ahorro / inversiones">
                            {savings.accounts.length === 0 ? (
                                <EmptyState>
                                    No tienes cuentas de inversión o fideicomiso
                                    activas.
                                </EmptyState>
                            ) : (
                                <>
                                    {savings.history.length > 0 && (
                                        <InvestmentLineChart
                                            title="Total de inversiones por mes"
                                            description={`Línea con puntos del total de las cuentas de inversión activas al cierre de cada mes, de ${savings.history[0].long_label} a ${savings.history[savings.history.length - 1].long_label}; el mes actual usa el saldo de hoy.`}
                                            points={savings.history}
                                        />
                                    )}
                                    {savings.history.length === 1 && (
                                        <p className="text-sm text-muted-foreground">
                                            Aún hay un solo mes de historial.
                                        </p>
                                    )}
                                    <ScrollRegion
                                        label="Saldos por cuenta de inversión"
                                        className="max-h-48"
                                    >
                                        <dl className="grid gap-2 text-sm">
                                            {savings.accounts.map((account) => (
                                                <div
                                                    key={account.id}
                                                    className="flex items-center justify-between gap-3"
                                                >
                                                    <dt className="flex min-w-0 items-center gap-2">
                                                        <PiggyBank
                                                            className="size-4 shrink-0 text-muted-foreground"
                                                            aria-hidden="true"
                                                        />
                                                        <span className="truncate">
                                                            {account.name}
                                                        </span>
                                                    </dt>
                                                    <dd className="tabular-nums">
                                                        {
                                                            account.balance_formatted
                                                        }
                                                    </dd>
                                                </div>
                                            ))}
                                            <div className="flex items-center justify-between gap-3 border-t border-border pt-2 font-semibold">
                                                <dt>Total</dt>
                                                <dd className="tabular-nums">
                                                    {savings.total_formatted}
                                                </dd>
                                            </div>
                                        </dl>
                                    </ScrollRegion>
                                </>
                            )}
                        </DashboardCard>
                    </div>
                </div>

                {/* Row 2: alerts (1/3) and upcoming payments (2/3); neither
                    stretches to its neighbour. */}
                <div className="grid items-start gap-4 lg:grid-cols-3">
                    <DashboardCard title="Alertas">
                        {alerts.length === 0 ? (
                            <EmptyState>No hay alertas.</EmptyState>
                        ) : (
                            <ScrollRegion label="Lista de alertas">
                                <ul className="grid gap-3">
                                    {alerts.map((alert) => {
                                        const style = ALERT_STYLE[alert.level];
                                        const Icon = style.icon;

                                        return (
                                            <li
                                                key={alert.key}
                                                className={cn(
                                                    'flex items-start gap-3 rounded-lg border p-3 text-sm',
                                                    style.className,
                                                )}
                                            >
                                                <Icon
                                                    className="mt-0.5 size-5 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <div>
                                                    <p className="font-semibold">
                                                        <span className="sr-only">
                                                            {style.label}:{' '}
                                                        </span>
                                                        {alert.title}
                                                    </p>
                                                    <p>{alert.message}</p>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </ScrollRegion>
                        )}
                    </DashboardCard>
                    <div className="lg:col-span-2">
                        <DashboardCard title="Pagos próximos">
                            {payments.length === 0 ? (
                                <EmptyState>
                                    No tienes tarjetas de crédito activas ni
                                    pagos programados pendientes.
                                </EmptyState>
                            ) : (
                                <ScrollRegion label="Lista de pagos próximos">
                                    <ul className="grid gap-3 xl:grid-cols-2">
                                        {payments.map((payment) =>
                                            payment.type === 'occurrence' ? (
                                                <OccurrenceItem
                                                    key={payment.key}
                                                    payment={payment}
                                                />
                                            ) : (
                                                <li
                                                    key={payment.key}
                                                    className="flex items-start gap-3 rounded-lg border border-border p-3"
                                                >
                                                    <CreditCard
                                                        className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                                        aria-hidden="true"
                                                    />
                                                    <div className="min-w-0 flex-1">
                                                        <p className="font-medium">
                                                            {payment.name}
                                                        </p>
                                                        {!payment.has_debt ? (
                                                            <>
                                                                <p className="text-sm">
                                                                    Sin pago
                                                                    pendiente
                                                                </p>
                                                                {payment.debt_label ===
                                                                    'Saldo a favor' && (
                                                                    <p className="text-sm text-muted-foreground">
                                                                        Saldo a
                                                                        favor:{' '}
                                                                        <span className="font-semibold text-foreground tabular-nums">
                                                                            {
                                                                                payment.debt_formatted
                                                                            }
                                                                        </span>
                                                                    </p>
                                                                )}
                                                                {!payment.has_rule && (
                                                                    <NoRuleNotice />
                                                                )}
                                                            </>
                                                        ) : payment.has_rule ? (
                                                            <>
                                                                <p className="text-sm">
                                                                    {
                                                                        payment.days_label
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        payment.due_label
                                                                    }
                                                                </p>
                                                                <p className="text-sm text-muted-foreground">
                                                                    {
                                                                        payment.debt_label
                                                                    }
                                                                    :{' '}
                                                                    <span className="font-semibold text-foreground tabular-nums">
                                                                        {
                                                                            payment.debt_formatted
                                                                        }
                                                                    </span>
                                                                </p>
                                                            </>
                                                        ) : (
                                                            <NoRuleNotice />
                                                        )}
                                                    </div>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </ScrollRegion>
                            )}
                            {payments.some(
                                (payment) => payment.type === 'card',
                            ) && (
                                <p className="text-xs text-muted-foreground">
                                    La deuda actual es el saldo de hoy de la
                                    tarjeta, no el monto del estado de cuenta.
                                </p>
                            )}
                            <Link
                                href={scheduledIndex()}
                                className="inline-flex min-h-11 items-center rounded-md text-sm font-medium text-accent-fg underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-ring md:min-h-0"
                            >
                                Ver todos los pagos programados
                            </Link>
                        </DashboardCard>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    title: 'General',
    showNewMovement: true,
};
