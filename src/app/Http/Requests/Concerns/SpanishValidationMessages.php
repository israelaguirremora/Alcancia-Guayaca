<?php

namespace App\Http\Requests\Concerns;

/**
 * Spanish messages for the validation rules used by the app's own forms
 * (no translation packages).
 */
trait SpanishValidationMessages
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_if' => 'El campo :attribute es obligatorio.',
            'prohibited_unless' => 'El campo :attribute no aplica a este tipo de cuenta.',
            'prohibited' => 'El campo :attribute no aplica en este caso.',
            'string' => 'El campo :attribute debe ser texto.',
            'max.string' => 'El campo :attribute no puede superar :max caracteres.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'between.numeric' => 'El campo :attribute debe estar entre :min y :max.',
            'boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'enum' => 'El valor seleccionado en :attribute no es válido.',
            'exists' => 'El valor seleccionado en :attribute no existe.',
        ];
    }
}
