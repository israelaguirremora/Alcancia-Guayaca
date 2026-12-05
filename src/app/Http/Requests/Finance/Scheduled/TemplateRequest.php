<?php

namespace App\Http\Requests\Finance\Scheduled;

use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\PaymentKind;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\Account;
use App\Models\Category;
use App\Rules\MoneyAmount;
use App\Rules\OwnedRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared fields of the payment template form. Field errors are reported
 * here; ScheduledPaymentService revalidates everything and stays the
 * authority (its errors become a general form error).
 */
abstract class TemplateRequest extends FormRequest
{
    use SpanishValidationMessages {
        messages as spanishMessages;
    }

    public const PERMANENT = 'permanent';

    public const LIMITED = 'limited';

    /**
     * Kind of the template (sent on create, stored on edit).
     */
    abstract protected function kind(): ?string;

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
            'name' => ['required', 'string', 'max:100'],
            'duration_mode' => ['required', Rule::in([self::PERMANENT, self::LIMITED])],
            'duration_value' => ['exclude_unless:duration_mode,'.self::LIMITED, 'required', 'integer', 'between:1,999'],
            'duration_unit' => ['exclude_unless:duration_mode,'.self::LIMITED, 'required', Rule::in(['days', 'months', 'years'])],
            'amount_mode' => ['required', Rule::in(['fixed', 'range'])],
            'amount_min' => ['required', new MoneyAmount],
            'amount_max' => ['exclude_unless:amount_mode,range', 'required', new MoneyAmount],
            'day_from' => ['required', 'integer', 'between:1,31'],
            'day_to' => ['required', 'integer', 'between:1,31'],
            'account_id' => [
                $this->kind() === PaymentKind::Contribution->value ? 'required' : 'nullable',
                'integer',
                new OwnedRecord(Account::class),
            ],
            'category_id' => ['nullable', 'integer', new OwnedRecord(Category::class)],
            'nature' => ['nullable', Rule::enum(Nature::class)],
            // Incomes have no advance alert.
            'alert_days_before' => $this->kind() === PaymentKind::Income->value
                ? ['exclude']
                : ['required', 'integer', 'between:0,'.ScheduledPaymentService::ALERT_DAYS_MAX],
            // Default transfer fee (empty or zero: none). Incomes have none.
            'fee_amount' => $this->kind() === PaymentKind::Income->value
                ? ['exclude']
                : ['nullable', new MoneyAmount],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function messages(): array
    {
        return [
            ...$this->spanishMessages(),
            'date_format' => 'El campo :attribute debe tener el formato AAAA-MM.',
            'account_id.required' => 'Elige la cuenta de inversión de destino.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $contribution = $this->kind() === PaymentKind::Contribution->value;
        $range = $this->input('amount_mode') === 'range';

        return [
            'name' => 'nombre',
            'kind' => 'tipo',
            'recurrence' => 'frecuencia',
            'starts_month' => 'primer mes',
            'duration_mode' => 'duración',
            'duration_value' => 'duración',
            'duration_unit' => 'unidad de tiempo',
            'amount_mode' => 'monto',
            'amount_min' => $range ? 'monto mínimo' : 'monto',
            'amount_max' => 'monto máximo',
            'day_from' => $this->kind() === PaymentKind::Income->value ? 'día inicial' : 'día límite',
            'day_to' => $this->kind() === PaymentKind::Income->value ? 'día final' : 'día límite',
            'account_id' => $contribution ? 'cuenta de inversión' : 'cuenta',
            'category_id' => 'categoría',
            'nature' => 'naturaleza',
            'alert_days_before' => 'avisar con anticipación (días)',
            'fee_amount' => 'comisión de transferencia',
        ];
    }

    /**
     * Template input; kind, recurrence and first month come from the caller.
     */
    public function templateData(string $kind, string $recurrence, string $startsOn): TemplateData
    {
        $limited = $this->validated('duration_mode') === self::LIMITED;
        $range = $this->validated('amount_mode') === 'range';
        $accountId = $this->validated('account_id');
        $categoryId = $this->validated('category_id');
        $fee = $this->validated('fee_amount');

        return new TemplateData(
            name: $this->validated('name'),
            kind: $kind,
            recurrence: $recurrence,
            startsOn: $startsOn,
            dayFrom: (int) $this->validated('day_from'),
            dayTo: (int) $this->validated('day_to'),
            durationValue: $limited ? (int) $this->validated('duration_value') : null,
            durationUnit: $limited ? $this->validated('duration_unit') : null,
            amountMode: $this->validated('amount_mode'),
            amountMin: Money::parse($this->validated('amount_min')),
            amountMax: $range ? Money::parse($this->validated('amount_max')) : null,
            account: $accountId === null ? null : Account::findOrFail($accountId),
            category: $categoryId === null ? null : Category::findOrFail($categoryId),
            nature: $this->validated('nature'),
            alertDaysBefore: (int) ($this->validated('alert_days_before') ?? ScheduledPaymentService::ALERT_DAYS_DEFAULT),
            feeAmount: $fee === null ? null : Money::parse($fee),
        );
    }
}
