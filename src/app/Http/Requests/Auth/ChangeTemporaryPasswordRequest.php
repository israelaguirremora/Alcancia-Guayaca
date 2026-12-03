<?php

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The temporary password must be right; the new one follows the same rules
 * as Settings and must differ from the temporary one.
 */
class ChangeTemporaryPasswordRequest extends FormRequest
{
    use PasswordValidationRules;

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
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...$this->passwordRules(), 'different:current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.current_password' => 'La contraseña temporal no es correcta.',
            'password.different' => 'La nueva contraseña debe ser distinta de la temporal.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => 'contraseña temporal',
            'password' => 'nueva contraseña',
            'password_confirmation' => 'confirmación de la nueva contraseña',
        ];
    }
}
