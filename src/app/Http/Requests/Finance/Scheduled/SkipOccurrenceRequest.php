<?php

namespace App\Http\Requests\Finance\Scheduled;

use App\Finance\ScheduledPaymentService;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

class SkipOccurrenceRequest extends FormRequest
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
        return [
            'note' => ['nullable', 'string', 'max:'.ScheduledPaymentService::NOTE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['note' => 'nota'];
    }
}
