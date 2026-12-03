<?php

namespace App\Http\Requests\Finance\Scheduled;

use App\Finance\PaymentKind;
use App\Finance\Recurrence;
use App\Finance\TemplateData;
use Illuminate\Validation\Rule;

class StoreTemplateRequest extends TemplateRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PaymentKind::class)],
            'recurrence' => ['required', Rule::enum(Recurrence::class)],
            'starts_month' => ['required', 'date_format:Y-m'],
            ...parent::rules(),
        ];
    }

    public function templateInput(): TemplateData
    {
        return $this->templateData(
            $this->validated('kind'),
            $this->validated('recurrence'),
            $this->validated('starts_month').'-01',
        );
    }

    protected function kind(): ?string
    {
        $kind = $this->input('kind');

        return is_string($kind) ? $kind : null;
    }
}
