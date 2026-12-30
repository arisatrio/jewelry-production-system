<?php

use App\Support\ExportSpreadsheetDate;

test('export spreadsheet date formats datetime as date only', function () {
    expect(ExportSpreadsheetDate::formatDateOnly('2026-09-09 10:00:00'))
        ->toBe('2026-09-09')
        ->and(ExportSpreadsheetDate::formatDateOnly('2026-09-09'))
        ->toBe('2026-09-09')
        ->and(ExportSpreadsheetDate::formatDateOnly(null))
        ->toBeNull()
        ->and(ExportSpreadsheetDate::formatDateOnly(''))
        ->toBeNull();
});
