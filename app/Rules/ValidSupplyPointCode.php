<?php

namespace App\Rules;

use App\Support\SupplyPointCode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidSupplyPointCode implements ValidationRule
{
    public function __construct(private readonly bool $selfConsumption = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if ($this->selfConsumption && (! is_string($value) || ! SupplyPointCode::isCau($value))) {
            $fail(__('The CAU must be a valid CUPS followed by A and 3 digits.'));
        } elseif (! $this->selfConsumption && (! is_string($value) || ! SupplyPointCode::isCups($value))) {
            $fail(__('The CUPS must start with ES and have valid control letters.'));
        }
    }
}
