<?php

namespace App\Demo;

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceClock;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Account;
use App\Models\Category;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Invented demo data for local development only ("Demo …" names, no real
 * data), for the current owner (`demo:sembrar {correo}` runs it with
 * Owner::actAs). Additive and idempotent per user, in two independent
 * blocks that never delete anything.
 *
 * - Accounts, categories and movements: skipped when "Demo …" accounts exist.
 * - Scheduled payments: skipped when "Demo …" templates exist; aborts when
 *   the demo accounts are missing. One template is due yesterday so there is
 *   an overdue occurrence (on the 1st of a month it is due today instead).
 * - Refunds: skipped when "Demo …" refunds exist; aborts when the demo
 *   accounts or expenses are missing. A partial refund of this month's
 *   market expense and a full refund, last month, of the cinema expense of
 *   two months ago (a refund that spans months).
 */
class DemoData
{
    public function __construct(
        private AccountService $accounts,
        private CategoryService $categories,
        private TransactionService $movements,
        private ScheduledPaymentService $scheduled,
    ) {}

    /**
     * Create the demo data of the current owner. Returns what was done, in
     * Spanish, for the console.
     *
     * @return list<string>
     */
    public function seed(): array
    {
        $messages = [];

        if (Account::query()->where('name', 'like', 'Demo %')->exists()) {
            $messages[] = 'Ya existen cuentas «Demo …»: no se crean cuentas, categorías ni movimientos.';
        } else {
            DB::transaction(fn () => $this->seedMovements());
            $messages[] = 'Cuentas, categorías y movimientos de demostración creados.';
        }

        if (PaymentTemplate::query()->where('name', 'like', 'Demo %')->exists()) {
            $messages[] = 'Ya existen plantillas «Demo …»: no se crean pagos programados.';
        } else {
            DB::transaction(fn () => $this->seedScheduled());
            $messages[] = 'Pagos programados de demostración creados.';
        }

        if (Transaction::query()->ofType(TransactionType::Refund)->where('note', 'like', 'Demo %')->exists()) {
            $messages[] = 'Ya existen reembolsos «Demo …»: no se crean reembolsos.';
        } else {
            DB::transaction(fn () => $this->seedRefunds());
            $messages[] = 'Reembolsos de demostración creados.';
        }

        return $messages;
    }

    /**
     * A partial refund (this month) and a refund that spans months (last
     * month, of an expense of two months ago), through TransactionService.
     */
    private function seedRefunds(): void
    {
        $missing = 'No se crearon reembolsos.';
        $cash = $this->demoAccount('Demo Efectivo', $missing);
        $card = $this->demoAccount('Demo Tarjeta', $missing);

        $expense = fn (string $note, string $direction) => Transaction::query()
            ->ofType(TransactionType::Expense)
            ->where('note', $note)
            ->orderBy('occurred_on', $direction)
            ->orderBy('id', $direction)
            ->first()
            ?? throw new RuntimeException("Falta el gasto de demostración «{$note}». {$missing}");

        $market = $expense('Demo mercado', 'desc');
        $cinema = $expense('Demo cine', 'asc');

        try {
            $this->movements->recordRefund($market, $cash, Money::parse('20'), FinanceClock::today(), 'Demo reembolso parcial del mercado');
            $this->movements->recordRefund($cinema, $card, Money::parse('18.50'), $this->day(1, 2), 'Demo reembolso del cine');
        } catch (FinanceException $exception) {
            throw new RuntimeException("No se pudieron crear los reembolsos de demostración: {$exception->getMessage()}");
        }
    }

    /**
     * The active demo account with this name. Aborts saying whether it is
     * archived or missing; never unarchives anything.
     */
    private function demoAccount(string $name, string $notCreated): Account
    {
        $account = Account::query()->active()->where('name', $name)->first();

        if ($account !== null) {
            return $account;
        }

        if (Account::query()->archived()->where('name', $name)->exists()) {
            throw new RuntimeException("La cuenta de demostración «{$name}» está archivada: desarchívala o borra las cuentas «Demo …» de este usuario para que se vuelvan a crear. {$notCreated}");
        }

        throw new RuntimeException("Falta la cuenta de demostración «{$name}»: créala a mano o borra las cuentas «Demo …» de este usuario para que se vuelvan a crear. {$notCreated}");
    }

