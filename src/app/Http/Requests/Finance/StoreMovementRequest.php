<?php

namespace App\Http\Requests\Finance;

use Illuminate\Validation\Rule;

class StoreMovementRequest extends MovementRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([self::EXPENSE, self::INCOME, self::TRANSFER])],
            ...parent::rules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'type.in' => 'El tipo de movimiento debe ser gasto, ingreso o transferencia.',
        ];
    }

    public function movementType(): ?string
    {
        $type = $this->input('type');

        return is_string($type) ? $type : null;
    }
}
