<?php

namespace App\Http\Requests\Finance;

use App\Finance\CategoryService;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\Category;
use App\Rules\OwnedRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How to delete a category tree. The way out is only required when the
 * tree has active movements (CategoryService checks it).
 */
class DeleteCategoryRequest extends FormRequest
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
            'resolution' => ['nullable', Rule::in([
                CategoryService::DELETE_ARCHIVE,
                CategoryService::DELETE_REASSIGN,
                CategoryService::DELETE_UNCATEGORIZE,
            ])],
            'target_id' => ['required_if:resolution,'.CategoryService::DELETE_REASSIGN, 'nullable', 'integer', new OwnedRecord(Category::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function messages(): array
    {
        return [
            ...$this->spanishMessages(),
            'resolution.in' => 'Elige archivar, reasignar o dejar sin categoría.',
            'target_id.required_if' => 'Elige la categoría a la que se moverán los movimientos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'resolution' => 'qué hacer con los movimientos',
            'target_id' => 'categoría de destino',
        ];
    }

    public function resolution(): ?string
    {
        return $this->validated('resolution');
    }

    public function target(): ?Category
    {
        $id = $this->validated('target_id');

        return $id === null ? null : Category::find($id);
    }
}
