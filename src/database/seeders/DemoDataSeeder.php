<?php

namespace Database\Seeders;

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceClock;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Models\Account;
use App\Models\Category;
use App\Models\PaymentTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Invented demo data for local development only ("Demo …" names, no real
 * data). Additive and idempotent, in two independent blocks that never
 * delete anything. Not part of DatabaseSeeder.
 *
 * - Accounts, categories and movements: skipped when "Demo …" accounts exist.
 * - Scheduled payments: skipped when "Demo …" templates exist; aborts when
 *   the demo accounts are missing. One template is due yesterday so there is
 *   an overdue occurrence (on the 1st of a month it is due today instead).
 *
 * Run with: ./dev artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function __construct(
        private AccountService $accounts,
        private CategoryService $categories,
        private TransactionService $movements,
        private ScheduledPaymentService $scheduled,
    ) {}

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoDataSeeder solo se ejecuta en el entorno local (entorno actual: '.app()->environment().').');
        }

        if (Account::query()->where('name', 'like', 'Demo %')->exists()) {
            $this->command?->info('Ya existen cuentas «Demo …»: no se crean cuentas, categorías ni movimientos.');
        } else {
            DB::transaction(fn () => $this->seed());
            $this->command?->info('Datos de demostración creados.');
        }

        if (PaymentTemplate::query()->where('name', 'like', 'Demo %')->exists()) {
            $this->command?->info('Ya existen plantillas «Demo …»: no se crean pagos programados.');

            return;
        }

        DB::transaction(fn () => $this->seedScheduled());
        $this->command?->info('Pagos programados de demostración creados.');
    }

    /**
     * Templates of every kind, a payment (history with verdict), a skipped
     * occurrence and an overdue one. Everything goes through the services.
     */
    private function seedScheduled(): void
    {
        $accounts = [];

        foreach (['Demo Ahorros', 'Demo Corriente', 'Demo Inversión', 'Demo Tarjeta'] as $name) {
            $accounts[$name] = Account::query()->active()->where('name', $name)->first()
                ?? throw new RuntimeException("Falta la cuenta de demostración «{$name}»: ejecuta primero el seeder con una base sin cuentas «Demo …» o créala a mano. No se crearon pagos programados.");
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

    private function seed(): void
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
        $this->movements->recordTransfer($checking, $card, Money::parse('91.60'), $this->day(1, 19), 'Demo pago de tarjeta');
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
