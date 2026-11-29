<?php

namespace App\Http\Requests\Finance;

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\Money;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Rules\MoneyAmount;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    use SpanishValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $card = AccountType::CreditCard->value;

        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueName(...)],
            'type' => ['required', Rule::enum(AccountType::class)],
            // Credit cards: initial debt (no negatives). Other accounts: signed balance.
            'opening_balance' => ['required', new MoneyAmount(signed: ! $this->isCreditCard())],
            'counts_as_available' => ['nullable', 'boolean'],
            'cutoff_day' => ["required_if:type,{$card}", "prohibited_unless:type,{$card}", 'nullable', 'integer', 'between:1,31'],
            'payment_due_day' => ["required_if:type,{$card}", "prohibited_unless:type,{$card}", 'nullable', 'integer', 'between:1,31'],
            'alert_days_before' => ["required_if:type,{$card}", "prohibited_unless:type,{$card}", 'nullable', 'integer', 'between:0,30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'type' => 'tipo',
            'opening_balance' => $this->isCreditCard() ? 'deuda inicial' : 'saldo inicial',
            'counts_as_available' => 'cuenta para el dinero disponible',
            'cutoff_day' => 'día de corte',
            'payment_due_day' => 'día límite de pago',
            'alert_days_before' => 'días de aviso',
        ];
    }

    public function accountType(): AccountType
    {
        return AccountType::from($this->validated('type'));
    }

    public function countsAsAvailable(): ?bool
    {
        $value = $this->validated('counts_as_available');

        return $value === null ? null : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function openingBalance(): Money
    {
        $value = $this->validated('opening_balance');

        return $this->isCreditCard() ? Money::parse($value) : Money::parseSigned($value);
    }

    /**
     * Active accounts cannot share (name, type).
     */
    private function uniqueName(string $attribute, mixed $value, Closure $fail): void
    {
        $type = AccountType::tryFrom((string) $this->input('type'));

        if (is_string($value) && $type !== null && app(AccountService::class)->nameTaken($value, $type)) {
            $fail(AccountService::DUPLICATE_NAME_MESSAGE);
        }
    }

    private function isCreditCard(): bool
    {
        return $this->input('type') === AccountType::CreditCard->value;
    }
}
