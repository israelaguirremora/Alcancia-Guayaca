<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * The id must be a row of the current owner. The lookup goes through the
 * model, so the user scope applies: an id of another user gets the same
 * error as an id that does not exist (nothing reveals that it exists).
 */
class OwnedRecord implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(private string $model) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || ! $this->model::query()->whereKey((int) $value)->exists()) {
            $fail('El valor seleccionado en :attribute no existe.');
        }
    }
}
