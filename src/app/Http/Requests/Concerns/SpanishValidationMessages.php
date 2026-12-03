<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rules\Enum;

/**
 * Spanish messages for the validation rules used by the app's own forms
 * (no translation packages).
 */
trait SpanishValidationMessages
{
    /**
     * Size rules (max, between) are looked up by rule name and the message
     * is chosen by attribute type, so they are nested arrays; a flat key
     * such as "max.string" is never applied.
     *
     * @return array<string, mixed>
     */
    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_if' => 'El campo :attribute es obligatorio.',
            'prohibited_unless' => 'El campo :attribute no aplica a este tipo de cuenta.',
            'prohibited' => 'El campo :attribute no aplica en este caso.',
            'string' => 'El campo :attribute debe ser texto.',
            'max' => [
                'string' => 'El campo :attribute no puede superar :max caracteres.',
                'numeric' => 'El campo :attribute no puede ser mayor que :max.',
                'array' => 'El campo :attribute no puede tener más de :max elementos.',
                'file' => 'El archivo :attribute no puede superar :max kilobytes.',
            ],
            'integer' => 'El campo :attribute debe ser un número entero.',
            'between' => [
                'numeric' => 'El campo :attribute debe estar entre :min y :max.',
                'string' => 'El campo :attribute debe tener entre :min y :max caracteres.',
                'array' => 'El campo :attribute debe tener entre :min y :max elementos.',
                'file' => 'El archivo :attribute debe pesar entre :min y :max kilobytes.',
            ],
            'boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'enum' => 'El valor seleccionado en :attribute no es válido.',
            // Rule objects (Rule::enum) are looked up by their class name.
            Enum::class => 'El valor seleccionado en :attribute no es válido.',
            'exists' => 'El valor seleccionado en :attribute no existe.',
            'in' => 'El valor seleccionado en :attribute no es válido.',
            'date_format' => 'El campo :attribute no tiene el formato de fecha esperado (:format).',
            'different' => 'Los campos :attribute y :other deben ser distintos.',
        ];
    }
}
