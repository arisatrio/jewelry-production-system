<?php

namespace App\Services\Dashboard;

final class SpkDashboardFormatting
{
    public static function weight(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    public static function nullableFloat(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $float = (float) $value;

        return is_finite($float) ? $float : null;
    }
}
