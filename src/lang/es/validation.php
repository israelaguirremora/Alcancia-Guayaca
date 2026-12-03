<?php

// Spanish strings only for the rules used by the login, the password and
// the Settings forms (the finance forms define their own messages).
return [
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña actual no es correcta.',
    'email' => 'El campo :attribute debe ser un correo válido.',
    'lowercase' => 'El campo :attribute debe estar en minúsculas.',
    'max' => [
        'string' => 'El campo :attribute no puede superar :max caracteres.',
    ],
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'password' => [
        'letters' => 'El campo :attribute debe tener al menos una letra.',
        'mixed' => 'El campo :attribute debe tener al menos una mayúscula y una minúscula.',
        'numbers' => 'El campo :attribute debe tener al menos un número.',
        'symbols' => 'El campo :attribute debe tener al menos un símbolo.',
        'uncompromised' => 'Esta :attribute apareció en una filtración de datos. Elige otra.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',
    'unique' => 'Ese :attribute ya está en uso.',

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo',
        'password' => 'contraseña',
        'current_password' => 'contraseña actual',
        'password_confirmation' => 'confirmación de la contraseña',
    ],
];
