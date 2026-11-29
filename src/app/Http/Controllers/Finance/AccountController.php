<?php

namespace App\Http\Controllers\Finance;

use App\Finance\AccountService;
use App\Finance\CardBillingService;
use App\Finance\FinanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreAccountRequest;
use App\Http\Requests\Finance\UpdateAccountRequest;
use App\Models\Account;
use App\Presenters\AccountPresenter;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(
        private AccountService $accounts,
        private CardBillingService $billing,
    ) {}

    public function index(AccountPresenter $presenter): Response
    {
        return Inertia::render('accounts/index', $presenter->index());
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            $this->accounts->create(
                $request->validated('name'),
                $request->accountType(),
                $request->openingBalance(),
                $request->countsAsAvailable(),
                $this->optionalInt($request->validated('cutoff_day')),
                $this->optionalInt($request->validated('payment_due_day')),
                $this->optionalInt($request->validated('alert_days_before')),
            );
        }, 'Cuenta creada.');
    }

    public function update(UpdateAccountRequest $request, Account $account): RedirectResponse
    {
        return $this->attempt(function () use ($request, $account) {
            DB::transaction(function () use ($request, $account) {
                $this->accounts->rename($account, $request->validated('name'));

                if (! $account->isCreditCard()) {
                    $this->accounts->setCountsAsAvailable($account, filter_var($request->validated('counts_as_available'), FILTER_VALIDATE_BOOL));

                    return;
                }

                $cutoff = (int) $request->validated('cutoff_day');
                $due = (int) $request->validated('payment_due_day');
                $alert = (int) $request->validated('alert_days_before');

                // Only schedule a change when the values differ from the rule that
                // would be in force next month.
                $next = $this->billing->ruleOn($account, $this->billing->nextChangeEffectiveFrom());

                if ($next === null || $next->cutoff_day !== $cutoff || $next->payment_due_day !== $due || $next->alert_days_before !== $alert) {
                    $this->billing->scheduleChange($account, $cutoff, $due, $alert);
                }
            });
        }, 'Cuenta actualizada.');
    }

    public function archive(Account $account): RedirectResponse
    {
        return $this->attempt(fn () => $this->accounts->archive($account), 'Cuenta archivada.');
    }

    public function unarchive(Account $account): RedirectResponse
    {
        return $this->attempt(fn () => $this->accounts->unarchive($account), 'Cuenta desarchivada.');
    }

    /**
     * Run a domain action; a FinanceException becomes a general form error.
     */
    private function attempt(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (FinanceException $exception) {
            return back()->withErrors(['form' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $success]);

        return to_route('accounts.index');
    }

    private function optionalInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
