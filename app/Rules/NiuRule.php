<?php

namespace App\Rules;

use App\Support\SfecRecipient;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NiuRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $niu = strtoupper(trim((string) $value));

        if (preg_match(SfecRecipient::NIU_PATTERN, $niu) !== 1) {
            $fail('Le NIU doit contenir 16 ou 17 caractères alphanumériques et commencer par « M » ou « P ».');
        }
    }
}
