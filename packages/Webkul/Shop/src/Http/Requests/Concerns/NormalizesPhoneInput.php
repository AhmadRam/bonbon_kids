<?php

namespace Webkul\Shop\Http\Requests\Concerns;

use Closure;

trait NormalizesPhoneInput
{
    /**
     * Normalize Arabic/Persian digits and strip non-phone characters.
     */
    protected function normalizePhoneValue(string $phone): string
    {
        $map = array_combine(
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9']
        );

        return preg_replace('/[^0-9+]/', '', strtr($phone, $map)) ?? $phone;
    }

    /**
     * Validation rule requiring +965 followed by exactly 8 digits.
     */
    protected function kuwaitPhoneRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! preg_match('/^\+965\d{8}$/', $value)) {
                $fail(__('core::validation.phone-number'));
            }
        };
    }
}
