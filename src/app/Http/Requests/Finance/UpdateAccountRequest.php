<?php

namespace App\Http\Requests\Finance;

use App\Finance\AccountService;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\Account;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The account type and the opening balance are not editable: they are not
 * part of these rules, so they are ignored even if sent.
 */
class UpdateAccountRequest extends FormRequest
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
        if ($this->account()->isCreditCard()) {
            return [
                'name' => ['required', 'string', 'max:100', $this->uniqueName(...)],
                'counts_as_available' => ['prohibited'],
                'cutoff_day' => ['required', 'integer', 'between:1,31'],
                'payment_due_day' => ['required', 'integer', 'between:1,31'],
                'alert_days_before' => ['required', 'integer', 'between:0,30'],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueName(...)],
            'counts_as_available' => ['required', 'boolean'],
            'cutoff_day' => ['prohibited'],
            'payment_due_day' => ['prohibited'],
            'alert_days_before' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'counts_as_available' => 'cuenta para el dinero disponible',
            'cutoff_day' => 'día de corte',
            'payment_due_day' => 'día límite de pago',
            'alert_days_before' => 'días de aviso',
        ];
    }

    public function account(): Account
    {
        return $this->route('account');
    }

    /**
     * Active accounts cannot share (name, type); archived ones are not checked.
     */
    private function uniqueName(string $attribute, mixed $value, Closure $fail): void
    {
        $account = $this->account();

        if (is_string($value) && ! $account->isArchived()
            && app(AccountService::class)->nameTaken($value, $account->type, $account->id)) {
            $fail(AccountService::DUPLICATE_NAME_MESSAGE);
        }
    }
}
