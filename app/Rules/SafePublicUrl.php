<?php

namespace App\Rules;

use App\Services\UrlSafetyService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafePublicUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('The :attribute must be a valid URL.');
            return;
        }

        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            $fail('The :attribute must be a valid URL.');
            return;
        }

        $check = app(UrlSafetyService::class)->validatePublicUrl($value, false);
        if (! $check['safe']) {
            $fail($check['reason'] ?? 'The :attribute is not an allowed public URL.');
        }
    }
}

