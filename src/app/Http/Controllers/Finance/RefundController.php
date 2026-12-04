<?php

namespace App\Http\Controllers\Finance;

use App\Finance\FinanceException;
use App\Finance\TransactionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreRefundRequest;
use App\Http\Requests\Finance\UpdateRefundRequest;
use App\Models\Transaction;
use App\Presenters\RefundPresenter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Refunds of expenses. Deleting a refund goes through movements.destroy.
 */
class RefundController extends Controller
{
    public function __construct(private TransactionService $movements) {}

    /**
     * Expenses that can still be refunded, for the search of the "Reembolso" tab.
     */
    public function candidates(Request $request, RefundPresenter $presenter): JsonResponse
    {
        $search = $request->query('q');

        return response()->json([
            'expenses' => $presenter->candidates(is_string($search) ? $search : null),
        ]);
    }

    public function store(StoreRefundRequest $request): RedirectResponse
    {
        return $this->attempt(fn () => $this->movements->recordRefund(
            $request->expense(), $request->account(), $request->amount(),
            $request->occurredOn(), $request->note(),
        ), 'Reembolso registrado.');
    }

    public function update(UpdateRefundRequest $request, Transaction $transaction): RedirectResponse
    {
        return $this->attempt(fn () => $this->movements->updateRefund(
            $transaction, $request->account(), $request->amount(),
            $request->occurredOn(), $request->note(),
        ), 'Reembolso actualizado.');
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
