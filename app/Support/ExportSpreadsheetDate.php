<?php

namespace App\Support;

use Carbon\Carbon;

class ExportSpreadsheetDate
{
    public static function formatDateOnly(?string $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }

        $datePart = explode(' ', $value)[0];

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePart) === 1) {
            return $datePart;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return $value;
        }
    }
}