    /**
     * Templates of every kind, a payment (history with verdict), a skipped
     * occurrence and an overdue one. Everything goes through the services.
     */
    private function seedScheduled(): void
    {
        $accounts = [];

        foreach (['Demo Ahorros', 'Demo Corriente', 'Demo Inversión', 'Demo Tarjeta'] as $name) {
            $accounts[$name] = $this->demoAccount($name, 'No se crearon pagos programados.');
        }

        $today = FinanceClock::today();
        $month = $today->startOfMonth()->toDateString();
        $home = Category::query()->active()->where('name', 'Demo Hogar')->first();
        $salary = Category::query()->active()->where('name', 'Demo Sueldo')->first();

        $template = fn (string $name, string $kind, int $from, int $to, string $amount, array $extra = []) => $this->scheduled->create(new TemplateData(...[
            'name' => $name,
            'kind' => $kind,
            'recurrence' => 'monthly',
            'startsOn' => $month,
            'dayFrom' => $from,
            'dayTo' => $to,
            'durationValue' => null,
            'durationUnit' => null,
            'amountMode' => 'fixed',
            'amountMin' => Money::parse($amount),
            'amountMax' => null,
            ...$extra,
        ]));

        $water = $template('Demo Agua', 'expense', 15, 15, '40', [
            'amountMode' => 'range', 'amountMax' => Money::parse('50'),
            'account' => $accounts['Demo Corriente'], 'category' => $home, 'nature' => Nature::Necessary->value,
        ]);
        $template('Demo Universidad', 'expense', 5, 5, '250', [
            'durationValue' => 4, 'durationUnit' => 'months', 'account' => $accounts['Demo Ahorros'], 'nature' => Nature::Necessary->value,
        ]);
        $template('Demo Quincena', 'income', 14, 17, '600', ['account' => $accounts['Demo Corriente'], 'category' => $salary]);
        $template('Demo Sueldo', 'income', 29, 31, '1200', ['account' => $accounts['Demo Corriente'], 'category' => $salary]);
        $contribution = $template('Demo Aporte', 'contribution', 20, 20, '100', ['account' => $accounts['Demo Inversión']]);
        $template('Demo Seguro tarjeta', 'expense', 4, 4, '12.90', [
            'account' => $accounts['Demo Tarjeta'], 'nature' => Nature::Necessary->value,
        ]);

        // Due yesterday: overdue (on the 1st of a month it is due today, so pending).
        $yesterday = max(1, $today->day - 1);
        $template('Demo Internet', 'expense', $yesterday, $yesterday, '35', [
            'account' => $accounts['Demo Corriente'], 'nature' => Nature::Necessary->value,
        ]);

        $this->scheduled->pay($water, $month, new PaymentInput(
            Money::parse('47.30'), $today, account: $accounts['Demo Corriente'], category: $home, nature: Nature::Necessary, note: 'Demo pago del agua',
        ));
        $this->scheduled->skip($contribution, $month, 'Demo aporte omitido este mes');
    }

    private function seedMovements(): void
    {
        // Accounts opened with enough balance for the rules on negative balances.
        $savings = $this->accounts->create('Demo Ahorros', AccountType::Savings, Money::parse('3000'));
        $checking = $this->accounts->create('Demo Corriente', AccountType::Checking, Money::parse('800'));
        $cash = $this->accounts->create('Demo Efectivo', AccountType::Cash, Money::parse('400'));
        $investment = $this->accounts->create('Demo Inversión', AccountType::Investment, Money::parse('2000'));
        $card = $this->accounts->create('Demo Tarjeta', AccountType::CreditCard, Money::parse('0'), null, 4, 19, 5);

        $food = $this->category('Demo Comida', CategoryKind::Expense);
        $transport = $this->category('Demo Transporte', CategoryKind::Expense);
        $home = $this->category('Demo Hogar', CategoryKind::Expense);
        $power = $this->category('Demo Luz', CategoryKind::Expense, $home);
        $leisure = $this->category('Demo Ocio', CategoryKind::Expense);
        $health = $this->category('Demo Salud', CategoryKind::Expense);
        $salary = $this->category('Demo Sueldo', CategoryKind::Income);
        $extra = $this->category('Demo Extra', CategoryKind::Income);

        // Three months: two months ago, last month and the current month.
        foreach ([2, 1, 0] as $monthsAgo) {
            $this->movements->recordIncome($checking, $salary, Money::parse('1200'), $this->day($monthsAgo, 1), 'Demo sueldo mensual');

            $this->movements->recordExpense($cash, $food, Money::parse('85.40'), $this->day($monthsAgo, 3), Nature::Necessary, 'Demo mercado');
            $this->movements->recordExpense($checking, $transport, Money::parse('32'), $this->day($monthsAgo, 5), Nature::Necessary);
            $this->movements->recordExpense($checking, $power, Money::parse('41.75'), $this->day($monthsAgo, 8), Nature::Necessary);
            $this->movements->recordExpense($card, $leisure, Money::parse('18.50'), $this->day($monthsAgo, 10), Nature::Want, 'Demo cine');
            $this->movements->recordExpense($card, $food, Money::parse('27.30'), $this->day($monthsAgo, 14), Nature::Want, 'Demo restaurante');
        }

        $this->movements->recordExpense($savings, $health, Money::parse('60'), $this->day(2, 20), Nature::Unforeseen, 'Demo farmacia');
        $this->movements->recordExpense($checking, $home, Money::parse('120'), $this->day(1, 22), Nature::Unforeseen, 'Demo reparación');

        // One expense without nature and one without category.
        $this->movements->recordExpense($cash, $food, Money::parse('12.80'), $this->day(1, 12), null, 'Demo sin naturaleza');
        $this->movements->recordExpense($checking, null, Money::parse('15'), $this->day(0, 2), Nature::Want, 'Demo sin categoría');

        // Extra income, a transfer, the card payment and an investment contribution.
        $this->movements->recordIncome($savings, $extra, Money::parse('150'), $this->day(1, 16), 'Demo trabajo extra');
        $this->movements->recordTransfer($savings, $cash, Money::parse('100'), $this->day(1, 17), 'Demo retiro');
        // The card payment carries a transfer fee (its own expense row).
        $this->movements->recordTransfer($checking, $card, Money::parse('91.60'), $this->day(1, 19), 'Demo pago de tarjeta', Money::parse('0.25'));
        $this->movements->recordTransfer($savings, $investment, Money::parse('500'), $this->day(1, 25), 'Demo aporte');
    }

    private function category(string $name, CategoryKind $kind, ?Category $parent = null): Category
    {
        return $this->categories->create($name, $kind, $parent);
    }

    /**
     * A day of a month relative to today (day clamped to the month's length),
     * never in the future.
     */
    private function day(int $monthsAgo, int $day): string
    {
        $today = FinanceClock::today();
        $month = $today->startOfMonth()->subMonthsNoOverflow($monthsAgo);
        $date = $month->setDay(min($day, $month->daysInMonth));

        return ($date->greaterThan($today) ? $today : $date)->toDateString();
    }
}
