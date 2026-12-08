<?php

namespace Webkul\Shop\Http\Requests\Concerns;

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
}
