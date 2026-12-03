<?php

namespace App\Http\Requests\Finance\Scheduled;

use App\Finance\TemplateData;
use App\Models\PaymentTemplate;

/**
 * kind, recurrence and the first month are not editable: they come from the
 * stored template, and values sent by the client are ignored.
 */
class UpdateTemplateRequest extends TemplateRequest
{
    public function templateInput(): TemplateData
    {
        $template = $this->template();

        return $this->templateData(
            $template->kind->value,
            $template->recurrence->value,
            $template->starts_on->toDateString(),
        );
    }

    protected function kind(): ?string
    {
        return $this->template()->kind->value;
    }

    private function template(): PaymentTemplate
    {
        /** @var PaymentTemplate $template */
        $template = $this->route('template');

        return $template;
    }
}
