<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AvailableUserEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // La identidad reservada usa la misma comparación que el permiso, incluso en SQLite.
        if (User::isFinanceOwnerEmail($value)) {
            $fail('validation.unique')->translate();
        }
    }
}
