<?php

namespace App\Services;

use App\Repositories\SpkCompletionRepository;
use App\Repositories\SpkReadRepository;
use App\Repositories\ThirdConnectionSchema;
use App\Support\SpkDashboardAnalytics;
use Carbon\CarbonInterface;

final class SpkDashboardService
{
    public function __construct(
        private ThirdConnectionSchema $schema,
        private SpkReadRepository $spkRead,
        private SpkCompletionRepository $completions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->summarize();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeWithoutLists(?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->summarizeWithoutLists();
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
        return $this->analytics($month)->summarizeLists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function summarizeList(string $key, ?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->resolveDashboardList($key);
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeMaterialYield(?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->summarizeMaterialYield();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeShopFloor(?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->summarizeShopFloor();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeCraftsmanPerformance(?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->summarizeCraftsmanPerformance();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeSkuOutput(?CarbonInterface $month = null): array
    {
        return $this->analytics($month)->summarizeSkuOutput();
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeYearlyKpi(int $year): array
    {
        return $this->analytics()->summarizeYearlyKpi($year);
    }

    private function analytics(?CarbonInterface $month = null): SpkDashboardAnalytics
    {
        return new SpkDashboardAnalytics(
            $month,
            $this->schema,
            $this->spkRead,
            $this->completions,
        );
    }
}
