<?php

namespace App\Http\Requests\Finance;

use App\Finance\CategoryKind;
use App\Finance\FinanceClock;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\Account;
use App\Models\Category;
use App\Rules\MoneyAmount;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared rules of the movement form (expense, income, transfer). Field
 * errors are reported here; TransactionService revalidates everything and
 * stays the authority (its errors become a general form error).
 */
abstract class MovementRequest extends FormRequest
{
    use SpanishValidationMessages {
        messages as spanishMessages;
    }

    public const EXPENSE = 'expense';

    public const INCOME = 'income';

    public const TRANSFER = 'transfer';

    /** @var array<int, Account|null> */
    private array $accountCache = [];

    /**
     * expense, income or transfer.
     */
    abstract public function movementType(): ?string;

    /**
     * Whether this form takes a transfer fee. By default only transfers;
     * paying an occurrence and editing an expense that paid one widen it.
     */
    protected function feeAllowed(): bool
    {
        return $this->movementType() === self::TRANSFER;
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
        $type = $this->movementType();

        $rules = [
            'amount' => ['required', new MoneyAmount, $this->positiveAmount(...)],
            'occurred_on' => ['required', 'date_format:Y-m-d', $this->notInTheFuture(...)],
            'note' => ['nullable', 'string', 'max:'.TransactionService::NOTE_MAX_LENGTH],
            // Empty or zero: no fee.
            'fee' => $this->feeAllowed() ? ['nullable', new MoneyAmount] : ['prohibited'],
        ];

        if ($type === self::TRANSFER) {
            return $rules + [
                'from_account_id' => ['required', 'integer', $this->activeAccount(...), $this->fromNotCard(...)],
                'to_account_id' => ['required', 'integer', 'different:from_account_id', $this->activeAccount(...)],
                'account_id' => ['prohibited'],
                'category_id' => ['prohibited'],
                'nature' => ['prohibited'],
            ];
        }

        return $rules + [
            'account_id' => array_filter([
                'required',
                'integer',
                $this->activeAccount(...),
                $type === self::INCOME ? $this->incomeNotCard(...) : null,
            ]),
            'category_id' => ['nullable', 'integer', $this->categoryOfKind(...)],
            'nature' => $type === self::EXPENSE ? ['required', Rule::enum(Nature::class)] : ['prohibited'],
            'from_account_id' => ['prohibited'],
            'to_account_id' => ['prohibited'],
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
            'to_account_id.different' => 'La cuenta de origen y la de destino deben ser distintas.',
            'nature.required' => 'Elige la naturaleza del gasto: necesario, gusto o imprevisto.',
            'fee.prohibited' => TransactionService::FEE_NOT_ALLOWED,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => 'tipo',
            'amount' => 'monto',
            'occurred_on' => 'fecha',
            'note' => 'nota',
            'account_id' => $this->movementType() === self::INCOME ? 'depositado en' : 'pagado con',
            'from_account_id' => 'desde',
            'to_account_id' => 'hacia',
            'category_id' => 'categoría',
            'nature' => 'naturaleza',
            'fee' => 'comisión de transferencia',
        ];
    }

    public function amount(): Money
    {
        return Money::parse($this->validated('amount'));
    }

    /**
     * The transfer fee, or null when empty, zero or not allowed.
     */
    public function fee(): ?Money
    {
        $value = $this->feeAllowed() ? $this->validated('fee') : null;

        if ($value === null) {
            return null;
        }

        $fee = Money::parse($value);

        return $fee->isPositive() ? $fee : null;
    }

    public function occurredOn(): string
    {
        return $this->validated('occurred_on');
    }

    public function note(): ?string
    {
        return $this->validated('note');
    }

    public function account(): Account
    {
        return $this->findAccount($this->validated('account_id'));
    }

    public function fromAccount(): Account
    {
        return $this->findAccount($this->validated('from_account_id'));
    }

    public function toAccount(): Account
    {
        return $this->findAccount($this->validated('to_account_id'));
    }

    public function category(): ?Category
    {
        $id = $this->validated('category_id');

        return $id === null ? null : Category::findOrFail($id);
    }

    public function nature(): ?Nature
    {
        $value = $this->validated('nature');

        return $value === null ? null : Nature::from($value);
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

    private function activeAccount(string $attribute, mixed $value, Closure $fail): void
    {
        $account = $this->lookupAccount($value);

        if ($account === null) {
            $fail('El valor seleccionado en :attribute no existe.');
        } elseif ($account->isArchived()) {
            $fail("La cuenta \"{$account->name}\" está archivada.");
        }
    }

    private function fromNotCard(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->lookupAccount($value)?->isCreditCard()) {
            $fail('No se permiten transferencias desde una tarjeta de crédito.');
        }
    }

    private function incomeNotCard(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->lookupAccount($value)?->isCreditCard()) {
            $fail('Un ingreso se deposita en una cuenta, no en una tarjeta de crédito.');
        }
    }

    private function categoryOfKind(string $attribute, mixed $value, Closure $fail): void
    {
        $category = is_numeric($value) ? Category::find((int) $value) : null;

        if ($category === null) {
            $fail('El valor seleccionado en :attribute no existe.');

            return;
        }

        if ($category->isArchived()) {
            $fail("La categoría \"{$category->name}\" está archivada.");

            return;
        }

        $expected = $this->movementType() === self::INCOME ? CategoryKind::Income : CategoryKind::Expense;

        if ($category->kind !== $expected) {
            $fail("La categoría \"{$category->name}\" es de {$category->kind->label()} y no corresponde a este movimiento.");
        }
    }

    private function lookupAccount(mixed $value): ?Account
    {
        if (! is_numeric($value)) {
            return null;
        }

        $id = (int) $value;

        if (! array_key_exists($id, $this->accountCache)) {
            $this->accountCache[$id] = Account::find($id);
        }

        return $this->accountCache[$id];
    }

    private function findAccount(mixed $value): Account
    {
        return $this->lookupAccount($value) ?? Account::findOrFail($value);
    }
}
