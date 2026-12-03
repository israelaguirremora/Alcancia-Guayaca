<?php

namespace App\Http\Requests\Finance;

use App\Finance\CategoryKind;
use App\Http\Requests\Concerns\SpanishValidationMessages;
use App\Models\Category;
use App\Rules\OwnedRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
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
            'kind' => ['required', Rule::enum(CategoryKind::class)],
            'parent_id' => ['nullable', 'integer', new OwnedRecord(Category::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'kind' => 'tipo',
            'parent_id' => 'categoría padre',
        ];
    }

    public function kind(): CategoryKind
    {
        return CategoryKind::from($this->validated('kind'));
    }

    public function parent(): ?Category
    {
        $id = $this->validated('parent_id');

        return $id === null ? null : Category::findOrFail($id);
    }
}
