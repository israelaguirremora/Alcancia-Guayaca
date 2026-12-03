<?php

namespace App\Http\Controllers\Finance;

use App\Finance\FinanceException;
use App\Finance\ScheduledPaymentService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Scheduled\AdjustOccurrenceRequest;
use App\Http\Requests\Finance\Scheduled\PayOccurrenceRequest;
use App\Http\Requests\Finance\Scheduled\SkipOccurrenceRequest;
use App\Http\Requests\Finance\Scheduled\StoreTemplateRequest;
use App\Http\Requests\Finance\Scheduled\UpdateTemplateRequest;
use App\Models\PaymentTemplate;
use App\Presenters\ScheduledPaymentPresenter;
use Closure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Pagos programados": templates and their occurrences. The {period} route
 * parameter is a month (YYYY-MM).
 */
class ScheduledPaymentController extends Controller
{
    public function __construct(private ScheduledPaymentService $scheduled) {}

    public function index(ScheduledPaymentPresenter $presenter): Response
    {
        return Inertia::render('scheduled/index', $presenter->index());
    }

    public function storeTemplate(StoreTemplateRequest $request): RedirectResponse
    {
        return $this->attempt(fn () => $this->scheduled->create($request->templateInput()), 'Plantilla creada.');
    }

    public function updateTemplate(UpdateTemplateRequest $request, PaymentTemplate $template): RedirectResponse
    {
        return $this->attempt(fn () => $this->scheduled->update($template, $request->templateInput()), 'Plantilla actualizada. Los cambios rigen desde este mes.');
    }

    public function archiveTemplate(PaymentTemplate $template): RedirectResponse
    {
        return $this->attempt(fn () => $this->scheduled->archive($template), 'Plantilla archivada.');
    }

    public function destroyTemplate(PaymentTemplate $template): RedirectResponse
    {
        return $this->attempt(fn () => $this->scheduled->delete($template), 'Plantilla borrada.');
    }

    public function skip(SkipOccurrenceRequest $request, PaymentTemplate $template, string $period): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->scheduled->skip($template, $this->periodDate($period), $request->validated('note')),
            'Ocurrencia omitida.',
        );
    }

    public function unskip(PaymentTemplate $template, string $period): RedirectResponse
    {
        return $this->attempt(fn () => $this->scheduled->unskip($template, $this->periodDate($period)), 'Ocurrencia reactivada.');
    }

    public function adjust(AdjustOccurrenceRequest $request, PaymentTemplate $template, string $period): RedirectResponse
    {
        return $this->attempt(fn () => $this->scheduled->adjust(
            $template,
            $this->periodDate($period),
            $request->validated('due_on'),
            $request->amountMin(),
            $request->amountMax(),
            $request->validated('note'),
        ), 'Ocurrencia ajustada.');
    }

    public function pay(PayOccurrenceRequest $request, PaymentTemplate $template, string $period): RedirectResponse
    {
        try {
            $result = $this->scheduled->pay($template, $this->periodDate($period), $request->paymentInput());
        } catch (FinanceException $exception) {
            return back()->withErrors(['form' => $exception->getMessage()])->withInput();
        }

        // Out of range is a notice, never a block.
        Inertia::flash('toast', [
            'type' => $result->verdict->isOutOfRange() ? 'warning' : 'success',
            'message' => 'Pago registrado. '.$result->verdict->message,
        ]);

        return back();
    }

    private function periodDate(string $period): string
    {
        return $period.'-01';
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

        return back();
    }
}
