<?php

namespace App\Services;

use App\Services\Dashboard\SpkDashboardReportFactory;
use Carbon\CarbonInterface;

final class SpkDashboardService
{
    public function __construct(
        private SpkDashboardReportFactory $reports,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarize();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeWithoutLists(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarizeWithoutLists();
    }

    /**
     * @return array{
     *     statusLists: array<string, mixed>,
     *     todayLists: array<string, mixed>,
     *     chartLists: array<string, mixed>
     * }
     */
    public function summarizeLists(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarizeLists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function summarizeList(string $key, ?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->resolveDashboardList($key);
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeMaterialYield(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarizeMaterialYield();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeShopFloor(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarizeShopFloor();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeCraftsmanPerformance(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarizeCraftsmanPerformance();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeSkuOutput(?CarbonInterface $month = null): array
    {
        return $this->reports->forMonth($month)->summarizeSkuOutput();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeYearlyKpi(int $year): array
    {
        return $this->reports->forMonth()->summarizeYearlyKpi($year);
    }
}
