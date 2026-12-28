<?php

namespace App\Services\Dashboard;

use App\Repositories\SpkCompletionRepository;
use App\Repositories\SpkReadRepository;
use App\Repositories\ThirdConnectionSchema;
use Carbon\CarbonInterface;

final class SpkDashboardReportFactory
{
    public function __construct(
        private ThirdConnectionSchema $schema,
        private SpkReadRepository $spkRead,
        private SpkCompletionRepository $completions,
    ) {}

    public function forMonth(?CarbonInterface $month = null): SpkDashboardReport
    {
        return new SpkDashboardReport(
            $month,
            $this->schema,
            $this->spkRead,
            $this->completions,
        );
    }
}
