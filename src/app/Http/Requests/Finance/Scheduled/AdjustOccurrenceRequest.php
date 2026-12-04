<?php

namespace App\Http\Requests\Finance\Scheduled;

use App\Finance\Money;
use App\Finance\ScheduledPaymentService;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\PaymentTemplate;
use App\Rules\MoneyAmount;
use Illuminate\Foundation\Http\FormRequest;

class AdjustOccurrenceRequest extends FormRequest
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
        /** @var PaymentTemplate $template */
        $template = $this->route('template');

        return [
            'due_on' => ['required', 'date_format:Y-m-d'],
            'amount_min' => ['required', new MoneyAmount],
            'amount_max' => $template->isRange() ? ['required', new MoneyAmount] : ['prohibited'],
            'note' => ['nullable', 'string', 'max:'.ScheduledPaymentService::NOTE_MAX_LENGTH],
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
        /** @var PaymentTemplate $template */
        $template = $this->route('template');

        return [
            'due_on' => 'fecha límite',
            'amount_min' => $template->isRange() ? 'monto mínimo' : 'monto',
            'amount_max' => 'monto máximo',
            'note' => 'nota',
        ];
    }

    public function amountMin(): Money
    {
        return Money::parse($this->validated('amount_min'));
    }

    public function amountMax(): ?Money
    {
        $value = $this->validated('amount_max');

        return $value === null ? null : Money::parse($value);
    }
}
