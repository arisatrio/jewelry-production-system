<?php

namespace App\Support;

use App\Services\Dashboard\SpkDashboardReportFactory;
use Carbon\CarbonInterface;

class SpkMaterialYieldAnalytics
{
    public function __construct(private readonly ?CarbonInterface $month = null) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(): array
    {
        return app(SpkDashboardReportFactory::class)
            ->forMonth($this->month)
            ->summarizeMaterialYield();
    }
}
