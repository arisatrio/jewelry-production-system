<?php

namespace App\Support;

use App\Services\Dashboard\SpkDashboardReportFactory;

class SpkYearlyKpiAnalytics
{
    public function __construct(private readonly int $year) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(): array
    {
        return app(SpkDashboardReportFactory::class)
            ->forMonth()
            ->summarizeYearlyKpi($this->year);
    }
}
