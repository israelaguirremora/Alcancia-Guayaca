<?php

namespace App\Http\Requests\Finance;

use App\Finance\FinanceClock;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\TransactionService;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\Account;
use App\Rules\MoneyAmount;
use App\Rules\OwnedRecord;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared rules of the refund form. Field errors are reported here;
 * TransactionService revalidates everything and stays the authority (its
 * errors become a general form error). Every id is checked against the
 * current owner: an id of another user gets the same error as a missing one.
 */
abstract class RefundRequest extends FormRequest
{
    use SpanishValidationMessages {
        messages as spanishMessages;
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', new OwnedRecord(Account::class), $this->activeAccount(...)],
            'amount' => ['required', new MoneyAmount, $this->positiveAmount(...)],
            'occurred_on' => ['required', 'date_format:Y-m-d', $this->notInTheFuture(...)],
            'note' => ['nullable', 'string', 'max:'.TransactionService::NOTE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function messages(): array
    {
        return [
            ...$this->spanishMessages(),
            'date_format' => 'El campo :attribute debe ser una fecha válida (AAAA-MM-DD).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'refund_of_id' => 'gasto que se reembolsa',
            'account_id' => 'se devuelve a',
            'amount' => 'monto',
            'occurred_on' => 'fecha',
            'note' => 'nota',
        ];
    }

    public function account(): Account
    {
        return Account::findOrFail($this->validated('account_id'));
    }

    public function amount(): Money
    {
        return Money::parse($this->validated('amount'));
    }

    public function occurredOn(): string
    {
        return $this->validated('occurred_on');
    }

    public function note(): ?string
    {
        return $this->validated('note');
    }

    private function activeAccount(string $attribute, mixed $value, Closure $fail): void
    {
        $account = is_numeric($value) ? Account::find((int) $value) : null;

        if ($account?->isArchived()) {
            $fail("La cuenta \"{$account->name}\" está archivada.");
        }
    }

    private function positiveAmount(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            if (is_string($value) && ! Money::parse($value)->isPositive()) {
                $fail('El monto debe ser mayor que cero.');
            }
        } catch (FinanceException) {
            // Malformed amounts are reported by MoneyAmount.
        }
    }

    private function notInTheFuture(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            if (is_string($value) && FinanceClock::toDate($value)->greaterThan(FinanceClock::today())) {
                $fail('No se pueden registrar movimientos con fecha futura.');
            }
        } catch (FinanceException) {
            // Malformed dates are reported by date_format.
        }
    }
}
