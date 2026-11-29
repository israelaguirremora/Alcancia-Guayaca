<?php

namespace Database\Seeders;

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceClock;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Models\Account;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Invented demo data for local development only ("Demo …" names, no real
 * data). Additive and idempotent: does nothing when "Demo …" accounts
 * already exist, and never deletes anything. Not part of DatabaseSeeder.
 *
 * Run with: ./dev artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function __construct(
        private AccountService $accounts,
        private CategoryService $categories,
        private TransactionService $movements,
    ) {}

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoDataSeeder solo se ejecuta en el entorno local (entorno actual: '.app()->environment().').');
        }

        if (Account::query()->where('name', 'like', 'Demo %')->exists()) {
            $this->command?->info('Ya existen cuentas «Demo …»: no se crea nada.');

            return;
        }

        DB::transaction(fn () => $this->seed());

        $this->command?->info('Datos de demostración creados.');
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
