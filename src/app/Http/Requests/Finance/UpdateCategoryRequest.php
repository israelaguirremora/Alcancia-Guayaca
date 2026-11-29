<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\Concerns\SpanishValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the name is editable: kind and parent are ignored even if sent.
 */
class UpdateCategoryRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nombre'];
    }
}
