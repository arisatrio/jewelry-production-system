<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardSpkListRequest;
use App\Services\SpkDashboardService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private SpkDashboardService $dashboard,
    ) {}

    /**
     * Display the default production dashboard.
     */
    public function index(Request $request): Response
    {
        return $this->cards($request);
    }

    /**
     * Display the card/summary dashboard view.
     */
    public function cards(Request $request): Response
    {
        return $this->renderDashboard($request, 'welcome');
    }

    /**
     * Display the work order dashboard under Analytics.
     */
    public function workOrder(Request $request): Response
    {
        return $this->renderDashboard($request, 'analytics/work-order');
    }

    public function spkList(DashboardSpkListRequest $request): JsonResponse
    {
        $month = $this->resolveMonth($request->monthQuery());

        return response()->json([
            'key' => $request->listKey(),
            'rows' => $this->dashboard->summarizeList($request->listKey(), $month),
        ]);
    }

    private function renderDashboard(Request $request, string $component): Response
    {
        $month = $this->resolveMonth($request->string('month')->toString());
        $analytics = $this->dashboard->summarizeWithoutLists($month);

        $previousMonth = $month->copy()->subMonthNoOverflow()->startOfMonth();
        $nextMonth = $month->copy()->addMonthNoOverflow()->startOfMonth();
        $currentMonth = Carbon::parse(now()->toDateTimeString())->startOfMonth();
        $canGoNext = $nextMonth->lte($currentMonth);

        $props = [
            'analytics' => $analytics,
            'filters' => [
                'month' => $month->format('Y-m'),
            ],
            'navigation' => [
                'previousMonth' => $previousMonth->format('Y-m'),
                'nextMonth' => $canGoNext ? $nextMonth->format('Y-m') : null,
                'currentMonth' => $currentMonth->format('Y-m'),
                'isCurrentMonth' => $month->isSameMonth($currentMonth),
            ],
        ];

        return Inertia::render($component, $props);
    }

    private function resolveMonth(string $month): CarbonInterface
    {
        $current = Carbon::parse(now()->toDateTimeString())->startOfMonth();

        if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            try {
                $resolved = Carbon::createFromFormat('Y-m', $month)->startOfMonth();

                if ($resolved->gt($current)) {
                    return $current;
                }

                return $resolved;
            } catch (\Throwable) {
                // Fall through to current month.
            }
        }

        return $current;
    }
}
