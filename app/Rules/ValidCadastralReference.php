<?php

namespace App\Rules;

use App\Support\CadastralReference;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCadastralReference implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value) || ! CadastralReference::isValid($value)) {
            $fail(__('The cadastral reference must have 20 characters and valid control characters.'));
        }
    }
}
