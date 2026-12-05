<?php

namespace App\Http\Controllers\Finance;

use App\Finance\FinanceException;
use App\Finance\TransactionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\MovementRequest;
use App\Http\Requests\Finance\StoreMovementRequest;
use App\Http\Requests\Finance\UpdateMovementRequest;
use App\Models\Transaction;
use App\Presenters\MovementPresenter;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MovementController extends Controller
{
    public function __construct(private TransactionService $movements) {}

    public function index(Request $request, MovementPresenter $presenter): Response
    {
        $month = $request->query('mes');
        $account = $request->query('cuenta');

        return Inertia::render('movements/index', $presenter->index(
            is_string($month) ? $month : null,
            is_string($account) ? $account : null,
        ));
    }

    public function store(StoreMovementRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            match ($request->movementType()) {
                MovementRequest::EXPENSE => $this->movements->recordExpense(
                    $request->account(), $request->category(), $request->amount(),
                    $request->occurredOn(), $request->nature(), $request->note(),
                ),
                MovementRequest::INCOME => $this->movements->recordIncome(
                    $request->account(), $request->category(), $request->amount(),
                    $request->occurredOn(), $request->note(),
                ),
                MovementRequest::TRANSFER => $this->movements->recordTransfer(
                    $request->fromAccount(), $request->toAccount(), $request->amount(),
                    $request->occurredOn(), $request->note(), $request->fee(),
                ),
            };
        }, 'Movimiento registrado.');
    }

    public function update(UpdateMovementRequest $request, Transaction $transaction): RedirectResponse
    {
        return $this->attempt(function () use ($request, $transaction) {
            if ($transaction->isTransfer()) {
                $this->movements->updateTransfer(
                    $transaction, $request->fromAccount(), $request->toAccount(),
                    $request->amount(), $request->occurredOn(), $request->note(), $request->fee(),
                );

                return;
            }

            $this->movements->update(
                $transaction, $request->account(), $request->category(), $request->amount(),
                $request->occurredOn(), $request->nature(), $request->note(), $request->fee(),
            );
        }, 'Movimiento actualizado.');
    }

    public function destroy(Transaction $transaction): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->movements->delete($transaction),
            $transaction->isTransfer() ? 'Transferencia eliminada.' : 'Movimiento eliminado.',
        );
    }

    /**
     * Run a domain action; a FinanceException becomes a general form error.
     * Redirects back so the page the form was opened from is refreshed.
     */
    private function attempt(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (FinanceException $exception) {
            return back()->withErrors(['form' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $success]);

        return back();
    }
}
