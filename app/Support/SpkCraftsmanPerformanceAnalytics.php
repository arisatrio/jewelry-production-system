<?php

namespace App\Support;

use App\Services\Dashboard\SpkDashboardReportFactory;
use Carbon\CarbonInterface;

class SpkCraftsmanPerformanceAnalytics
{
    public function __construct(private readonly ?CarbonInterface $month = null) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(): array
    {
        return app(SpkDashboardReportFactory::class)
            ->forMonth($this->month)
            ->summarizeCraftsmanPerformance();
    }

    /**
     * @return array<string, mixed>
     */
    public function listJobs(int $craftsmanId, ?string $processTableKey): array
    {
        return app(SpkDashboardReportFactory::class)
            ->forMonth($this->month)
            ->listCraftsmanPerformanceJobs($craftsmanId, $processTableKey);
    }
}
