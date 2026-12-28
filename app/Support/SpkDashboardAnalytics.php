<?php

namespace App\Support;

<<<<<<< HEAD
use App\Services\Dashboard\SpkDashboardReport;
use App\Services\Dashboard\SpkDashboardReportFactory;
use App\Services\SpkDashboardService;

/**
 * @deprecated Use {@see SpkDashboardReport} via {@see SpkDashboardService} or {@see SpkDashboardReportFactory}.
 */
class SpkDashboardAnalytics extends SpkDashboardReport {}
=======
use App\Models\Employee;
use App\Models\Production;
use App\Models\SkuMaster;
use App\Models\SkuPrefixCategory;
use App\Repositories\SpkCompletionRepository;
use App\Repositories\SpkProcessDateRepository;
use App\Repositories\SpkReadRepository;
use App\Repositories\ThirdConnectionSchema;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SpkDashboardAnalytics
{
    public const KEY_DONE_RANGKA = 'doneRangka';

    public const KEY_DONE_BARANG_JADI = 'doneBarangJadi';

    /**
     * @var array<string, string>
     */
    public const BACKLOG_STATUS_LABELS = [
        'draft' => 'Draft',
        'pendingManager' => 'Menunggu Approval',
        'confirmed' => 'Approved',
        'inProgress' => 'In Progress',
        self::KEY_DONE_RANGKA => 'DONE (Rangka)',
        self::KEY_DONE_BARANG_JADI => 'DONE (Barang Jadi)',
    ];

    /**
     * Poles Chrome (polishfinishedgood) statuses that mean DONE BARANG JADI:
     * PFGDONE = Poles BJ completed, PFG040 = Serahkan ke JB.
     *
     * @var list<string>
     */
    public const POLES_CHROME_DONE_STATUSES = ['PFGDONE', 'PFG040'];

    /**
     * Poles Barang Jadi (polishfinishedgood) statuses that mean DONE BARANG JADI
     * for SPK tipe Exchange / Refund / Reparasi:
     * RPFDONE = Poles Barang Jadi completed.
     *
     * @var list<string>
     */
    public const POLES_BARANG_JADI_REF_DONE_STATUSES = ['RPFDONE'];

    /**
     * Finishing (finishinghandmade) statuses that mean DONE BARANG JADI
     * for SPK tipe Exchange / Refund / Reparasi:
     * RFHDONE = Finishing reparasi completed.
     *
     * @var list<string>
     */
    public const FINISHING_REF_DONE_STATUSES = ['RFHDONE'];

    /**
     * Poles Rangka (polishframe) statuses that mean DONE RANGKA
     * (hanya bila SPK tidak punya proses Pasang Batu / Poles Chrome):
     * PRKDONE = Completed, PRK040 = Serahkan ke JB.
     *
     * @var list<string>
     */
    public const POLES_RANGKA_DONE_STATUSES = ['PRKDONE', 'PRK040'];

    /**
     * Pasang Batu (diamondmounting) statuses that mean DONE BARANG JADI
     * when combined with completed Poles Rangka:
     * DMTDONE = Pasang Batu completed.
     *
     * @var list<string>
     */
    public const PASANG_BATU_DONE_STATUSES = ['DMTDONE'];

    /**
     * Tabel proses yang menandai SPK punya Pasang Batu atau Poles Chrome
     * (bukan kandidat DONE RANGKA).
     *
     * @var list<string>
     */
    public const PASANG_BATU_OR_POLES_CHROME_TABLES = [
        'diamondmounting',
        'diamondunload',
        'polishfinishedgood',
    ];

    /**
     * @var list<string>
     */
    public const DASHBOARD_LIST_KEYS = [
        'draft',
        'confirmed',
        'inProgress',
        'overdue',
        'doneRangka',
        'doneBarangJadi',
        'todayCreated',
        'todayInProcess',
        'todayTarget',
        'weekTarget',
        'needsAttention',
        'monthTarget',
        'todayCompleted',
        'productionTypes',
        'itemDistribution',
        'bottleneck',
        'forecast',
    ];

    private CarbonInterface $periodStart;

    private CarbonInterface $periodEnd;

    /**
     * @var Collection<int, object>|null
     */
    private ?Collection $bottleneckSpkRows = null;

    /**
     * @var list<int>|null
     */
    private ?array $needsAttentionSpkIds = null;

    public function __construct(
        ?CarbonInterface $month = null,
        ?ThirdConnectionSchema $schema = null,
        ?SpkReadRepository $spkRead = null,
        ?SpkCompletionRepository $completions = null,
        ?SpkProcessSlaResolver $processSla = null,
        ?SpkProcessDateRepository $processDates = null,
    ) {
        $this->schema = $schema ?? app(ThirdConnectionSchema::class);
        $this->spkRead = $spkRead ?? app(SpkReadRepository::class);
        $this->completions = $completions ?? app(SpkCompletionRepository::class);
        $this->processSla = $processSla ?? app(SpkProcessSlaResolver::class);
        $this->processDates = $processDates ?? app(SpkProcessDateRepository::class);

        $anchor = Carbon::parse(($month ?? now())->toDateTimeString())->startOfMonth();
        $this->periodStart = $anchor->copy()->startOfDay();
        $this->periodEnd = $anchor->copy()->endOfMonth()->endOfDay();
    }

    private ThirdConnectionSchema $schema;

    private SpkReadRepository $spkRead;

    private SpkCompletionRepository $completions;

    private SpkProcessSlaResolver $processSla;

    private SpkProcessDateRepository $processDates;

    /** @var array<int, string> */
    private array $tipeItemLabelCache = [];

    /** @var array<int, SkuMaster> */
    private array $skuMasterCache = [];

    /** @var array<int, SkuPrefixCategory> */
    private array $skuPrefixCache = [];

    /** @var array<int, string> */
    private array $lastProcessDateCache = [];

    /** @var list<int>|null */
    private ?array $monthScopedSpkIdsCache = null;

    /**
     * Exclusive backlog group used by dashboard cards / SPK list.
     *
     * @param  bool|string|null  $completed
     *                                       true = selesai (jenis di-resolve dari DB / last_process)
     *                                       false = belum selesai
     *                                       'doneRangka'|'doneBarangJadi' = jenis selesai spesifik
     *                                       null = cek otomatis dari proses produksi
     * @return 'draft'|'confirmed'|'inProgress'|'doneRangka'|'doneBarangJadi'
     */
    public static function backlogStatusKey(Production $production, bool|string|null $completed = null): string
    {
        $doneKey = self::resolveDoneStatusKey($production, $completed);

        if ($doneKey !== null) {
            return $doneKey;
        }

        $status = strtoupper(trim((string) ($production->status ?? '')));
        $isInProcess = (int) ($production->is_inprocess ?? 0) !== 0;
        $hasLastProcess = $production->last_process !== null;
        $isConfirmed = $status === SpkApprovalService::STATUS_DONE
            && ! $isInProcess
            && ! $hasLastProcess;

        if ($isConfirmed) {
            return 'confirmed';
        }

        if ($hasLastProcess || $isInProcess) {
            return 'inProgress';
        }

        if ($status === SpkApprovalService::STATUS_PENDING) {
            return 'pendingManager';
        }

        return 'draft';
    }

    public static function backlogStatusLabel(Production $production, bool|string|null $completed = null): string
    {
        return self::BACKLOG_STATUS_LABELS[self::backlogStatusKey($production, $completed)];
    }

    public static function isDoneStatusKey(string $key): bool
    {
        return in_array($key, [self::KEY_DONE_RANGKA, self::KEY_DONE_BARANG_JADI], true);
    }

    public static function hasCompletedPolesChrome(int $spkId): bool
    {
        return self::completedPolesChromeSpkIds([$spkId]) !== [];
    }

    public static function hasCompletedProduction(int $spkId): bool
    {
        return self::completedProductionSpkIds([$spkId]) !== [];
    }

    /**
     * @return self::KEY_DONE_RANGKA|self::KEY_DONE_BARANG_JADI|null
     */
    public static function completedProductionKind(int $spkId): ?string
    {
        return self::completedProductionKinds([$spkId])[$spkId] ?? null;
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return array<int, self::KEY_DONE_RANGKA|self::KEY_DONE_BARANG_JADI>
     */
    public static function completedProductionKinds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedProductionKinds($spkIds);
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedPolesChromeSpkIds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedPolesChromeSpkIds($spkIds);
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedPolesRangkaSpkIds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedPolesRangkaSpkIds($spkIds);
    }

    /**
     * DONE RANGKA: Poles Rangka selesai dan SPK tidak punya proses Pasang Batu / Poles Chrome.
     *
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedTerminalPolesRangkaSpkIds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedTerminalPolesRangkaSpkIds($spkIds);
    }

    /**
     * DONE BARANG JADI: Poles Rangka selesai dan SPK sudah masuk jalur barang jadi
     * (proses terakhir Pasang Batu atau dokumen Pasang Batu selesai).
     *
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedPasangBatuTrackBarangJadiSpkIds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedPasangBatuTrackBarangJadiSpkIds($spkIds);
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function spkIdsWithPasangBatuOrPolesChrome(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->spkIdsWithPasangBatuOrPolesChrome($spkIds);
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedProductionSpkIds(array $spkIds): array
    {
        return array_keys(self::completedProductionKinds($spkIds));
    }

    /**
     * @return self::KEY_DONE_RANGKA|self::KEY_DONE_BARANG_JADI|null
     */
    private static function resolveDoneStatusKey(Production $production, bool|string|null $completed): ?string
    {
        if ($completed === false) {
            return null;
        }

        if (is_string($completed) && self::isDoneStatusKey($completed)) {
            return $completed;
        }

        if ($completed === true) {
            // Caller asserts selesai; bedakan jenis dari last_process (hindari lookup row_id palsu di unit test).
            return self::inferDoneKeyFromLastProcess($production->last_process);
        }

        // null = cek otomatis dari tabel proses produksi
        return self::completedProductionKind((int) $production->row_id);
    }

    /**
     * @return self::KEY_DONE_RANGKA|self::KEY_DONE_BARANG_JADI
     */
    private static function inferDoneKeyFromLastProcess(mixed $lastProcess): string
    {
        $normalized = strtolower(trim((string) $lastProcess));

        if (
            str_contains($normalized, 'rangka')
            || str_contains($normalized, 'frame')
        ) {
            return self::KEY_DONE_RANGKA;
        }

        return self::KEY_DONE_BARANG_JADI;
    }

    /**
     * Done untuk Exchange / Refund / Reparasi via Poles Barang Jadi (RPFDONE).
     *
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedReferencePolesBarangJadiSpkIds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedReferencePolesBarangJadiSpkIds($spkIds);
    }

    /**
     * Done untuk Exchange / Refund / Reparasi via Finishing (RFHDONE).
     *
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public static function completedReferenceFinishingSpkIds(array $spkIds): array
    {
        return app(SpkCompletionRepository::class)->completedReferenceFinishingSpkIds($spkIds);
    }

    /**
     * @param  iterable<int, Production|object>  $productions
     * @return array<int, string>
     */
    public static function lastProcessDatesFor(iterable $productions, string $format = 'd-M-Y'): array
    {
        $rows = collect($productions)->map(fn (object $production): object => (object) [
            'row_id' => $production->row_id,
            'last_process' => $production->last_process ?? null,
        ]);

        return (new self)->resolveLastProcessDates($rows, $format);
    }

    /**
     * Aggregate SPK analytics for the current (or given) month.
     *
     * @return array<string, mixed>
     */
    private const DASHBOARD_PRIME_ROW_LIMIT = 2000;

    public function summarize(): array
    {
        return array_merge($this->summarizeWithoutLists(), $this->summarizeLists());
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeWithoutLists(): array
    {
        $spkStats = $this->resolveSpkStats();
        $productionTypes = $this->resolveDistribution('spk_type', 10);
        $itemDistribution = $this->resolveItemDistribution(12);
        $shrink = $this->resolveShrinkAnalytics(includeByProcess: false);
        $gold = $this->resolveGoldAnalytics();
        $stone = $this->resolveStoneAnalytics();
        $control = $this->resolveControlAnalytics($spkStats, $gold);
        $forecast = $this->resolveProductionForecast();
        $planningDaily = $this->resolvePlanningDaily();
        $createdDaily = $this->resolveCreatedDaily();
        $today = $this->resolveTodayMetrics();
        $weekTarget = $this->resolveWeekTargetMetrics();
        $needsAttentionSpk = $today['needsAttentionSpk'];
        $inProgressByProcess = $this->resolveInProgressByProcess();

        return [
            'period' => [
                'label' => $this->formatPeriodLabel(),
                'start' => $this->periodStart->toDateString(),
                'end' => $this->periodEnd->toDateString(),
            ],
            'backlogYear' => (int) now()->year,
            'summary' => [
                'totalSpk' => $spkStats['total'],
                'draftSpk' => $spkStats['draft'],
                'confirmedSpk' => $spkStats['confirmed'],
                'inProgressSpk' => $spkStats['inProgress'],
                'doneSpk' => $spkStats['done'],
                'doneRangkaSpk' => $spkStats['doneRangka'],
                'doneBarangJadiSpk' => $spkStats['doneBarangJadi'],
                'overdueSpk' => $spkStats['overdue'],
                'totalShrink' => $shrink['totalShrink'],
                'shrinkOkCount' => $shrink['okCount'],
                'shrinkNokCount' => $shrink['nokCount'],
                'avgLeadTimeDays' => $control['avgLeadTimeDays'],
                'avgYieldPercent' => $control['avgYieldPercent'],
                'goldRequirement' => $spkStats['goldRequirement'],
                'goldUsed' => $gold['used'],
                'stoneDifference' => $stone['difference'],
                'forecastSpk' => $forecast['spkCount'],
                'forecastQty' => $forecast['qtyTotal'],
                'planningDoneSpk' => $planningDaily['doneTotal'],
                'planningPendingSpk' => $planningDaily['pendingTotal'],
                'planningTargetSpk' => $planningDaily['doneTotal'] + $planningDaily['pendingTotal'],
                'todayTargetSpk' => $today['targetSpk'],
                'todayTargetDoneSpk' => $today['targetDoneSpk'],
                'todayTargetPendingSpk' => $today['targetPendingSpk'],
                'todayCreatedSpk' => $today['createdSpk'],
                'todayInProcessSpk' => $today['inProcessSpk'],
                'weekTargetSpk' => $weekTarget['targetSpk'],
                'weekTargetDoneSpk' => $weekTarget['targetDoneSpk'],
                'weekTargetPendingSpk' => $weekTarget['targetPendingSpk'],
                'weekTargetLabel' => $weekTarget['label'],
                'needsAttentionSpk' => $needsAttentionSpk,
                'todayCompletedSpk' => $today['completedTodaySpk'],
                'monthOverdueSpk' => $spkStats['overdue'],
            ],
            'today' => $today,
            'weekTarget' => $weekTarget,
            'needsAttention' => [
                'count' => $needsAttentionSpk,
            ],
            'productionTypes' => $productionTypes,
            'itemDistribution' => $itemDistribution,
            'inProgressByProcess' => $inProgressByProcess,
            'shrink' => $shrink,
            'control' => $control,
            'craftsmen' => [],
            'gold' => $gold,
            'stone' => $stone,
            'forecast' => $forecast,
            'planningDaily' => $planningDaily,
            'createdDaily' => $createdDaily,
        ];
    }

    /**
     * @return array{
     *     statusLists: array<string, mixed>,
     *     todayLists: array<string, mixed>,
     *     chartLists: array<string, mixed>
     * }
     */
    public function summarizeLists(): array
    {
        $this->primeDashboardCaches();

        return [
            'statusLists' => $this->resolveStatusLists(),
            'todayLists' => $this->resolveTodayLists(),
            'chartLists' => $this->resolveChartLists(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function resolveDashboardList(string $key): array
    {
        if (! $this->schema->hasTable('spk')) {
            return [];
        }

        return match ($key) {
            'draft', 'confirmed', 'inProgress', 'overdue' => $this->statusListFor($key),
            'doneRangka' => $this->statusListFor(self::KEY_DONE_RANGKA),
            'doneBarangJadi' => $this->statusListFor(self::KEY_DONE_BARANG_JADI),
            'todayCreated', 'todayInProcess', 'todayTarget', 'weekTarget', 'needsAttention', 'monthTarget', 'todayCompleted' => $this->todayListFor($key),
            'productionTypes', 'itemDistribution', 'bottleneck', 'forecast' => $this->chartListFor($key),
            default => [],
        };
    }

    /**
     * Aggregate material & yield analytics for the current (or given) month.
     *
     * @return array<string, mixed>
     */
    public function summarizeMaterialYield(): array
    {
        $spkStats = $this->resolveSpkStats();
        $shrink = $this->resolveShrinkAnalytics();
        $gold = $this->resolveGoldAnalytics();
        $stone = $this->resolveStoneAnalytics();
        $control = $this->resolveControlAnalytics($spkStats, $gold);
        $craftsmen = $this->resolveCraftsmanRanking();

        $goldRequirement = $this->nullableFloat($spkStats['goldRequirement']) ?? 0.0;
        $goldUsed = $this->nullableFloat($gold['used']) ?? 0.0;
        $goldVariance = round($goldUsed - $goldRequirement, 2);
        $stoneStart = (float) $stone['startCrt'];
        $stoneDifference = (float) $stone['difference'];
        $stoneLossPercent = abs($stoneStart) >= 0.00005
            ? round(($stoneDifference / $stoneStart) * 100, 2)
            : null;

        return [
            'period' => [
                'label' => $this->formatPeriodLabel(),
                'start' => $this->periodStart->toDateString(),
                'end' => $this->periodEnd->toDateString(),
            ],
            'summary' => [
                'totalSpk' => $spkStats['total'],
                'totalShrink' => $shrink['totalShrink'],
                'shrinkOkCount' => $shrink['okCount'],
                'shrinkNokCount' => $shrink['nokCount'],
                'goldRequirement' => $spkStats['goldRequirement'],
                'goldIssued' => $gold['issued'],
                'goldReturned' => $gold['returned'],
                'goldUsed' => $gold['used'],
                'goldVariance' => $this->formatWeight($goldVariance),
                'stoneStartCrt' => $stone['startCrt'],
                'stoneEndCrt' => $stone['endCrt'],
                'stoneDifference' => $stone['difference'],
                'stoneLossPercent' => $stoneLossPercent !== null
                    ? number_format($stoneLossPercent, 2, '.', '')
                    : null,
                'avgYieldPercent' => $control['avgYieldPercent'],
                'avgGoldYieldPercent' => $control['avgGoldYieldPercent'],
            ],
            'shrink' => $shrink,
            'gold' => $gold,
            'stone' => $stone,
            'control' => $control,
            'craftsmen' => $craftsmen,
        ];
    }

    /**
     * Aggregate shop-floor / process health analytics.
     *
     * WIP & aging memakai backlog tahun berjalan (posisi lantai saat ini).
     * Throughput selesai memakai scope bulan terpilih.
     *
     * @return array<string, mixed>
     */
    public function summarizeShopFloor(): array
    {
        $wipByProcess = $this->resolveShopFloorWipByProcess();
        $aging = $this->resolveShopFloorAging();
        $craftsmen = $this->resolveCraftsmanRanking();
        $completedThisMonth = $this->resolveShopFloorCompletedThisMonth();
        $overdueWip = $this->resolveShopFloorOverdueWipCount();

        $wipTotal = (int) collect($wipByProcess)->sum('count');
        $bottleneck = $wipByProcess[0] ?? null;

        return [
            'period' => [
                'label' => $this->formatPeriodLabel(),
                'start' => $this->periodStart->toDateString(),
                'end' => $this->periodEnd->toDateString(),
            ],
            'backlogYear' => (int) now()->year,
            'summary' => [
                'wipSpk' => $wipTotal,
                'overdueWipSpk' => $overdueWip,
                'completedThisMonth' => $completedThisMonth,
                'bottleneckProcess' => $bottleneck['label'] ?? null,
                'bottleneckCount' => $bottleneck['count'] ?? 0,
                'avgAgeDays' => $aging['avgAgeDays'],
                'agedOver7Days' => $aging['agedOver7Days'],
                'activeProcesses' => count($wipByProcess),
            ],
            'wipByProcess' => $wipByProcess,
            'agingBuckets' => $aging['buckets'],
            'agingByProcess' => $aging['byProcess'],
            'craftsmen' => $craftsmen,
        ];
    }

    /**
     * Aggregate craftsman performance analytics for the current (or given) month.
     *
     * @return array<string, mixed>
     */
    public function summarizeCraftsmanPerformance(): array
    {
        $jobProcesses = $this->resolveCraftsmanPerformanceJobProcesses();
        $ranking = $this->resolveCraftsmanPerformanceRanking(null, $jobProcesses);
        $byProcess = $this->resolveCraftsmanJobsByProcess();
        $totalJobs = (int) collect($ranking)->sum('jobCount');
        $rankingWithJobs = array_values(array_filter(
            $ranking,
            fn (array $row): bool => $row['jobCount'] > 0,
        ));
        $activeCraftsmanCount = count($rankingWithJobs);
        $totalShrink = round((float) collect($rankingWithJobs)->sum(
            fn (array $row): float => (float) $row['totalShrink'],
        ), 3);
        $top = $rankingWithJobs[0] ?? null;
        $heaviestShrink = collect($rankingWithJobs)
            ->sortByDesc(fn (array $row): float => (float) $row['totalShrink'])
            ->values()
            ->first();

        return [
            'period' => [
                'label' => $this->formatPeriodLabel(),
                'start' => $this->periodStart->toDateString(),
                'end' => $this->periodEnd->toDateString(),
            ],
            'summary' => [
                'activeCraftsmen' => $activeCraftsmanCount,
                'totalJobs' => $totalJobs,
                'totalShrink' => $this->formatWeight($totalShrink),
                'avgJobsPerCraftsman' => $activeCraftsmanCount > 0
                    ? number_format($totalJobs / $activeCraftsmanCount, 1, '.', '')
                    : null,
                'topCraftsman' => $top['name'] ?? null,
                'topCraftsmanJobs' => $top['jobCount'] ?? 0,
                'heaviestShrinkCraftsman' => $heaviestShrink['name'] ?? null,
                'heaviestShrink' => $heaviestShrink['totalShrink'] ?? '0.000',
            ],
            'ranking' => $ranking,
            'jobProcesses' => $jobProcesses,
            'byProcess' => $byProcess,
        ];
    }

    /**
     * Aggregate SKU / item output analytics for the current (or given) month.
     *
     * @return array<string, mixed>
     */
    public function summarizeSkuOutput(): array
    {
        $bySku = $this->resolveSkuOutputRows(20);
        $byItem = $this->resolveItemOutputRows(12);
        $spkCount = (int) collect($bySku)->sum('spkCount');
        $qtyTotal = (int) collect($bySku)->sum('qty');
        $doneSpk = (int) collect($bySku)->sum('doneSpk');
        $doneQty = (int) collect($bySku)->sum('doneQty');
        $uniqueSku = count($bySku);

        // If sku grouping returned empty (no sku column), fall back to item totals.
        if ($uniqueSku === 0 && $byItem !== []) {
            $spkCount = (int) collect($byItem)->sum('spkCount');
            $qtyTotal = (int) collect($byItem)->sum('qty');
            $doneSpk = (int) collect($byItem)->sum('doneSpk');
            $doneQty = (int) collect($byItem)->sum('doneQty');
            $uniqueSku = count($byItem);
        }

        $completionPercent = $spkCount > 0
            ? number_format(($doneSpk / $spkCount) * 100, 1, '.', '')
            : null;

        return [
            'period' => [
                'label' => $this->formatPeriodLabel(),
                'start' => $this->periodStart->toDateString(),
                'end' => $this->periodEnd->toDateString(),
            ],
            'summary' => [
                'totalSpk' => $spkCount,
                'totalQty' => $qtyTotal,
                'doneSpk' => $doneSpk,
                'doneQty' => $doneQty,
                'uniqueSku' => $uniqueSku,
                'completionPercent' => $completionPercent,
            ],
            'bySku' => $bySku,
            'byItem' => $byItem,
        ];
    }

    /**
     * Ringkasan KPI tahunan: dibuat, selesai (tanggal proses), terbit PLU.
     *
     * @return array{
     *     period: array{label: string, year: int, start: string, end: string},
     *     summary: array{
     *         createdSpk: int,
     *         createdQty: int,
     *         completedSpk: int,
     *         completedQty: int,
     *         doneRangkaSpk: int,
     *         doneBarangJadiSpk: int,
     *         pluIssuedSpk: int,
     *         pluDatedBy: 'send_to_merch_date'|'production_completion'|null,
     *         inProgressSpk: int,
     *         waitingApprovalSpk: int,
     *         approvedNotProcessedSpk: int,
     *         pendingProcessSpk: int
     *     },
     *     breakdown: array{
     *         createdByProductionType: list<array{label: string, count: int, percent: string}>,
     *         pending: list<array{label: string, count: int, percent: string}>,
     *         inProgressByProcess: list<array{label: string, count: int, percent: string}>,
     *         completedPlu: list<array{label: string, count: int, percent: string}>
     *     }
     * }
     */
    public function summarizeYearlyKpi(int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = Carbon::create($year, 12, 31)->endOfDay();

        $emptySummary = [
            'createdSpk' => 0,
            'createdQty' => 0,
            'completedSpk' => 0,
            'completedQty' => 0,
            'doneRangkaSpk' => 0,
            'doneBarangJadiSpk' => 0,
            'pluIssuedSpk' => 0,
            'pluDatedBy' => null,
            'inProgressSpk' => 0,
            'waitingApprovalSpk' => 0,
            'approvedNotProcessedSpk' => 0,
            'pendingProcessSpk' => 0,
        ];

        $emptyBreakdown = [
            'createdByProductionType' => [],
            'pending' => [],
            'inProgressByProcess' => [],
            'completedPlu' => [],
        ];

        if (! $this->schema->hasTable('spk')) {
            return [
                'period' => [
                    'label' => (string) $year,
                    'year' => $year,
                    'start' => $start->toDateString(),
                    'end' => $end->toDateString(),
                ],
                'summary' => $emptySummary,
                'breakdown' => $emptyBreakdown,
            ];
        }

        $createdQuery = $this->spkCreatedInYearBase($year);

        $createdSpk = (clone $createdQuery)->count();
        $createdQty = $this->sumSpkQty((clone $createdQuery));

        $statusCounts = $this->resolveStatusCounts(clone $createdQuery);
        $waitingApprovalSpk = $statusCounts['draft'];
        $approvedNotProcessedSpk = $statusCounts['confirmed'];
        $inProgressSpk = $statusCounts['inProgress'];
        $pendingProcessSpk = $waitingApprovalSpk + $approvedNotProcessedSpk;

        $completedQuery = $this->applyProductionCompletedBetweenFilter(
            $this->spkBase(),
            $start,
            $end,
        );
        $completedSpk = (clone $completedQuery)->count();
        $completedQty = $this->sumSpkQty((clone $completedQuery));

        $doneBarangJadiExpr = $this->doneBarangJadiExpression();
        $doneRangkaExpr = $this->doneRangkaExpression();
        $doneBarangJadiSpk = (clone $completedQuery)
            ->whereRaw("({$doneBarangJadiExpr})")
            ->count();
        $doneRangkaSpk = (clone $completedQuery)
            ->whereRaw("({$doneRangkaExpr})")
            ->whereRaw('NOT ('.$doneBarangJadiExpr.')')
            ->count();

        [$pluIssuedSpk, $pluDatedBy] = $this->resolveYearlyPluIssuedMetrics($start, $end);

        $createdByProductionType = $this->aggregateSpkDistribution(
            clone $createdQuery,
            'spk_type',
            12,
            $createdSpk,
        );

        $pendingBreakdown = $this->labeledCountsWithPercent([
            ['label' => 'Belum Approved', 'count' => $waitingApprovalSpk],
            ['label' => 'Belum Proses', 'count' => $approvedNotProcessedSpk],
        ], $pendingProcessSpk);

        $inProgressByProcess = $this->resolveInProgressByProcessForQuery(clone $createdQuery, $inProgressSpk);

        $completedWithPlu = 0;
        $completedWithoutPlu = 0;

        if ($this->schema->hasColumn('spk', 'plu')) {
            $completedWithPlu = $this->applyPluSetScopeOnSpk(clone $completedQuery)->count();
            $completedWithoutPlu = $this->applyPluUnsetScopeOnSpk(clone $completedQuery)->count();
        } else {
            $completedWithoutPlu = $completedSpk;
        }

        $completedPlu = $this->labeledCountsWithPercent([
            ['label' => 'Sudah PLU', 'count' => $completedWithPlu],
            ['label' => 'Belum PLU', 'count' => $completedWithoutPlu],
        ], $completedSpk);

        return [
            'period' => [
                'label' => (string) $year,
                'year' => $year,
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
            'summary' => [
                'createdSpk' => $createdSpk,
                'createdQty' => $createdQty,
                'completedSpk' => $completedSpk,
                'completedQty' => $completedQty,
                'doneRangkaSpk' => $doneRangkaSpk,
                'doneBarangJadiSpk' => $doneBarangJadiSpk,
                'pluIssuedSpk' => $pluIssuedSpk,
                'pluDatedBy' => $pluDatedBy,
                'inProgressSpk' => $inProgressSpk,
                'waitingApprovalSpk' => $waitingApprovalSpk,
                'approvedNotProcessedSpk' => $approvedNotProcessedSpk,
                'pendingProcessSpk' => $pendingProcessSpk,
            ],
            'breakdown' => [
                'createdByProductionType' => $createdByProductionType,
                'pending' => $pendingBreakdown,
                'inProgressByProcess' => $inProgressByProcess,
                'completedPlu' => $completedPlu,
            ],
        ];
    }

    /**
     * Snapshot operasional untuk hari kalender berjalan,
     * terbatas pada SPK scope bulan (dibuat ATAU estimasi delivery).
     *
     * @return array{
     *     date: string,
     *     label: string,
     *     targetSpk: int,
     *     targetDoneSpk: int,
     *     targetPendingSpk: int,
     *     targetQty: int,
     *     createdSpk: int,
     *     inProcessSpk: int,
     *     completedTodaySpk: int,
     *     overdueSpk: int
     * }
     */
    private function resolveTodayMetrics(): array
    {
        $today = now();
        $dayStart = $today->copy()->startOfDay();
        $dayEnd = $today->copy()->endOfDay();

        $targetSpk = 0;
        $targetDoneSpk = 0;
        $targetPendingSpk = 0;
        $targetQty = 0;
        $createdSpk = 0;
        $inProcessSpk = 0;
        $completedTodaySpk = 0;
        $overdueSpk = 0;

        if (! $this->schema->hasTable('spk')) {
            return [
                'date' => $dayStart->toDateString(),
                'label' => $this->formatDayLabel($dayStart),
                'targetSpk' => 0,
                'targetDoneSpk' => 0,
                'targetPendingSpk' => 0,
                'targetQty' => 0,
                'createdSpk' => 0,
                'inProcessSpk' => 0,
                'completedTodaySpk' => 0,
                'overdueSpk' => 0,
                'needsAttentionSpk' => 0,
            ];
        }

        $completedTodayExpression = $this->productionCompletedBetweenExpression($dayStart, $dayEnd);
        if ($completedTodayExpression !== '0') {
            $completedTodaySpk = $this->spkBase()
                ->whereRaw("({$completedTodayExpression})")
                ->count();
        }

        if ($this->schema->hasColumn('spk', 'estimated_delivery_time')) {
            [$doneCase, $pendingCase] = $this->terminalProductionStatusCaseExpressions();
            $target = $this->monthScopedSpkBase()
                ->whereNotNull('estimated_delivery_time')
                ->whereBetween('estimated_delivery_time', [
                    $dayStart->toDateTimeString(),
                    $dayEnd->toDateTimeString(),
                ])
                ->selectRaw("
                    COUNT(*) as total_count,
                    SUM({$doneCase}) as done_count,
                    SUM({$pendingCase}) as pending_count,
                    SUM(COALESCE(qty, 1)) as qty_total
                ")
                ->first();

            $targetSpk = (int) ($target->total_count ?? 0);
            $targetDoneSpk = (int) ($target->done_count ?? 0);
            $targetPendingSpk = (int) ($target->pending_count ?? 0);
            $targetQty = (int) round((float) ($target->qty_total ?? 0));
        }

        $monthToday = $this->resolveMonthScopedTodaySnapshot($dayStart, $dayEnd);
        $createdSpk = $monthToday['createdSpk'];
        $inProcessSpk = $monthToday['inProcessSpk'];
        $overdueSpk = $monthToday['overdueSpk'];
        $needsAttentionSpk = count($this->resolveNeedsAttentionSpkIds());

        return [
            'date' => $dayStart->toDateString(),
            'label' => $this->formatDayLabel($dayStart),
            'targetSpk' => $targetSpk,
            'targetDoneSpk' => $targetDoneSpk,
            'targetPendingSpk' => $targetPendingSpk,
            'targetQty' => $targetQty,
            'createdSpk' => $createdSpk,
            'inProcessSpk' => $inProcessSpk,
            'completedTodaySpk' => $completedTodaySpk,
            'overdueSpk' => $overdueSpk,
            'needsAttentionSpk' => $needsAttentionSpk,
        ];
    }

    /**
     * Target SPK dengan estimasi selesai di minggu kalender berjalan (Senin–Minggu).
     *
     * @return array{
     *     start: string,
     *     end: string,
     *     label: string,
     *     targetSpk: int,
     *     targetDoneSpk: int,
     *     targetPendingSpk: int
     * }
     */
    private function resolveWeekTargetMetrics(): array
    {
        $weekStart = now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = now()->endOfWeek(Carbon::SUNDAY)->endOfDay();

        $empty = [
            'start' => $weekStart->toDateString(),
            'end' => $weekEnd->toDateString(),
            'label' => $this->formatWeekLabel($weekStart, $weekEnd),
            'targetSpk' => 0,
            'targetDoneSpk' => 0,
            'targetPendingSpk' => 0,
        ];

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'estimated_delivery_time')
        ) {
            return $empty;
        }

        [$doneCase, $pendingCase] = $this->terminalProductionStatusCaseExpressions();
        $target = $this->spkBase()
            ->whereNotNull('estimated_delivery_time')
            ->whereBetween('estimated_delivery_time', [
                $weekStart->toDateTimeString(),
                $weekEnd->toDateTimeString(),
            ])
            ->selectRaw("
                COUNT(*) as total_count,
                SUM({$doneCase}) as done_count,
                SUM({$pendingCase}) as pending_count
            ")
            ->first();

        return [
            'start' => $weekStart->toDateString(),
            'end' => $weekEnd->toDateString(),
            'label' => $this->formatWeekLabel($weekStart, $weekEnd),
            'targetSpk' => (int) ($target->total_count ?? 0),
            'targetDoneSpk' => (int) ($target->done_count ?? 0),
            'targetPendingSpk' => (int) ($target->pending_count ?? 0),
        ];
    }

    private function formatWeekLabel(CarbonInterface $start, CarbonInterface $end): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $startMonth = $months[$start->month] ?? $start->format('F');
        $endMonth = $months[$end->month] ?? $end->format('F');

        if ($start->isSameMonth($end)) {
            return $start->day.'–'.$end->day.' '.$endMonth.' '.$end->year;
        }

        if ($start->isSameYear($end)) {
            return $start->day.' '.$startMonth.' – '.$end->day.' '.$endMonth.' '.$end->year;
        }

        return $start->day.' '.$startMonth.' '.$start->year.' – '.$end->day.' '.$endMonth.' '.$end->year;
    }

    private function formatDayLabel(CarbonInterface $day): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $day->day.' '.($months[$day->month] ?? $day->format('F')).' '.$day->year;
    }

    /**
     * @return array{
     *     total: int,
     *     draft: int,
     *     confirmed: int,
     *     inProgress: int,
     *     done: int,
     *     overdue: int,
     *     goldRequirement: string,
     *     avgLeadDays: float|null,
     *     avgEstimatedDays: float|null,
     *     avgYieldPercent: float|null
     * }
     */
    private function resolveSpkStats(): array
    {
        if (! $this->schema->hasTable('spk')) {
            return [
                'total' => 0,
                'draft' => 0,
                'confirmed' => 0,
                'inProgress' => 0,
                'done' => 0,
                'doneRangka' => 0,
                'doneBarangJadi' => 0,
                'overdue' => 0,
                'goldRequirement' => '0.000',
                'avgLeadDays' => null,
                'avgEstimatedDays' => null,
                'avgYieldPercent' => null,
            ];
        }

        // Backlog status: tahun berjalan (created_date).
        $backlogBase = $this->yearScopedSpkBase();
        $statusCounts = $this->resolveStatusCounts(clone $backlogBase, includeOverdueCount: true);
        $overdue = $statusCounts['overdue'] ?? 0;

        // Metrik bulan: dibuat ATAU estimasi delivery di periode terpilih.
        $monthScoped = $this->monthScopedSpkBase();
        $monthMetrics = $this->spkRead->monthDashboardStats($monthScoped);

        return [
            'total' => $monthMetrics['total'],
            'draft' => $statusCounts['draft'],
            'confirmed' => $statusCounts['confirmed'],
            'inProgress' => $statusCounts['inProgress'],
            'done' => $statusCounts['done'],
            'doneRangka' => $statusCounts['doneRangka'],
            'doneBarangJadi' => $statusCounts['doneBarangJadi'],
            'overdue' => $overdue,
            'goldRequirement' => $this->formatWeight($monthMetrics['goldRequirement']),
            'avgLeadDays' => $monthMetrics['avgLeadDays'],
            'avgEstimatedDays' => $monthMetrics['avgEstimatedDays'],
            'avgYieldPercent' => $monthMetrics['avgYieldPercent'],
        ];
    }

    /**
     * Overdue: Approved atau In Progress yang estimasi delivery-nya sudah lewat.
     */
    private function resolveOverdueCount(Builder $query): int
    {
        if (! $this->schema->hasColumn('spk', 'estimated_delivery_time')) {
            return 0;
        }

        return $this->applyOverdueFilter(clone $query)->count();
    }

    /**
     * Scope SPK overdue: subset Approved + In Progress dengan estimasi lewat hari ini.
     */
    private function applyOverdueFilter(Builder $query): Builder
    {
        [
            'inProgress' => $inProgressExpr,
            'confirmed' => $confirmedExpr,
            'managerApproved' => $managerApprovedExpr,
        ] = $this->statusExpressions();
        $doneExpr = $this->doneExpression();

        return $query
            ->whereRaw("NOT ({$doneExpr})")
            ->where(function (Builder $builder) use ($confirmedExpr, $managerApprovedExpr, $inProgressExpr): void {
                $builder->where(function (Builder $approved) use ($confirmedExpr, $managerApprovedExpr): void {
                    $approved->whereRaw("({$confirmedExpr})")
                        ->whereRaw("({$managerApprovedExpr})");
                })->orWhere(function (Builder $inProgress) use ($confirmedExpr, $inProgressExpr): void {
                    $inProgress->whereRaw("NOT ({$confirmedExpr})")
                        ->whereRaw("({$inProgressExpr})");
                });
            })
            ->whereNotNull('estimated_delivery_time')
            ->where('estimated_delivery_time', '<', now()->startOfDay()->toDateTimeString());
    }

    /**
     * Classify SPK into waiting-approval / Confirmed / In Progress / Done Rangka / Done Barang Jadi.
     * Draft yang belum dikirim ke produksi tidak dihitung di waiting-approval.
     *
     * @return array{
     *     draft: int,
     *     confirmed: int,
     *     inProgress: int,
     *     done: int,
     *     doneRangka: int,
     *     doneBarangJadi: int,
     *     overdue?: int
     * }
     */
    private function resolveStatusCounts(Builder $query, bool $includeOverdueCount = false): array
    {
        [
            'inProgress' => $inProgressExpr,
            'confirmed' => $confirmedExpr,
            'managerApproved' => $managerApprovedExpr,
        ] = $this->statusExpressions();
        $doneBarangJadiExpr = $this->doneBarangJadiExpression();
        $doneRangkaExpr = $this->doneRangkaExpression();
        $doneExpr = $this->doneExpression();
        $overdueSelect = '';

        if ($includeOverdueCount && $this->schema->hasColumn('spk', 'estimated_delivery_time')) {
            $overdueCase = $this->overdueCountCaseExpression();
            $overdueSelect = ", SUM({$overdueCase}) as overdue_count";
        }

        $counts = $query
            ->selectRaw("
                SUM(CASE WHEN ({$doneBarangJadiExpr}) THEN 1 ELSE 0 END) as done_barang_jadi_count,
                SUM(CASE
                    WHEN ({$doneBarangJadiExpr}) THEN 0
                    WHEN ({$doneRangkaExpr}) THEN 1
                    ELSE 0
                END) as done_rangka_count,
                SUM(CASE WHEN ({$doneExpr}) THEN 1 ELSE 0 END) as done_count,
                SUM(CASE
                    WHEN ({$doneExpr}) THEN 0
                    WHEN ({$confirmedExpr}) AND ({$managerApprovedExpr}) THEN 1
                    ELSE 0
                END) as confirmed_count,
                SUM(CASE
                    WHEN ({$doneExpr}) THEN 0
                    WHEN ({$confirmedExpr}) THEN 0
                    WHEN ({$inProgressExpr}) THEN 1
                    ELSE 0
                END) as in_progress_count,
                SUM(CASE
                    WHEN ({$doneExpr}) THEN 0
                    WHEN ({$confirmedExpr}) AND NOT ({$managerApprovedExpr}) THEN 1
                    ELSE 0
                END) as draft_count
                {$overdueSelect}
            ")
            ->first();

        $result = [
            'draft' => (int) ($counts->draft_count ?? 0),
            'confirmed' => (int) ($counts->confirmed_count ?? 0),
            'inProgress' => (int) ($counts->in_progress_count ?? 0),
            'done' => (int) ($counts->done_count ?? 0),
            'doneRangka' => (int) ($counts->done_rangka_count ?? 0),
            'doneBarangJadi' => (int) ($counts->done_barang_jadi_count ?? 0),
        ];

        if ($includeOverdueCount && $this->schema->hasColumn('spk', 'estimated_delivery_time')) {
            $result['overdue'] = (int) ($counts->overdue_count ?? 0);
        }

        return $result;
    }

    private function overdueCountCaseExpression(): string
    {
        [
            'inProgress' => $inProgressExpr,
            'confirmed' => $confirmedExpr,
            'managerApproved' => $managerApprovedExpr,
        ] = $this->statusExpressions();
        $doneExpr = $this->doneExpression();
        $todayStart = now()->startOfDay()->toDateTimeString();

        return "CASE
            WHEN ({$doneExpr}) THEN 0
            WHEN (
                (({$confirmedExpr}) AND ({$managerApprovedExpr}))
                OR (NOT ({$confirmedExpr}) AND ({$inProgressExpr}))
            )
            AND estimated_delivery_time IS NOT NULL
            AND estimated_delivery_time < '{$todayStart}'
            THEN 1
            ELSE 0
        END";
    }

    /**
     * @return array{createdSpk: int, inProcessSpk: int, overdueSpk: int}
     */
    private function resolveMonthScopedTodaySnapshot(CarbonInterface $dayStart, CarbonInterface $dayEnd): array
    {
        $empty = [
            'createdSpk' => 0,
            'inProcessSpk' => 0,
            'overdueSpk' => 0,
        ];

        if (! $this->schema->hasTable('spk')) {
            return $empty;
        }

        [
            'inProgress' => $inProgressExpr,
            'confirmed' => $confirmedExpr,
        ] = $this->statusExpressions();
        $doneExpr = $this->doneExpression();
        $dayStartSql = $dayStart->toDateTimeString();
        $dayEndSql = $dayEnd->toDateTimeString();

        $createdCase = $this->schema->hasColumn('spk', 'created_date')
            ? "CASE WHEN created_date IS NOT NULL AND created_date BETWEEN '{$dayStartSql}' AND '{$dayEndSql}' THEN 1 ELSE 0 END"
            : '0';

        $modifiedBetween = $this->schema->hasColumn('spk', 'modified_date')
            ? "modified_date IS NOT NULL AND modified_date BETWEEN '{$dayStartSql}' AND '{$dayEndSql}'"
            : '0 = 1';

        $inProcessCase = "CASE
            WHEN NOT ({$doneExpr})
            AND NOT ({$confirmedExpr})
            AND ({$inProgressExpr})
            AND ({$modifiedBetween})
            THEN 1
            ELSE 0
        END";

        $overdueCase = $this->schema->hasColumn('spk', 'estimated_delivery_time')
            ? $this->overdueCountCaseExpression()
            : '0';

        $row = $this->monthScopedSpkBase()
            ->selectRaw("
                SUM({$createdCase}) as created_count,
                SUM({$inProcessCase}) as in_process_count,
                SUM({$overdueCase}) as overdue_count
            ")
            ->first();

        return [
            'createdSpk' => (int) ($row->created_count ?? 0),
            'inProcessSpk' => (int) ($row->in_process_count ?? 0),
            'overdueSpk' => (int) ($row->overdue_count ?? 0),
        ];
    }

    /**
     * @return array{
     *     draft: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     confirmed: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     inProgress: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     overdue: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     doneRangka: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     doneBarangJadi: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>
     * }
     */
    private function resolveStatusLists(): array
    {
        $empty = [
            'draft' => [],
            'confirmed' => [],
            'inProgress' => [],
            'overdue' => [],
            'doneRangka' => [],
            'doneBarangJadi' => [],
        ];

        if (! $this->schema->hasTable('spk')) {
            return $empty;
        }

        return [
            'draft' => $this->statusListFor('draft'),
            'confirmed' => $this->statusListFor('confirmed'),
            'inProgress' => $this->statusListFor('inProgress'),
            'overdue' => $this->statusListFor('overdue'),
            'doneRangka' => $this->statusListFor(self::KEY_DONE_RANGKA),
            'doneBarangJadi' => $this->statusListFor(self::KEY_DONE_BARANG_JADI),
        ];
    }

    /**
     * @return list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>
     */
    private function statusListFor(string $status): array
    {
        [
            'inProgress' => $inProgressExpr,
            'confirmed' => $confirmedExpr,
            'managerApproved' => $managerApprovedExpr,
        ] = $this->statusExpressions();

        $query = $this->yearScopedSpkBase();

        $query = match ($status) {
            self::KEY_DONE_BARANG_JADI => $query->whereRaw($this->doneBarangJadiExpression()),
            self::KEY_DONE_RANGKA => $query
                ->whereRaw($this->doneRangkaExpression())
                ->whereRaw('NOT ('.$this->doneBarangJadiExpression().')'),
            'overdue' => $this->applyOverdueFilter($query),
            'confirmed' => $query
                ->whereRaw('NOT ('.$this->doneExpression().')')
                ->whereRaw("({$confirmedExpr})")
                ->whereRaw("({$managerApprovedExpr})"),
            'inProgress' => $query
                ->whereRaw('NOT ('.$this->doneExpression().')')
                ->whereRaw("NOT ({$confirmedExpr})")
                ->whereRaw("({$inProgressExpr})"),
            default => $query
                ->whereRaw('NOT ('.$this->doneExpression().')')
                ->whereRaw("({$confirmedExpr})")
                ->whereRaw("NOT ({$managerApprovedExpr})"),
        };

        $rows = $query
            ->orderByDesc('row_id')
            ->limit(200)
            ->get($this->spkListSelectColumns());

        return $this->mapSpkListRows($rows);
    }

    /**
     * @return array{
     *     todayCreated: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     todayInProcess: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     todayTarget: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     weekTarget: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     needsAttention: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     monthTarget: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     todayCompleted: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>
     * }
     */
    private function resolveTodayLists(): array
    {
        $empty = [
            'todayCreated' => [],
            'todayInProcess' => [],
            'todayTarget' => [],
            'weekTarget' => [],
            'needsAttention' => [],
            'monthTarget' => [],
            'todayCompleted' => [],
        ];

        if (! $this->schema->hasTable('spk')) {
            return $empty;
        }

        return [
            'todayCreated' => $this->todayListFor('todayCreated'),
            'todayInProcess' => $this->todayListFor('todayInProcess'),
            'todayCompleted' => $this->todayListFor('todayCompleted'),
            'todayTarget' => $this->todayListFor('todayTarget'),
            'weekTarget' => $this->todayListFor('weekTarget'),
            'needsAttention' => $this->todayListFor('needsAttention'),
            'monthTarget' => $this->todayListFor('monthTarget'),
        ];
    }

    /**
     * @return list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>
     */
    private function todayListFor(string $key): array
    {
        $dayStart = now()->startOfDay();
        $dayEnd = now()->endOfDay();
        $weekStart = now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = now()->endOfWeek(Carbon::SUNDAY)->endOfDay();
        $query = $this->monthScopedSpkBase();

        if ($key === 'needsAttention') {
            $spkIds = $this->resolveNeedsAttentionSpkIds();

            if ($spkIds === []) {
                return [];
            }

            $rows = $this->spkBase()
                ->whereIn('row_id', $spkIds)
                ->orderByDesc('row_id')
                ->limit(200)
                ->get($this->spkListSelectColumns());

            return $this->mapSpkListRows($rows);
        }

        $query = match ($key) {
            'monthTarget' => $this->spkBase()
                ->whereNotNull('estimated_delivery_time')
                ->whereBetween('estimated_delivery_time', [
                    $this->periodStart->toDateTimeString(),
                    $this->periodEnd->toDateTimeString(),
                ]),
            'weekTarget' => $this->spkBase()
                ->whereNotNull('estimated_delivery_time')
                ->whereBetween('estimated_delivery_time', [
                    $weekStart->toDateTimeString(),
                    $weekEnd->toDateTimeString(),
                ]),
            'todayTarget' => $query
                ->whereNotNull('estimated_delivery_time')
                ->whereBetween('estimated_delivery_time', [
                    $dayStart->toDateTimeString(),
                    $dayEnd->toDateTimeString(),
                ]),
            'todayCreated' => $this->schema->hasColumn('spk', 'created_date')
                ? $query
                    ->whereNotNull('created_date')
                    ->whereBetween('created_date', [
                        $dayStart->toDateTimeString(),
                        $dayEnd->toDateTimeString(),
                    ])
                : $query->whereRaw('0'),
            'todayCompleted' => $this->applyProductionCompletedBetweenFilter(
                $this->spkBase(),
                $dayStart,
                $dayEnd,
            ),
            default => $this->applyTodayInProcessFilter($query, $dayStart, $dayEnd),
        };

        $rows = $query
            ->orderByDesc('row_id')
            ->limit(200)
            ->get($this->spkListSelectColumns());

        return $this->mapSpkListRows($rows);
    }

    private function applyTodayInProcessFilter(
        Builder $query,
        CarbonInterface $dayStart,
        CarbonInterface $dayEnd,
    ): Builder {
        ['inProgress' => $inProgressExpr, 'confirmed' => $confirmedExpr] = $this->statusExpressions();

        $query
            ->whereRaw('NOT ('.$this->doneExpression().')')
            ->whereRaw("NOT ({$confirmedExpr})")
            ->whereRaw("({$inProgressExpr})");

        if ($this->schema->hasColumn('spk', 'modified_date')) {
            $query
                ->whereNotNull('modified_date')
                ->whereBetween('modified_date', [
                    $dayStart->toDateTimeString(),
                    $dayEnd->toDateTimeString(),
                ]);
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function spkListSelectColumns(): array
    {
        return $this->spkRead->listSelectColumns();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{
     *     spkNo: string,
     *     type: string,
     *     customer: string,
     *     item: string,
     *     typeSkuLabel: string|null,
     *     itemDescription: string|null,
     *     skuAssigned: bool,
     *     description: string,
     *     createdDate: string|null,
     *     orderDate: string|null,
     *     estimatedDelivery: string|null,
     *     status: string,
     *     lastProcess: string|null,
     *     lastProcessDate: string|null,
     *     processSlaRemainingDays: int|null
     * }>
     */
    private function mapSpkListRows($rows): array
    {
        $rawProcessDates = $this->resolveLastProcessDates($rows, 'Y-m-d H:i:s');
        $lastProcessDates = collect($rawProcessDates)
            ->map(fn (string $date): string => Carbon::parse($date)->format('d-M-Y'))
            ->all();
        $orderTypeLabels = $this->resolveOrderTypeLabels($rows);
        $typeSkuMeta = $this->resolveTypeSkuMeta($rows);
        $doneKinds = $this->completions->completedProductionKinds(
            $rows
                ->map(fn (object $row): int => (int) ($row->row_id ?? 0))
                ->filter(fn (int $id): bool => $id > 0)
                ->values()
                ->all(),
        );
        $processMapper = new SpkProcessMapper;
        $slaResolver = $this->processSla;
        $today = now()->startOfDay();

        return $rows->map(function (object $row) use (
            $rawProcessDates,
            $lastProcessDates,
            $orderTypeLabels,
            $typeSkuMeta,
            $doneKinds,
            $processMapper,
            $slaResolver,
            $today,
        ): array {
            $spkId = (int) ($row->row_id ?? 0);
            $production = new Production([
                'status' => (string) ($row->status ?? ''),
                'is_inprocess' => (int) ($row->is_inprocess ?? 0),
                'last_process' => $row->last_process ?? null,
            ]);
            $production->row_id = $spkId;

            $meta = $typeSkuMeta[$spkId] ?? [
                'typeSkuLabel' => null,
                'itemDescription' => null,
                'skuAssigned' => false,
                'description' => '-',
            ];

            return [
                'spkNo' => filled($row->spk_no ?? null) ? (string) $row->spk_no : '-',
                'type' => filled($row->spk_type ?? null) ? (string) $row->spk_type : '-',
                'customer' => $orderTypeLabels[$spkId] ?? '—',
                'item' => filled($row->item_name ?? null) ? (string) $row->item_name : '-',
                'typeSkuLabel' => $meta['typeSkuLabel'],
                'itemDescription' => $meta['itemDescription'],
                'skuAssigned' => $meta['skuAssigned'],
                'description' => $meta['description'],
                'createdDate' => filled($row->created_date ?? null)
                    ? Carbon::parse((string) $row->created_date)->format('d-M-Y')
                    : null,
                'orderDate' => filled($row->order_date ?? null)
                    ? Carbon::parse((string) $row->order_date)->format('d-M-Y')
                    : null,
                'estimatedDelivery' => filled($row->estimated_delivery_time ?? null)
                    ? Carbon::parse((string) $row->estimated_delivery_time)->format('d-M-Y')
                    : null,
                'status' => self::backlogStatusLabel($production, $doneKinds[$spkId] ?? false),
                'lastProcess' => filled($row->last_process ?? null)
                    ? (string) $row->last_process
                    : null,
                'lastProcessDate' => $lastProcessDates[$spkId] ?? null,
                'processSlaRemainingDays' => $this->resolveProcessSlaRemainingDays(
                    filled($row->last_process ?? null) ? (string) $row->last_process : null,
                    $rawProcessDates[$spkId] ?? null,
                    $processMapper,
                    $slaResolver,
                    $today,
                ),
            ];
        })->values()->all();
    }

    /**
     * Sisa hari kalender sampai deadline SLA proses (positif = sisa, negatif = lewat).
     */
    private function resolveProcessSlaRemainingDays(
        ?string $lastProcess,
        ?string $processStartedAt,
        SpkProcessMapper $processMapper,
        SpkProcessSlaResolver $slaResolver,
        CarbonInterface $today,
    ): ?int {
        if ($lastProcess === null || $lastProcess === '' || $processStartedAt === null) {
            return null;
        }

        $processKey = $processMapper->processKeyForLastProcess($lastProcess);

        if ($processKey === null) {
            return null;
        }

        $workingDays = $slaResolver->targetFor($processKey);

        if ($workingDays === null || $workingDays <= 0) {
            return null;
        }

        $deadline = $slaResolver
            ->slaDeadlineDate(Carbon::parse($processStartedAt), $workingDays)
            ->startOfDay();

        return (int) $today->copy()->startOfDay()->diffInDays($deadline, false);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array<int, array{typeSkuLabel: string|null, itemDescription: string|null, skuAssigned: bool, description: string}>
     */
    private function resolveTypeSkuMeta(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $skuIds = $rows
            ->map(fn (object $row): int => (int) ($row->sku_id ?? 0))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $prefixIds = $rows
            ->map(fn (object $row): int => (int) ($row->category_prefix_id ?? 0))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $missingSkuIds = array_values(array_filter(
            $skuIds,
            fn (int $id): bool => ! array_key_exists($id, $this->skuMasterCache),
        ));

        if ($missingSkuIds !== []) {
            foreach (SkuMaster::query()
                ->whereIn('id', $missingSkuIds)
                ->get(['id', 'sku_code']) as $sku) {
                $this->skuMasterCache[(int) $sku->id] = $sku;
            }
        }

        $missingPrefixIds = array_values(array_filter(
            $prefixIds,
            fn (int $id): bool => ! array_key_exists($id, $this->skuPrefixCache),
        ));

        if ($missingPrefixIds !== []) {
            foreach (SkuPrefixCategory::query()
                ->whereIn('id', $missingPrefixIds)
                ->get(['id', 'prefix']) as $prefix) {
                $this->skuPrefixCache[(int) $prefix->id] = $prefix;
            }
        }

        $skus = collect();

        foreach ($skuIds as $skuId) {
            if (array_key_exists($skuId, $this->skuMasterCache)) {
                $skus->put($skuId, $this->skuMasterCache[$skuId]);
            }
        }

        $prefixes = collect();

        foreach ($prefixIds as $prefixId) {
            if (array_key_exists($prefixId, $this->skuPrefixCache)) {
                $prefixes->put($prefixId, $this->skuPrefixCache[$prefixId]);
            }
        }

        /** @var array<int, array{typeSkuLabel: string|null, itemDescription: string|null, skuAssigned: bool, description: string}> $meta */
        $meta = [];

        foreach ($rows as $row) {
            $spkId = (int) ($row->row_id ?? 0);

            if ($spkId <= 0) {
                continue;
            }

            $skuId = (int) ($row->sku_id ?? 0);
            $sku = $skuId > 0 ? $skus->get($skuId) : null;
            $skuAssigned = $sku !== null;

            $typeSkuLabel = null;

            if ($skuAssigned) {
                $prefixId = (int) ($row->category_prefix_id ?? 0);
                $typeCode = trim((string) ($prefixes->get($prefixId)?->prefix ?? ''));
                $skuCode = trim((string) ($sku->sku_code ?? ''));
                $parts = array_values(array_filter(
                    [$typeCode, $skuCode],
                    fn (string $part): bool => $part !== '',
                ));
                $typeSkuLabel = $parts !== [] ? implode(' | ', $parts) : null;
            }

            $itemDescription = null;

            if (filled($row->description ?? null)) {
                $description = trim((string) $row->description);
                $itemDescription = $description !== '' ? $description : null;
            }

            $searchParts = array_values(array_filter([
                $typeSkuLabel,
                $itemDescription,
                $skuAssigned ? null : 'belum assign SKU',
            ], fn (?string $part): bool => filled($part)));

            $meta[$spkId] = [
                'typeSkuLabel' => $typeSkuLabel,
                'itemDescription' => $itemDescription,
                'skuAssigned' => $skuAssigned,
                'description' => $searchParts !== [] ? implode(' ', $searchParts) : '-',
            ];
        }

        return $meta;
    }

    /**
     * Label sekunder kolom Tipe Produksi (no request/nama), sama seperti list SPK.
     *
     * @param  Collection<int, object>  $rows
     * @return array<int, string>
     */
    private function resolveOrderTypeLabels(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $requestOrders = app(RequestOrderRepository::class);
        $requestRows = $requestOrders->rowsByDocNos(
            $rows
                ->filter(fn (object $row): bool => ($row->spk_type ?? null) === 'Pesanan'
                    && filled($row->request_order_no ?? null))
                ->map(fn (object $row): string => (string) $row->request_order_no)
                ->unique()
                ->values()
                ->all(),
        );

        /** @var array<int, string> $labels */
        $labels = [];

        foreach ($rows as $row) {
            $spkId = (int) ($row->row_id ?? 0);

            if ($spkId <= 0) {
                continue;
            }

            $customerName = filled($row->customer_name ?? null)
                ? (string) $row->customer_name
                : '';

            if (($row->spk_type ?? null) !== 'Pesanan') {
                $labels[$spkId] = $customerName !== '' ? $customerName : '—';

                continue;
            }

            $orderNo = filled($row->request_order_no ?? null)
                ? (string) $row->request_order_no
                : '';

            if ($orderNo === '') {
                $labels[$spkId] = $customerName !== '' ? $customerName : '—';

                continue;
            }

            $requestRow = $requestRows[$orderNo] ?? null;

            if ($requestRow === null) {
                $labels[$spkId] = $requestOrders->pesananDisplayLabel(
                    $orderNo,
                    $customerName !== '' ? $customerName : '-',
                );

                continue;
            }

            $labels[$spkId] = $requestOrders->pesananDisplayLabel(
                (string) $requestRow->doc_no,
                $customerName !== ''
                    ? $customerName
                    : (filled($requestRow->customer_name) ? (string) $requestRow->customer_name : '-'),
                $requestRow->is_fully_paid,
            );
        }

        return $labels;
    }

    /**
     * Ambil tanggal proses terakhir dari tabel proses yang sesuai last_process (bukan modified_date SPK).
     *
     * @param  Collection<int, object>  $rows
     * @return array<int, string>
     */
    private function resolveLastProcessDates(Collection $rows, string $format = 'd-M-Y H:i'): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $mapper = new SpkProcessMapper;

        $pendingRows = $rows->filter(function (object $row): bool {
            if (! filled($row->last_process ?? null) || ! filled($row->row_id ?? null)) {
                return false;
            }

            return ! array_key_exists((int) $row->row_id, $this->lastProcessDateCache);
        });

        if ($pendingRows->isNotEmpty()) {
            $groups = $pendingRows->groupBy(fn (object $row): string => trim((string) $row->last_process));

            foreach ($groups as $lastProcess => $groupRows) {
                $tables = $mapper->tablesForLastProcess((string) $lastProcess);

                if ($tables === []) {
                    continue;
                }

                /** @var list<int> $spkIds */
                $spkIds = $groupRows
                    ->map(fn (object $row): int => (int) $row->row_id)
                    ->unique()
                    ->values()
                    ->all();

                foreach ($tables as $table) {
                    foreach ($this->fetchLatestProcessDates($table, $spkIds) as $spkId => $processDate) {
                        $existing = $this->lastProcessDateCache[$spkId] ?? null;

                        if ($existing === null || Carbon::parse($processDate)->gt(Carbon::parse($existing))) {
                            $this->lastProcessDateCache[$spkId] = (string) $processDate;
                        }
                    }
                }
            }
        }

        /** @var array<int, string> $datesBySpkId */
        $datesBySpkId = [];

        foreach ($rows as $row) {
            $spkId = (int) ($row->row_id ?? 0);

            if ($spkId <= 0 || ! array_key_exists($spkId, $this->lastProcessDateCache)) {
                continue;
            }

            $datesBySpkId[$spkId] = $this->lastProcessDateCache[$spkId];
        }

        return collect($datesBySpkId)
            ->map(fn (string $date): string => Carbon::parse($date)->format($format))
            ->all();
    }

    /**
     * @param  list<int>  $spkIds
     * @return array<int, string>
     */
    private function fetchLatestProcessDates(string $table, array $spkIds): array
    {
        return $this->processDates->latestDatesForSpks($table, $spkIds);
    }

    /**
     * DONE BARANG JADI: Poles Chrome (PFGDONE/PFG040),
     * RPFDONE / RFHDONE for Exchange/Refund/Reparasi,
     * or Poles Rangka selesai dengan proses terakhir / Pasang Batu selesai (DMTDONE).
     */
    private function doneBarangJadiExpression(): string
    {
        $expressions = [];
        $refTypes = collect(SpkService::REFERENCE_TYPES)
            ->map(fn (string $type): string => "'{$type}'")
            ->implode(', ');

        if ($this->schema->hasTable('polishfinishedgood')) {
            $statuses = collect(self::POLES_CHROME_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $deleted = $this->schema->hasColumn('polishfinishedgood', 'is_deleted')
                ? 'AND COALESCE(pfg.is_deleted, 0) = 0'
                : '';

            $expressions[] = "EXISTS (
                SELECT 1
                FROM polishfinishedgood pfg
                WHERE pfg.spk_id = spk.row_id
                  AND pfg.status IN ({$statuses})
                  {$deleted}
            )";

            $refStatuses = collect(self::POLES_BARANG_JADI_REF_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $expressions[] = "EXISTS (
                SELECT 1
                FROM polishfinishedgood pfg
                WHERE pfg.spk_id = spk.row_id
                  AND pfg.status IN ({$refStatuses})
                  AND spk.spk_type IN ({$refTypes})
                  {$deleted}
            )";
        }

        if ($this->schema->hasTable('finishinghandmade')) {
            $refStatuses = collect(self::FINISHING_REF_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $deleted = $this->schema->hasColumn('finishinghandmade', 'is_deleted')
                ? 'AND COALESCE(fhm.is_deleted, 0) = 0'
                : '';

            $expressions[] = "EXISTS (
                SELECT 1
                FROM finishinghandmade fhm
                WHERE fhm.spk_id = spk.row_id
                  AND fhm.status IN ({$refStatuses})
                  AND spk.spk_type IN ({$refTypes})
                  {$deleted}
            )";
        }

        if (
            $this->schema->hasTable('polishframe')
            && $this->schema->hasColumn('spk', 'last_process')
        ) {
            $rangkaStatuses = collect(self::POLES_RANGKA_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $pfDeleted = $this->schema->hasColumn('polishframe', 'is_deleted')
                ? 'AND COALESCE(pf_track.is_deleted, 0) = 0'
                : '';

            $pasangBatuParts = [
                "UPPER(TRIM(COALESCE(spk.last_process, ''))) = 'PASANG BATU'",
            ];

            if ($this->schema->hasTable('diamondmounting')) {
                $pasangBatuStatuses = collect(self::PASANG_BATU_DONE_STATUSES)
                    ->map(fn (string $status): string => "'{$status}'")
                    ->implode(', ');

                $dmDeleted = $this->schema->hasColumn('diamondmounting', 'is_deleted')
                    ? 'AND COALESCE(dm_track.is_deleted, 0) = 0'
                    : '';

                $pasangBatuParts[] = "EXISTS (
                    SELECT 1
                    FROM diamondmounting dm_track
                    WHERE dm_track.spk_id = spk.row_id
                      AND dm_track.status IN ({$pasangBatuStatuses})
                      {$dmDeleted}
                )";
            }

            $pasangBatuCondition = '('.implode(' OR ', $pasangBatuParts).')';

            $expressions[] = "(
                EXISTS (
                    SELECT 1
                    FROM polishframe pf_track
                    WHERE pf_track.spk_id = spk.row_id
                      AND pf_track.status IN ({$rangkaStatuses})
                      {$pfDeleted}
                )
                AND {$pasangBatuCondition}
            )";
        }

        if ($expressions === []) {
            return '0';
        }

        return '('.implode(' OR ', $expressions).')';
    }

    /**
     * DONE RANGKA: Poles Rangka (PRKDONE/PRK040) tanpa proses Pasang Batu / Poles Chrome.
     */
    private function doneRangkaExpression(): string
    {
        if (! $this->schema->hasTable('polishframe')) {
            return '0';
        }

        $statuses = collect(self::POLES_RANGKA_DONE_STATUSES)
            ->map(fn (string $status): string => "'{$status}'")
            ->implode(', ');

        $deleted = $this->schema->hasColumn('polishframe', 'is_deleted')
            ? 'AND COALESCE(pf.is_deleted, 0) = 0'
            : '';

        $withoutLaterProcesses = $this->withoutPasangBatuOrPolesChromeExpression('spk.row_id');

        return "(EXISTS (
            SELECT 1
            FROM polishframe pf
            WHERE pf.spk_id = spk.row_id
              AND pf.status IN ({$statuses})
              {$deleted}
        ) AND {$withoutLaterProcesses})";
    }

    /**
     * SPK belum punya dokumen Pasang Batu (diamondmounting/diamondunload)
     * maupun Poles Chrome (polishfinishedgood).
     */
    private function withoutPasangBatuOrPolesChromeExpression(string $spkIdColumn): string
    {
        $parts = [];

        foreach (self::PASANG_BATU_OR_POLES_CHROME_TABLES as $table) {
            if (! $this->schema->hasTable($table)) {
                continue;
            }

            $alias = match ($table) {
                'diamondmounting' => 'dm',
                'diamondunload' => 'du',
                'polishfinishedgood' => 'pfg_any',
                default => 'proc',
            };

            $deleted = $this->schema->hasColumn($table, 'is_deleted')
                ? "AND COALESCE({$alias}.is_deleted, 0) = 0"
                : '';

            $parts[] = "NOT EXISTS (
                SELECT 1
                FROM {$table} {$alias}
                WHERE {$alias}.spk_id = {$spkIdColumn}
                  {$deleted}
            )";
        }

        if ($parts === []) {
            return '1';
        }

        return '('.implode(' AND ', $parts).')';
    }

    /**
     * Selesai produksi: DONE BARANG JADI atau DONE RANGKA.
     */
    private function doneExpression(): string
    {
        $expressions = array_values(array_filter([
            $this->doneBarangJadiExpression(),
            $this->doneRangkaExpression(),
        ], fn (string $expression): bool => $expression !== '0'));

        if ($expressions === []) {
            return '0';
        }

        return '('.implode(' OR ', $expressions).')';
    }

    /**
     * Batasi query ke SPK dengan status DONE (Rangka) atau DONE (Barang Jadi).
     */
    public function constrainToCompletedProduction(\Illuminate\Contracts\Database\Query\Builder $query): void
    {
        $expression = $this->doneExpression();

        if ($expression === '0') {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereRaw($expression);
    }

    /**
     * Batasi query ke SPK yang belum DONE (Barang Jadi).
     */
    public function constrainToNotDoneBarangJadi(\Illuminate\Contracts\Database\Query\Builder $query): void
    {
        $expression = $this->doneBarangJadiExpression();

        if ($expression === '0') {
            return;
        }

        $query->whereRaw('NOT ('.$expression.')');
    }

    /**
     * Batasi query ke DONE (Rangka) saja, DONE (Barang Jadi) saja, atau keduanya (default).
     */
    public function constrainToCompletedProductionKind(
        \Illuminate\Contracts\Database\Query\Builder $query,
        ?string $kind = null,
    ): void {
        if ($kind === self::KEY_DONE_BARANG_JADI) {
            $expression = $this->doneBarangJadiExpression();

            if ($expression === '0') {
                $query->whereRaw('0 = 1');

                return;
            }

            $query->whereRaw($expression);

            return;
        }

        if ($kind === self::KEY_DONE_RANGKA) {
            $doneRangka = $this->doneRangkaExpression();
            $doneBarangJadi = $this->doneBarangJadiExpression();

            if ($doneRangka === '0') {
                $query->whereRaw('0 = 1');

                return;
            }

            $query->whereRaw($doneRangka);

            if ($doneBarangJadi !== '0') {
                $query->whereRaw('NOT ('.$doneBarangJadi.')');
            }

            return;
        }

        $this->constrainToCompletedProduction($query);
    }

    /**
     * @return array{inProgress: string, confirmed: string, unsentDraft: string, managerApproved: string}
     */
    private function statusExpressions(): array
    {
        $hasLastProcess = $this->schema->hasColumn('spk', 'last_process');
        $hasInProcess = $this->schema->hasColumn('spk', 'is_inprocess');
        $hasStatus = $this->schema->hasColumn('spk', 'status');

        $confirmedParts = [];

        if ($hasStatus) {
            $approved = SpkApprovalService::STATUS_DONE;
            $confirmedParts[] = "UPPER(TRIM(COALESCE(status, ''))) = '{$approved}'";
        }

        if ($hasInProcess) {
            $confirmedParts[] = 'COALESCE(is_inprocess, 0) = 0';
        }

        if ($hasLastProcess) {
            $confirmedParts[] = 'last_process IS NULL';
        }

        $confirmed = ($hasStatus && $confirmedParts !== [])
            ? implode(' AND ', $confirmedParts)
            : '0';

        // In Progress: sudah ada jejak proses atau flag in-process aktif.
        $inProgressParts = [];

        if ($hasLastProcess) {
            $inProgressParts[] = 'last_process IS NOT NULL';
        }

        if ($hasInProcess) {
            $inProgressParts[] = 'COALESCE(is_inprocess, 0) != 0';
        }

        $inProgress = $inProgressParts !== []
            ? implode(' OR ', $inProgressParts)
            : '0';

        $unsentDraft = $hasStatus
            ? "UPPER(TRIM(COALESCE(status, ''))) IN ('', '0', 'DRAFT')"
            : '0';

        return [
            'inProgress' => $inProgress,
            'confirmed' => $confirmed,
            'unsentDraft' => $unsentDraft,
            'managerApproved' => $this->managerApprovedExpression(),
        ];
    }

    private function managerApprovedExpression(): string
    {
        if (
            ! $this->schema->hasTable('sysapproval')
            || ! $this->schema->hasColumn('sysapproval', 'doc_id')
            || ! $this->schema->hasColumn('sysapproval', 'doc_name')
            || ! $this->schema->hasColumn('sysapproval', 'approve')
            || ! $this->schema->hasColumn('sysapproval', 'status')
        ) {
            return '0';
        }

        $ok = SpkApprovalService::APPROVE_OK;
        $done = SpkApprovalService::STATUS_DONE;
        $docName = SpkApprovalService::DOC_NAME;

        $deleted = '';

        if ($this->schema->hasColumn('sysapproval', 'is_deleted')) {
            $deleted = 'AND (a.is_deleted IS NULL OR a.is_deleted = 0)';
        }

        return "EXISTS (
            SELECT 1
            FROM sysapproval a
            WHERE a.doc_name = '{$docName}'
                AND a.doc_id = spk.row_id
                AND UPPER(TRIM(COALESCE(a.approve, ''))) = '{$ok}'
                AND UPPER(TRIM(COALESCE(a.status, ''))) = '{$done}'
                {$deleted}
        )";
    }

    /**
     * Planning produksi harian (estimasi selesai di bulan terpilih):
     * selesai = status produksi terminal (done), belum = masih dalam target estimasi.
     *
     * @return array{
     *     doneTotal: int,
     *     pendingTotal: int,
     *     days: list<array{date: string, label: string, done: int, pending: int}>
     * }
     */
    private function resolvePlanningDaily(): array
    {
        $emptyDays = $this->buildEmptyPlanningDays();

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'estimated_delivery_time')
        ) {
            return [
                'doneTotal' => 0,
                'pendingTotal' => 0,
                'days' => $emptyDays,
            ];
        }

        $doneExpr = $this->doneExpression();
        $rows = $this->monthScopedSpkBase()
            ->whereNotNull('estimated_delivery_time')
            ->whereBetween('estimated_delivery_time', [
                $this->periodStart->toDateTimeString(),
                $this->periodEnd->toDateTimeString(),
            ])
            ->selectRaw("
                DATE(estimated_delivery_time) as planning_date,
                SUM(CASE WHEN ({$doneExpr}) THEN 1 ELSE 0 END) as done_count,
                SUM(CASE WHEN ({$doneExpr}) THEN 0 ELSE 1 END) as pending_count
            ")
            ->groupByRaw('DATE(estimated_delivery_time)')
            ->orderBy('planning_date')
            ->get()
            ->keyBy(fn (object $row): string => (string) $row->planning_date);

        $days = [];
        $doneTotal = 0;
        $pendingTotal = 0;

        foreach ($emptyDays as $day) {
            $row = $rows->get($day['date']);
            $done = (int) ($row->done_count ?? 0);
            $pending = (int) ($row->pending_count ?? 0);
            $doneTotal += $done;
            $pendingTotal += $pending;

            $days[] = [
                'date' => $day['date'],
                'label' => $day['label'],
                'done' => $done,
                'pending' => $pending,
            ];
        }

        return [
            'doneTotal' => $doneTotal,
            'pendingTotal' => $pendingTotal,
            'days' => $days,
        ];
    }

    /**
     * Jumlah SPK yang dibuat per tanggal pada bulan terpilih.
     *
     * @return array{
     *     total: int,
     *     days: list<array{date: string, label: string, dateLabel: string, total: int}>
     * }
     */
    private function resolveCreatedDaily(): array
    {
        $days = [];
        $cursor = $this->periodStart->copy()->startOfDay();
        $end = $this->periodEnd->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $days[$cursor->toDateString()] = [
                'date' => $cursor->toDateString(),
                'label' => $cursor->format('j'),
                'dateLabel' => $cursor->format('d-M-Y'),
                'total' => 0,
            ];
            $cursor->addDay();
        }

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'created_date')
        ) {
            return [
                'total' => 0,
                'days' => array_values($days),
            ];
        }

        $rows = $this->spkBase()
            ->whereNotNull('created_date')
            ->whereBetween('created_date', [
                $this->periodStart->toDateTimeString(),
                $this->periodEnd->toDateTimeString(),
            ])
            ->selectRaw('DATE(created_date) as created_day, COUNT(*) as total_count')
            ->groupByRaw('DATE(created_date)')
            ->get();

        $total = 0;

        foreach ($rows as $row) {
            $date = Carbon::parse((string) $row->created_day)->toDateString();
            $count = (int) $row->total_count;

            if (! array_key_exists($date, $days)) {
                continue;
            }

            $days[$date]['total'] = $count;
            $total += $count;
        }

        return [
            'total' => $total,
            'days' => array_values($days),
        ];
    }

    /**
     * @return list<array{date: string, label: string, done: int, pending: int}>
     */
    private function buildEmptyPlanningDays(): array
    {
        $days = [];
        $cursor = $this->periodStart->copy()->startOfDay();
        $end = $this->periodEnd->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $days[] = [
                'date' => $cursor->toDateString(),
                'label' => $cursor->format('j'),
                'done' => 0,
                'pending' => 0,
            ];
            $cursor->addDay();
        }

        return $days;
    }

    /**
     * Planning estimasi vs realisasi produksi (cluster per Tipe Item / category_prefix_id).
     * Scope: hanya SPK dengan estimated delivery di bulan terpilih.
     * Estimasi = total SPK, Realisasi = SPK dengan proses produksi terminal.
     *
     * @return array{
     *     spkCount: int,
     *     qtyTotal: int,
     *     byItem: list<array{label: string, count: int, qty: int, percent: string}>,
     *     byType: list<array{label: string, count: int, qty: int, percent: string}>,
     *     types: list<string>,
     *     byItemType: list<array{item: string, total: int, values: array<string, int>}>
     * }
     */
    private function resolveProductionForecast(): array
    {
        $empty = [
            'spkCount' => 0,
            'qtyTotal' => 0,
            'byItem' => [],
            'byType' => [],
            'types' => [],
            'byItemType' => [],
        ];

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'estimated_delivery_time')
        ) {
            return $empty;
        }

        $base = $this->planningBaseQuery();

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as spk_count, SUM(COALESCE(qty, 1)) as qty_total')
            ->first();

        $spkCount = (int) ($totals->spk_count ?? 0);
        $qtyTotal = (int) round((float) ($totals->qty_total ?? 0));
        [$byItem, $clustered] = $this->planningTipeItemBreakdown(clone $base, 12);

        return [
            'spkCount' => $spkCount,
            'qtyTotal' => $qtyTotal,
            'byItem' => $byItem,
            'byType' => $this->forecastDistribution((clone $base), 'spk_type', 10),
            'types' => $clustered['types'],
            'byItemType' => $clustered['rows'],
        ];
    }

    /**
     * Satu query grup prefix: byItem (distribusi) + matriks Estimasi/Realisasi.
     *
     * @return array{
     *     0: list<array{label: string, count: int, qty: int, percent: string}>,
     *     1: array{
     *         types: list<string>,
     *         rows: list<array{item: string, total: int, values: array<string, int>}>
     *     }
     * }
     */
    private function planningTipeItemBreakdown(Builder $base, int $itemLimit): array
    {
        $emptyMatrix = [
            'types' => [],
            'rows' => [],
        ];

        if (! $this->spkHasCategoryPrefixColumn()) {
            return [[], $emptyMatrix];
        }

        $groupExpr = $this->tipeItemPrefixIdGroupExpression();
        $doneExpr = $this->doneExpression();

        $rows = $base
            ->selectRaw("
                {$groupExpr} as prefix_group,
                COUNT(*) as estimasi_count,
                SUM(CASE WHEN ({$doneExpr}) THEN 1 ELSE 0 END) as realisasi_count,
                SUM(COALESCE(qty, 1)) as aggregate_qty
            ")
            ->groupByRaw($groupExpr)
            ->orderByDesc('estimasi_count')
            ->limit($itemLimit)
            ->get();

        if ($rows->isEmpty()) {
            return [[], [
                'types' => ['Estimasi', 'Realisasi'],
                'rows' => [],
            ]];
        }

        $types = ['Estimasi', 'Realisasi'];

        $prefixIds = $rows
            ->map(fn (object $row): int => (int) $row->prefix_group)
            ->unique()
            ->values()
            ->all();
        $labels = $this->resolveTipeItemLabels($prefixIds);
        $total = (int) $rows->sum('estimasi_count');

        $byItem = $rows->map(function (object $row) use ($labels, $total): array {
            $prefixGroup = (int) $row->prefix_group;
            $count = (int) $row->estimasi_count;
            $label = $labels[$prefixGroup] ?? ($prefixGroup > 0 ? "Tipe Item #{$prefixGroup}" : 'Custom');

            return [
                'label' => $label,
                'count' => $count,
                'qty' => (int) round((float) $row->aggregate_qty),
                'percent' => $total > 0
                    ? number_format(($count / $total) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();

        $matrixRows = $rows->map(function (object $row) use ($types, $labels): array {
            $prefixGroup = (int) $row->prefix_group;
            $estimasi = (int) $row->estimasi_count;
            $realisasi = (int) $row->realisasi_count;
            $item = $labels[$prefixGroup] ?? ($prefixGroup > 0 ? "Tipe Item #{$prefixGroup}" : 'Custom');

            return [
                'item' => $item,
                'total' => $estimasi,
                'values' => [
                    $types[0] => $estimasi,
                    $types[1] => $realisasi,
                ],
            ];
        })->values()->all();

        return [$byItem, [
            'types' => $types,
            'rows' => $matrixRows,
        ]];
    }

    /**
     * Basis query planning: SPK dengan estimated delivery di periode terpilih.
     */
    private function planningBaseQuery(): Builder
    {
        $query = $this->spkBase();
        $this->applyPeriodFilter($query, 'estimated_delivery_time');

        return $query;
    }

    /**
     * @return list<array{label: string, count: int, qty: int, percent: string}>
     */
    private function forecastDistribution(Builder $base, string $column, int $limit): array
    {
        $allowed = ['spk_type'];

        if (
            ! in_array($column, $allowed, true)
            || ! $this->schema->hasColumn('spk', $column)
        ) {
            return [];
        }

        $rows = $base
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->selectRaw("TRIM(`{$column}`) as label, COUNT(*) as aggregate_count, SUM(COALESCE(qty, 1)) as aggregate_qty")
            ->groupByRaw("TRIM(`{$column}`)")
            ->orderByDesc('aggregate_count')
            ->limit($limit)
            ->get();

        $total = (int) $rows->sum('aggregate_count');

        return $rows->map(function (object $row) use ($total): array {
            $count = (int) $row->aggregate_count;
            $label = trim((string) $row->label);

            return [
                'label' => $label !== '' ? $label : 'Lainnya',
                'count' => $count,
                'qty' => (int) round((float) $row->aggregate_qty),
                'percent' => $total > 0
                    ? number_format(($count / $total) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    /**
     * Distribusi SPK per Tipe Item (scope: produksi selesai di bulan terpilih).
     * Tanpa category_prefix_id digabung sebagai "Custom".
     *
     * @return list<array{label: string, count: int, qty: int, percent: string}>
     */
    private function resolveItemDistribution(int $limit): array
    {
        if (! $this->schema->hasTable('spk')) {
            return [];
        }

        if ($this->spkHasCategoryPrefixColumn()) {
            return $this->aggregateTipeItemDistribution($this->monthProductionCompletedSpkBase(), $limit);
        }

        return [];
    }

    /**
     * Distribusi SPK per Tipe Item (category_prefix_id → sku_prefix_categories).
     *
     * @return list<array{label: string, count: int, qty: int, percent: string}>
     */
    private function aggregateTipeItemDistribution(Builder $base, int $limit, string $orderColumn = 'aggregate_count'): array
    {
        if (! $this->spkHasCategoryPrefixColumn()) {
            return [];
        }

        $groupExpr = $this->tipeItemPrefixIdGroupExpression();
        $orderSql = $orderColumn === 'qty_total' ? 'aggregate_qty' : 'aggregate_count';

        $rows = (clone $base)
            ->selectRaw("{$groupExpr} as prefix_group, COUNT(*) as aggregate_count, SUM(COALESCE(qty, 1)) as aggregate_qty")
            ->groupByRaw($groupExpr)
            ->orderByDesc($orderSql)
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $prefixIds = $rows
            ->map(fn (object $row): int => (int) $row->prefix_group)
            ->unique()
            ->values()
            ->all();
        $labels = $this->resolveTipeItemLabels($prefixIds);
        $total = (int) $rows->sum('aggregate_count');

        return $rows->map(function (object $row) use ($labels, $total): array {
            $prefixGroup = (int) $row->prefix_group;
            $count = (int) $row->aggregate_count;
            $label = $labels[$prefixGroup] ?? ($prefixGroup > 0 ? "Tipe Item #{$prefixGroup}" : 'Custom');

            return [
                'label' => $label,
                'count' => $count,
                'qty' => (int) round((float) $row->aggregate_qty),
                'percent' => $total > 0
                    ? number_format(($count / $total) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    private function spkHasCategoryPrefixColumn(): bool
    {
        return $this->schema->hasTable('spk')
            && $this->schema->hasColumn('spk', 'category_prefix_id');
    }

    private function tipeItemPrefixIdGroupExpression(): string
    {
        return 'CASE
            WHEN category_prefix_id IS NULL OR category_prefix_id <= 0 THEN 0
            ELSE category_prefix_id
        END';
    }

    /**
     * @param  list<int>  $prefixIds
     * @return array<int, string>
     */
    private function resolveTipeItemLabels(array $prefixIds): array
    {
        /** @var array<int, string> $labels */
        $labels = [];

        $realIds = [];

        foreach ($prefixIds as $prefixId) {
            $id = (int) $prefixId;

            if ($id <= 0) {
                $labels[$id] = 'Custom';

                continue;
            }

            if (array_key_exists($id, $this->tipeItemLabelCache)) {
                $labels[$id] = $this->tipeItemLabelCache[$id];
            } else {
                $realIds[] = $id;
            }
        }

        if ($realIds !== []) {
            $categories = SkuPrefixCategory::query()
                ->whereIn('id', $realIds)
                ->get(['id', 'category', 'prefix']);

            foreach ($categories as $category) {
                $label = $category->chartLabel();
                $id = (int) $category->id;
                $this->tipeItemLabelCache[$id] = $label;
                $labels[$id] = $label;
            }

            foreach ($realIds as $id) {
                if (! array_key_exists($id, $labels)) {
                    $fallback = "Tipe Item #{$id}";
                    $this->tipeItemLabelCache[$id] = $fallback;
                    $labels[$id] = $fallback;
                }
            }
        }

        return $labels;
    }

    /**
     * Bottleneck: SPK in progress yang sudah lewat SLA proses terakhir,
     * dikelompokkan per proses (scope: dibuat ATAU estimasi delivery di bulan terpilih).
     *
     * @return list<array{label: string, count: int}>
     */
    private function resolveInProgressByProcess(): array
    {
        /** @var array<string, int> $counts */
        $counts = [];

        foreach ($this->bottleneckSpkRows() as $row) {
            $processKey = (string) ($row->process_key ?? '');

            if ($processKey === '') {
                continue;
            }

            $counts[$processKey] = ($counts[$processKey] ?? 0) + 1;
        }

        return collect($counts)
            ->map(fn (int $count, string $label): array => [
                'label' => $label,
                'count' => $count,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * Daftar SPK untuk dialog detail tiap chart dashboard.
     *
     * @return array{
     *     productionTypes: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     itemDistribution: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     bottleneck: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>,
     *     forecast: list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>
     * }
     */
    private function resolveChartLists(): array
    {
        $empty = [
            'productionTypes' => [],
            'itemDistribution' => [],
            'bottleneck' => [],
            'forecast' => [],
        ];

        if (! $this->schema->hasTable('spk')) {
            return $empty;
        }

        return [
            'productionTypes' => $this->chartListFor('productionTypes'),
            'itemDistribution' => $this->chartListFor('itemDistribution'),
            'bottleneck' => $this->chartListFor('bottleneck'),
            'forecast' => $this->chartListFor('forecast'),
        ];
    }

    /**
     * @return list<array{spkNo: string, type: string, customer: string, item: string, orderDate: string|null, estimatedDelivery: string|null, status: string, lastProcess: string|null, lastProcessDate: string|null}>
     */
    private function chartListFor(string $key): array
    {
        if ($key === 'bottleneck') {
            $spkIds = $this->bottleneckSpkRows()
                ->map(fn (object $row): int => (int) $row->row_id)
                ->unique()
                ->values()
                ->take(200)
                ->all();

            if ($spkIds === []) {
                return [];
            }

            $rows = $this->spkBase()
                ->whereIn('row_id', $spkIds)
                ->orderByDesc('row_id')
                ->limit(200)
                ->get($this->spkListSelectColumns());

            return $this->mapSpkListRows($rows);
        }

        $query = match ($key) {
            'productionTypes' => $this->monthProductionCompletedSpkBase()
                ->whereNotNull('spk_type')
                ->where('spk_type', '!=', ''),
            'itemDistribution' => $this->monthProductionCompletedSpkBase(),
            'forecast' => $this->schema->hasColumn('spk', 'estimated_delivery_time')
                ? $this->planningBaseQuery()
                : $this->spkBase()->whereRaw('0'),
            default => $this->spkBase()->whereRaw('0'),
        };

        $rows = $query
            ->orderByDesc('row_id')
            ->limit(200)
            ->get($this->spkListSelectColumns());

        return $this->mapSpkListRows($rows);
    }

    /**
     * SPK in progress bulan-scoped yang sudah lewat SLA proses terakhir.
     *
     * @return Collection<int, object>
     */
    private function bottleneckSpkRows(): Collection
    {
        if ($this->bottleneckSpkRows !== null) {
            return $this->bottleneckSpkRows;
        }

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'last_process')
        ) {
            return $this->bottleneckSpkRows = collect();
        }

        ['inProgress' => $inProgressExpr, 'confirmed' => $confirmedExpr] = $this->statusExpressions();

        $rows = $this->monthScopedSpkBase()
            ->whereRaw('NOT ('.$this->doneExpression().')')
            ->whereRaw("NOT ({$confirmedExpr})")
            ->whereRaw("({$inProgressExpr})")
            ->whereNotNull('last_process')
            ->whereRaw("TRIM(last_process) <> ''")
            ->get(['row_id', 'last_process']);

        if ($rows->isEmpty()) {
            return $this->bottleneckSpkRows = collect();
        }

        $processDates = $this->resolveLastProcessDates($rows, 'Y-m-d H:i:s');
        $mapper = new SpkProcessMapper;
        $slaResolver = $this->processSla;
        $today = now()->startOfDay();
        $matched = collect();

        foreach ($rows as $row) {
            $spkId = (int) $row->row_id;
            $processDate = $processDates[$spkId] ?? null;

            if ($processDate === null) {
                continue;
            }

            $processKey = $mapper->processKeyForLastProcess((string) $row->last_process);

            if ($processKey === null) {
                continue;
            }

            $workingDays = $slaResolver->targetFor($processKey);

            if ($workingDays === null || $workingDays <= 0) {
                continue;
            }

            if (! $slaResolver->isPastSla(Carbon::parse($processDate), $workingDays, $today)) {
                continue;
            }

            $row->process_key = $processKey;
            $matched->push($row);
        }

        return $this->bottleneckSpkRows = $matched;
    }

    /**
     * SPK in progress (backlog tahun berjalan) dengan sisa hari SLA proses = 0 atau > 0
     * (sudah H-1, belum lewat deadline).
     *
     * @return list<int>
     */
    private function resolveNeedsAttentionSpkIds(): array
    {
        if ($this->needsAttentionSpkIds !== null) {
            return $this->needsAttentionSpkIds;
        }

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'last_process')
        ) {
            return $this->needsAttentionSpkIds = [];
        }

        ['inProgress' => $inProgressExpr, 'confirmed' => $confirmedExpr] = $this->statusExpressions();

        $rows = $this->yearScopedSpkBase()
            ->whereRaw('NOT ('.$this->doneExpression().')')
            ->whereRaw("NOT ({$confirmedExpr})")
            ->whereRaw("({$inProgressExpr})")
            ->whereNotNull('last_process')
            ->whereRaw("TRIM(last_process) <> ''")
            ->get(['row_id', 'last_process']);

        if ($rows->isEmpty()) {
            return $this->needsAttentionSpkIds = [];
        }

        $processDates = $this->resolveLastProcessDates($rows, 'Y-m-d H:i:s');
        $mapper = new SpkProcessMapper;
        $slaResolver = $this->processSla;
        $today = now()->startOfDay();
        $ids = [];

        foreach ($rows as $row) {
            $spkId = (int) $row->row_id;
            $processDate = $processDates[$spkId] ?? null;

            if ($processDate === null) {
                continue;
            }

            $processKey = $mapper->processKeyForLastProcess((string) $row->last_process);

            if ($processKey === null) {
                continue;
            }

            $workingDays = $slaResolver->targetFor($processKey);

            if ($workingDays === null || $workingDays <= 0) {
                continue;
            }

            $started = Carbon::parse($processDate);

            if (! $slaResolver->isAtOrPastH1($started, $workingDays, $today)) {
                continue;
            }

            $deadline = $slaResolver->slaDeadlineDate($started, $workingDays)->startOfDay();
            $remainingDays = (int) $today->diffInDays($deadline, false);

            // Hanya sisa hari = 0 (hari terakhir) atau > 0 (masih ada sisa); lewat (< 0) masuk bottleneck.
            if ($remainingDays >= 0) {
                $ids[] = $spkId;
            }
        }

        return $this->needsAttentionSpkIds = $ids;
    }

    /**
     * WIP lantai produksi saat ini (backlog tahun berjalan) per proses terakhir.
     *
     * @return list<array{label: string, count: int}>
     */
    private function resolveShopFloorWipByProcess(): array
    {
        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'last_process')
        ) {
            return [];
        }

        ['inProgress' => $inProgressExpr, 'confirmed' => $confirmedExpr] = $this->statusExpressions();

        $processExpr = "CASE
            WHEN last_process IS NULL OR TRIM(last_process) = '' THEN 'Tanpa Proses'
            ELSE TRIM(last_process)
        END";

        $rows = $this->yearScopedSpkBase()
            ->whereRaw('NOT ('.$this->doneExpression().')')
            ->whereRaw("NOT ({$confirmedExpr})")
            ->whereRaw("({$inProgressExpr})")
            ->selectRaw("{$processExpr} as process_label, COUNT(*) as aggregate_count")
            ->groupByRaw($processExpr)
            ->orderByDesc('aggregate_count')
            ->get();

        return $rows->map(function (object $row): array {
            $label = trim((string) $row->process_label);

            return [
                'label' => $label !== '' ? $label : 'Tanpa Proses',
                'count' => (int) $row->aggregate_count,
            ];
        })->values()->all();
    }

    private function resolveShopFloorOverdueWipCount(): int
    {
        if (! $this->schema->hasTable('spk')) {
            return 0;
        }

        return $this->applyOverdueFilter($this->yearScopedSpkBase())->count();
    }

    private function resolveShopFloorCompletedThisMonth(): int
    {
        if (! $this->schema->hasTable('spk')) {
            return 0;
        }

        return $this->monthScopedSpkBase()
            ->whereRaw($this->doneExpression())
            ->count();
    }

    /**
     * @return array{
     *     avgAgeDays: string|null,
     *     agedOver7Days: int,
     *     buckets: list<array{label: string, count: int}>,
     *     byProcess: list<array{process: string, count: int, avgAgeDays: string|null, maxAgeDays: string|null}>
     * }
     */
    private function resolveShopFloorAging(): array
    {
        $emptyBuckets = [
            ['label' => '0–2 hari', 'count' => 0],
            ['label' => '3–7 hari', 'count' => 0],
            ['label' => '8–14 hari', 'count' => 0],
            ['label' => '>14 hari', 'count' => 0],
        ];

        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'last_process')
        ) {
            return [
                'avgAgeDays' => null,
                'agedOver7Days' => 0,
                'buckets' => $emptyBuckets,
                'byProcess' => [],
            ];
        }

        ['inProgress' => $inProgressExpr, 'confirmed' => $confirmedExpr] = $this->statusExpressions();

        $rows = $this->yearScopedSpkBase()
            ->whereRaw('NOT ('.$this->doneExpression().')')
            ->whereRaw("NOT ({$confirmedExpr})")
            ->whereRaw("({$inProgressExpr})")
            ->orderByDesc('row_id')
            ->limit(500)
            ->get([
                'row_id',
                'last_process',
                'modified_date',
                'created_date',
            ]);

        if ($rows->isEmpty()) {
            return [
                'avgAgeDays' => null,
                'agedOver7Days' => 0,
                'buckets' => $emptyBuckets,
                'byProcess' => [],
            ];
        }

        $lastProcessDates = $this->resolveLastProcessDates($rows, 'Y-m-d H:i:s');
        $now = now();
        $ages = [];
        /** @var array<string, array{ages: list<float>, count: int}> $byProcess */
        $byProcess = [];
        $buckets = [
            '0-2' => 0,
            '3-7' => 0,
            '8-14' => 0,
            '14+' => 0,
        ];
        $agedOver7Days = 0;

        foreach ($rows as $row) {
            $spkId = (int) ($row->row_id ?? 0);
            $process = filled($row->last_process ?? null)
                ? trim((string) $row->last_process)
                : 'Tanpa Proses';

            $anchor = $lastProcessDates[$spkId]
                ?? (filled($row->modified_date ?? null) ? (string) $row->modified_date : null)
                ?? (filled($row->created_date ?? null) ? (string) $row->created_date : null);

            if ($anchor === null) {
                continue;
            }

            $ageDays = max(
                0.0,
                round((float) Carbon::parse($anchor)->diffInDays($now, absolute: true), 1),
            );
            $ages[] = $ageDays;

            if ($ageDays > 7) {
                $agedOver7Days++;
            }

            if ($ageDays <= 2) {
                $buckets['0-2']++;
            } elseif ($ageDays <= 7) {
                $buckets['3-7']++;
            } elseif ($ageDays <= 14) {
                $buckets['8-14']++;
            } else {
                $buckets['14+']++;
            }

            if (! isset($byProcess[$process])) {
                $byProcess[$process] = [
                    'ages' => [],
                    'count' => 0,
                ];
            }

            $byProcess[$process]['ages'][] = $ageDays;
            $byProcess[$process]['count']++;
        }

        $agingByProcess = collect($byProcess)
            ->map(function (array $group, string $process): array {
                $avg = $group['ages'] !== []
                    ? round(array_sum($group['ages']) / count($group['ages']), 1)
                    : null;
                $max = $group['ages'] !== []
                    ? round(max($group['ages']), 1)
                    : null;

                return [
                    'process' => $process,
                    'count' => $group['count'],
                    'avgAgeDays' => $avg !== null ? number_format($avg, 1, '.', '') : null,
                    'maxAgeDays' => $max !== null ? number_format($max, 1, '.', '') : null,
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();

        $avgAge = $ages !== []
            ? round(array_sum($ages) / count($ages), 1)
            : null;

        return [
            'avgAgeDays' => $avgAge !== null ? number_format($avgAge, 1, '.', '') : null,
            'agedOver7Days' => $agedOver7Days,
            'buckets' => [
                ['label' => '0–2 hari', 'count' => $buckets['0-2']],
                ['label' => '3–7 hari', 'count' => $buckets['3-7']],
                ['label' => '8–14 hari', 'count' => $buckets['8-14']],
                ['label' => '>14 hari', 'count' => $buckets['14+']],
            ],
            'byProcess' => $agingByProcess,
        ];
    }

    /**
     * Distribusi tipe produksi untuk periode:
     * SPK dengan produksi terminal selesai di bulan terpilih.
     *
     * @return list<array{label: string, count: int, qty: int, percent: string}>
     */
    private function resolveDistribution(string $column, int $limit): array
    {
        $allowed = ['spk_type'];

        if (
            ! in_array($column, $allowed, true)
            || ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', $column)
        ) {
            return [];
        }

        $rows = $this->monthProductionCompletedSpkBase()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->selectRaw("TRIM(`{$column}`) as label, COUNT(*) as aggregate_count, SUM(COALESCE(qty, 1)) as aggregate_qty")
            ->groupByRaw("TRIM(`{$column}`)")
            ->orderByDesc('aggregate_count')
            ->limit($limit)
            ->get();

        $total = (int) $rows->sum('aggregate_count');

        return $rows->map(function (object $row) use ($total): array {
            $count = (int) $row->aggregate_count;
            $label = trim((string) $row->label);

            return [
                'label' => $label !== '' ? $label : 'Lainnya',
                'count' => $count,
                'qty' => (int) round((float) $row->aggregate_qty),
                'percent' => $total > 0
                    ? number_format(($count / $total) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    /**
     * @return array{
     *     byProcess: list<array{process: string, totalShrink: string, recordCount: int, avgPercent: string|null, nokCount: int|null}>,
     *     totalShrink: string,
     *     okCount: int,
     *     nokCount: int
     * }
     */
    public function resolveShrinkAnalytics(bool $includeByProcess = true): array
    {
        if (! $includeByProcess) {
            return $this->resolveShrinkSummaryWithoutProcessDetail();
        }

        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        $byProcess = [];
        $totalShrink = 0.0;
        $okCount = 0;
        $nokCount = 0;

        foreach ($sources as $source) {
            $row = $this->resolveShrinkSourceAggregates($source);

            if ($row === null) {
                continue;
            }

            $okCount += $row['okCount'];
            $nokCount += $row['nokCount'];

            if ($row['recordCount'] === 0 && abs($row['processShrink']) < 0.0005) {
                continue;
            }

            $totalShrink += $row['processShrink'];
            $byProcess[] = [
                'process' => $source['label'],
                'totalShrink' => $this->formatWeight($row['processShrink']),
                'recordCount' => $row['recordCount'],
                'avgPercent' => $row['avgPercent'] !== null
                    ? number_format($row['avgPercent'], 2, '.', '')
                    : null,
                'nokCount' => $row['processNok'],
            ];
        }

        return [
            'byProcess' => $byProcess,
            'totalShrink' => $this->formatWeight($totalShrink),
            'okCount' => $okCount,
            'nokCount' => $nokCount,
        ];
    }

    /**
     * @return array{
     *     byProcess: list<array{process: string, totalShrink: string, recordCount: int, avgPercent: string|null, nokCount: int|null}>,
     *     totalShrink: string,
     *     okCount: int,
     *     nokCount: int
     * }
     */
    private function resolveShrinkSummaryWithoutProcessDetail(): array
    {
        $finishing = $this->resolveFinishingHandmadeShrinkAggregates();
        $otherTotal = $this->resolveShrinkWeightFromOtherProcessTables();
        $totalShrink = round($finishing['processShrink'] + $otherTotal, 3);

        return [
            'byProcess' => [],
            'totalShrink' => $this->formatWeight($totalShrink),
            'okCount' => $finishing['okCount'],
            'nokCount' => $finishing['nokCount'],
        ];
    }

    /**
     * @param  array{table: string, label: string, shrink_column: string, date_column: string}  $source
     * @return array{
     *     processShrink: float,
     *     recordCount: int,
     *     avgPercent: float|null,
     *     okCount: int,
     *     nokCount: int,
     *     processNok: int|null
     * }|null
     */
    private function resolveShrinkSourceAggregates(array $source): ?array
    {
        $table = $source['table'];

        if (! $this->schema->hasTable($table)) {
            return null;
        }

        if ($table === 'finishinghandmade') {
            $finishing = $this->resolveFinishingHandmadeShrinkAggregates();

            return [
                'processShrink' => $finishing['processShrink'],
                'recordCount' => $finishing['recordCount'],
                'avgPercent' => $finishing['avgPercent'],
                'okCount' => $finishing['okCount'],
                'nokCount' => $finishing['nokCount'],
                'processNok' => $this->schema->hasColumn('finishinghandmade', 'shrink_tolerance')
                    ? $finishing['nokCount']
                    : null,
            ];
        }

        $query = DB::connection('third')->table($table);

        if ($this->schema->hasColumn($table, 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $this->applyProcessPeriodFilter($query, $table, $source['date_column']);

        if ($source['shrink_column'] === 'computed_mounting') {
            $stats = $query
                ->selectRaw('COUNT(*) as record_count, SUM(COALESCE(total_weigth_frame_diamond, 0) - COALESCE(weight_finish_goods, 0)) as total_shrink, AVG(CASE WHEN COALESCE(total_weigth_frame_diamond, 0) > 0 THEN ((COALESCE(total_weigth_frame_diamond, 0) - COALESCE(weight_finish_goods, 0)) / total_weigth_frame_diamond) * 100 ELSE NULL END) as avg_percent')
                ->first();
        } else {
            $column = $source['shrink_column'];

            if (! $this->schema->hasColumn($table, $column)) {
                return null;
            }

            $hasStart = $this->schema->hasColumn($table, 'start_weight');
            $avgExpr = $hasStart
                ? "AVG(CASE WHEN COALESCE(start_weight, 0) > 0 THEN ({$column} / start_weight) * 100 ELSE NULL END)"
                : 'NULL';

            $stats = $query
                ->whereNotNull($column)
                ->selectRaw("COUNT(*) as record_count, SUM({$column}) as total_shrink, {$avgExpr} as avg_percent")
                ->first();
        }

        return [
            'processShrink' => round((float) ($stats->total_shrink ?? 0), 3),
            'recordCount' => (int) ($stats->record_count ?? 0),
            'avgPercent' => $this->nullableFloat($stats->avg_percent ?? null),
            'okCount' => 0,
            'nokCount' => 0,
            'processNok' => null,
        ];
    }

    /**
     * @return array{
     *     processShrink: float,
     *     recordCount: int,
     *     avgPercent: float|null,
     *     okCount: int,
     *     nokCount: int
     * }
     */
    private function resolveFinishingHandmadeShrinkAggregates(): array
    {
        $empty = [
            'processShrink' => 0.0,
            'recordCount' => 0,
            'avgPercent' => null,
            'okCount' => 0,
            'nokCount' => 0,
        ];

        $table = 'finishinghandmade';

        if (! $this->schema->hasTable($table) || ! $this->schema->hasColumn($table, 'shrink')) {
            return $empty;
        }

        $query = DB::connection('third')->table($table)->where('is_deleted', 0);
        $this->applyProcessPeriodFilter($query, $table, 'send_craftsman_date');

        $hasToleranceQc = $this->schema->hasColumn($table, 'shrink_tolerance')
            && $this->schema->hasColumn($table, 'start_weight');

        $qcSelect = $hasToleranceQc
            ? ', SUM(CASE WHEN shrink_tolerance IS NOT NULL AND start_weight IS NOT NULL AND start_weight > 0 AND ABS((shrink / start_weight) * 100) <= ABS(shrink_tolerance) + 0.005 THEN 1 ELSE 0 END) as ok_count, SUM(CASE WHEN shrink_tolerance IS NOT NULL AND start_weight IS NOT NULL AND start_weight > 0 AND ABS((shrink / start_weight) * 100) > ABS(shrink_tolerance) + 0.005 THEN 1 ELSE 0 END) as nok_count'
            : ', 0 as ok_count, 0 as nok_count';

        $stats = (clone $query)
            ->whereNotNull('shrink')
            ->selectRaw('COUNT(*) as record_count, SUM(shrink) as total_shrink, AVG(CASE WHEN COALESCE(start_weight, 0) > 0 THEN (shrink / start_weight) * 100 ELSE NULL END) as avg_percent'.$qcSelect)
            ->first();

        return [
            'processShrink' => round((float) ($stats->total_shrink ?? 0), 3),
            'recordCount' => (int) ($stats->record_count ?? 0),
            'avgPercent' => $this->nullableFloat($stats->avg_percent ?? null),
            'okCount' => (int) ($stats->ok_count ?? 0),
            'nokCount' => (int) ($stats->nok_count ?? 0),
        ];
    }

    private function resolveShrinkWeightFromOtherProcessTables(): float
    {
        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        $union = null;

        foreach ($sources as $source) {
            if ($source['table'] === 'finishinghandmade') {
                continue;
            }

            $table = $source['table'];

            if (! $this->schema->hasTable($table)) {
                continue;
            }

            $branch = DB::connection('third')->table($table);

            if ($this->schema->hasColumn($table, 'is_deleted')) {
                $branch->where('is_deleted', 0);
            }

            $this->applyProcessPeriodFilter($branch, $table, $source['date_column']);

            if ($source['shrink_column'] === 'computed_mounting') {
                $branch->selectRaw('COALESCE(SUM(COALESCE(total_weigth_frame_diamond, 0) - COALESCE(weight_finish_goods, 0)), 0) as process_shrink');
            } else {
                $column = $source['shrink_column'];

                if (! $this->schema->hasColumn($table, $column)) {
                    continue;
                }

                $branch
                    ->whereNotNull($column)
                    ->selectRaw("COALESCE(SUM({$column}), 0) as process_shrink");
            }

            $union = $union === null ? $branch : $union->unionAll($branch);
        }

        if ($union === null) {
            return 0.0;
        }

        $row = DB::connection('third')
            ->query()
            ->fromSub($union, 'shrink_branches')
            ->selectRaw('COALESCE(SUM(process_shrink), 0) as total_shrink')
            ->first();

        return round((float) ($row->total_shrink ?? 0), 3);
    }

    /**
     * @param  array{avgLeadDays: float|null, avgEstimatedDays: float|null, avgYieldPercent: float|null}  $spkStats
     * @param  array{used: string}  $gold
     * @return array{
     *     avgLeadTimeDays: string|null,
     *     avgEstimatedDays: string|null,
     *     avgVarianceDays: string|null,
     *     avgYieldPercent: string|null,
     *     avgGoldYieldPercent: string|null
     * }
     */
    private function resolveControlAnalytics(array $spkStats, array $gold): array
    {
        $avgLead = $spkStats['avgLeadDays'];
        $avgEstimated = $spkStats['avgEstimatedDays'];
        $variance = $avgLead !== null && $avgEstimated !== null
            ? round($avgLead - $avgEstimated, 2)
            : null;

        $avgGoldYield = null;
        $goldUsed = $this->nullableFloat($gold['used']);

        if ($goldUsed !== null) {
            $planningSum = $this->nullableFloat($spkStats['goldRequirement']);

            if ($planningSum !== null && abs($planningSum) >= 0.0005) {
                $avgGoldYield = round(($goldUsed / $planningSum) * 100, 2);
            }
        }

        return [
            'avgLeadTimeDays' => $avgLead !== null ? number_format($avgLead, 2, '.', '') : null,
            'avgEstimatedDays' => $avgEstimated !== null ? number_format($avgEstimated, 2, '.', '') : null,
            'avgVarianceDays' => $variance !== null ? number_format($variance, 2, '.', '') : null,
            'avgYieldPercent' => $spkStats['avgYieldPercent'] !== null
                ? number_format($spkStats['avgYieldPercent'], 2, '.', '')
                : null,
            'avgGoldYieldPercent' => $avgGoldYield !== null
                ? number_format($avgGoldYield, 2, '.', '')
                : null,
        ];
    }

    /**
     * @return list<array{name: string, jobCount: int, totalShrink: string}>
     */
    private function resolveCraftsmanRanking(): array
    {
        return array_map(function (array $row): array {
            return [
                'name' => $row['name'],
                'jobCount' => $row['jobCount'],
                'totalShrink' => $row['totalShrink'],
            ];
        }, $this->resolveCraftsmanPerformanceRanking(10));
    }

    /**
     * @param  list<array{key: string, label: string}>  $jobProcesses
     * @return list<array{craftsmanId: int, name: string, position: string, labelTukang: string|null, jobCount: int, jobsByProcess: array<string, int>, spkCount: int, totalShrink: string, avgShrink: string|null, avgShrinkPercent: string|null}>
     */
    private function resolveCraftsmanPerformanceRanking(?int $limit, array $jobProcesses = []): array
    {
        if ($jobProcesses === []) {
            $jobProcesses = $this->resolveCraftsmanPerformanceJobProcesses();
        }

        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        /** @var array<int, array{id: int, jobCount: int, totalShrink: float, spkIds: array<int, true>, jobsByProcess: array<string, int>, processPercents: list<float>}> $byCraftsman */
        $byCraftsman = [];

        foreach ($sources as $source) {
            $table = $source['table'];

            if (! $this->schema->hasTable($table)) {
                continue;
            }

            $craftsmanColumn = $this->schema->hasColumn($table, 'craftsman_id')
                ? 'craftsman_id'
                : ($this->schema->hasColumn($table, 'craftman_id') ? 'craftman_id' : null);

            if ($craftsmanColumn === null) {
                continue;
            }

            if ($source['shrink_column'] !== 'computed_mounting') {
                $column = $source['shrink_column'];

                if (! $this->schema->hasColumn($table, $column)) {
                    continue;
                }
            }

            $query = DB::connection('third')->table($table)
                ->whereNotNull($craftsmanColumn)
                ->where($craftsmanColumn, '>', 0);

            if ($this->schema->hasColumn($table, 'is_deleted')) {
                $query->where('is_deleted', 0);
            }

            $this->applyCraftsmanPerformanceProcessPeriodFilter($query, $table, $source['date_column']);
            $recordsQuery = clone $query;

            if ($this->schema->hasColumn($table, 'spk_id')) {
                foreach ((clone $query)->selectRaw("{$craftsmanColumn} as craftsman_id, spk_id")->distinct()->get() as $spkRow) {
                    $craftsmanId = (int) $spkRow->craftsman_id;
                    $spkId = (int) $spkRow->spk_id;

                    if ($craftsmanId <= 0 || $spkId <= 0) {
                        continue;
                    }

                    if (! isset($byCraftsman[$craftsmanId])) {
                        $byCraftsman[$craftsmanId] = $this->emptyCraftsmanPerformanceBucket($craftsmanId);
                    }

                    $byCraftsman[$craftsmanId]['spkIds'][$spkId] = true;
                }
            }

            if ($source['shrink_column'] === 'computed_mounting') {
                $rows = $query
                    ->selectRaw("{$craftsmanColumn} as craftsman_id, COUNT(*) as job_count, SUM(COALESCE(total_weigth_frame_diamond, 0) - COALESCE(weight_finish_goods, 0)) as total_shrink")
                    ->groupBy($craftsmanColumn)
                    ->get();
            } else {
                $column = $source['shrink_column'];

                $rows = $query
                    ->selectRaw("{$craftsmanColumn} as craftsman_id, COUNT(*) as job_count, SUM(COALESCE({$column}, 0)) as total_shrink")
                    ->groupBy($craftsmanColumn)
                    ->get();
            }

            foreach ($rows as $row) {
                $id = (int) $row->craftsman_id;
                $processJobCount = (int) $row->job_count;

                if (! isset($byCraftsman[$id])) {
                    $byCraftsman[$id] = $this->emptyCraftsmanPerformanceBucket($id);
                }

                $byCraftsman[$id]['jobCount'] += $processJobCount;
                $byCraftsman[$id]['totalShrink'] += (float) $row->total_shrink;
                $byCraftsman[$id]['jobsByProcess'][$table] = ($byCraftsman[$id]['jobsByProcess'][$table] ?? 0) + $processJobCount;
            }

            foreach ($recordsQuery->get() as $record) {
                $id = (int) ($record->{$craftsmanColumn} ?? 0);

                if ($id <= 0) {
                    continue;
                }

                $goldIn = $this->craftsmanPerformanceGoldInValue($record, $source['shrink_column']);

                if ($goldIn === null) {
                    continue;
                }

                $shrink = $this->craftsmanPerformanceShrinkValue($record, $source['shrink_column']) ?? 0.0;

                if (! isset($byCraftsman[$id])) {
                    $byCraftsman[$id] = $this->emptyCraftsmanPerformanceBucket($id);
                }

                $byCraftsman[$id]['processPercents'][] = ($shrink / $goldIn) * 100;
            }
        }

        foreach ($this->listNonDeletedCraftsmanIds() as $id) {
            if (! isset($byCraftsman[$id])) {
                $byCraftsman[$id] = $this->emptyCraftsmanPerformanceBucket($id);
            }
        }

        $craftsmanIdsForNames = array_column(array_values($byCraftsman), 'id');
        $names = $this->resolveCraftsmanNames($craftsmanIdsForNames);

        uasort(
            $byCraftsman,
            function (array $left, array $right) use ($names): int {
                $leftHasJob = $left['jobCount'] > 0 ? 0 : 1;
                $rightHasJob = $right['jobCount'] > 0 ? 0 : 1;

                if ($leftHasJob !== $rightHasJob) {
                    return $leftHasJob <=> $rightHasJob;
                }

                if ($left['jobCount'] !== $right['jobCount']) {
                    return $right['jobCount'] <=> $left['jobCount'];
                }

                $leftName = $names[$left['id']] ?? '';
                $rightName = $names[$right['id']] ?? '';

                return strcasecmp($leftName, $rightName);
            },
        );

        $ordered = array_values($byCraftsman);
        $top = $limit === null ? $ordered : array_slice($ordered, 0, $limit);
        $craftsmanIds = array_column($top, 'id');
        $positions = $this->resolveCraftsmanPositions($craftsmanIds);
        $labelTukangByCraftsman = $this->resolveCraftsmanLabelTukang($craftsmanIds);

        return array_map(function (array $row) use ($names, $positions, $labelTukangByCraftsman, $jobProcesses): array {
            $avgShrink = $row['jobCount'] > 0
                ? round($row['totalShrink'] / $row['jobCount'], 2)
                : null;
            $processPercents = $row['processPercents'] ?? [];
            $avgShrinkPercent = $processPercents === []
                ? null
                : $this->formatGainAwarePercent(array_sum($processPercents) / count($processPercents));

            $jobsByProcess = [];

            foreach ($jobProcesses as $process) {
                $jobsByProcess[$process['key']] = (int) ($row['jobsByProcess'][$process['key']] ?? 0);
            }

            $labelTukang = $labelTukangByCraftsman[$row['id']] ?? null;

            return [
                'craftsmanId' => $row['id'],
                'name' => $names[$row['id']] ?? "Pengrajin {$row['id']}",
                'position' => $positions[$row['id']] ?? '-',
                'labelTukang' => $labelTukang !== '' ? $labelTukang : null,
                'jobCount' => $row['jobCount'],
                'jobsByProcess' => $jobsByProcess,
                'spkCount' => count($row['spkIds']),
                'totalShrink' => $this->formatWeight(round($row['totalShrink'], 2)),
                'avgShrink' => $avgShrink !== null ? $this->formatWeight($avgShrink) : null,
                'avgShrinkPercent' => $avgShrinkPercent,
            ];
        }, $top);
    }

    /**
     * @return array{id: int, jobCount: int, totalShrink: float, spkIds: array<int, true>, jobsByProcess: array<string, int>, processPercents: list<float>}
     */
    private function emptyCraftsmanPerformanceBucket(int $craftsmanId): array
    {
        return [
            'id' => $craftsmanId,
            'jobCount' => 0,
            'totalShrink' => 0.0,
            'spkIds' => [],
            'jobsByProcess' => [],
            'processPercents' => [],
        ];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function resolveCraftsmanPerformanceJobProcesses(): array
    {
        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        $processes = [];

        foreach ($sources as $source) {
            $table = $source['table'];

            if (! $this->schema->hasTable($table)) {
                continue;
            }

            $craftsmanColumn = $this->schema->hasColumn($table, 'craftsman_id')
                ? 'craftsman_id'
                : ($this->schema->hasColumn($table, 'craftman_id') ? 'craftman_id' : null);

            if ($craftsmanColumn === null) {
                continue;
            }

            if ($source['shrink_column'] !== 'computed_mounting') {
                $column = $source['shrink_column'];

                if (! $this->schema->hasColumn($table, $column)) {
                    continue;
                }
            }

            $processes[] = [
                'key' => $table,
                'label' => $source['label'],
            ];
        }

        return $processes;
    }

    /**
     * @return array{
     *     craftsmanId: int,
     *     craftsmanName: string,
     *     processLabel: string,
     *     period: array{label: string, start: string, end: string},
     *     items: list<array{
     *         id: int,
     *         spkId: int|null,
     *         spkNo: string|null,
     *         process: string,
     *         sentAt: string|null,
     *         receivedAt: string|null,
     *         workDuration: string|null,
     *         shrink: string|null
     *     }>
     * }
     */
    public function listCraftsmanPerformanceJobs(int $craftsmanId, ?string $processTableKey): array
    {
        $jobProcesses = $this->resolveCraftsmanPerformanceJobProcesses();
        $processLabels = collect($jobProcesses)->pluck('label', 'key');
        $allowedKeys = $processLabels->keys()->all();

        if ($processTableKey !== null && ! in_array($processTableKey, $allowedKeys, true)) {
            $processTableKey = null;
        }

        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        $items = [];

        foreach ($sources as $source) {
            if ($processTableKey !== null && $source['table'] !== $processTableKey) {
                continue;
            }

            if (! in_array($source['table'], $allowedKeys, true)) {
                continue;
            }

            foreach ($this->craftsmanPerformanceJobRowsForSource($craftsmanId, $source) as $item) {
                $items[] = $item;
            }
        }

        usort($items, fn (array $left, array $right): int => strcmp($left['sortDate'], $right['sortDate']));

        $spkIds = array_values(array_filter(array_column($items, 'spkId')));
        $spkNumbers = $this->resolveSpkNumbers($spkIds);
        $craftsmanNames = $this->resolveCraftsmanNames([$craftsmanId]);

        $numbered = [];

        foreach (array_values($items) as $index => $item) {
            $spkId = $item['spkId'];

            $numbered[] = [
                'no' => $index + 1,
                'id' => $item['id'],
                'spkId' => $spkId,
                'spkNo' => $spkId !== null ? ($spkNumbers[$spkId] ?? null) : null,
                'process' => $item['process'],
                'sentAt' => $item['sentAt'],
                'receivedAt' => $item['receivedAt'],
                'workDuration' => $item['workDuration'],
                'shrink' => $item['shrink'],
            ];
        }

        $processLabel = $processTableKey !== null
            ? (string) ($processLabels[$processTableKey] ?? $processTableKey)
            : 'Semua proses';

        return [
            'craftsmanId' => $craftsmanId,
            'craftsmanName' => $craftsmanNames[$craftsmanId] ?? "Pengrajin {$craftsmanId}",
            'processLabel' => $processLabel,
            'period' => [
                'label' => $this->formatPeriodLabel(),
                'start' => $this->periodStart->toDateString(),
                'end' => $this->periodEnd->toDateString(),
            ],
            'items' => $numbered,
        ];
    }

    /**
     * @param  array{table: string, label: string, shrink_column: string, date_column: string}  $source
     * @return list<array{
     *     id: int,
     *     spkId: int|null,
     *     process: string,
     *     sentAt: string|null,
     *     receivedAt: string|null,
     *     workDuration: string|null,
     *     shrink: string|null,
     *     sortDate: string
     * }>
     */
    private function craftsmanPerformanceJobRowsForSource(int $craftsmanId, array $source): array
    {
        $table = $source['table'];

        if (! $this->schema->hasTable($table)) {
            return [];
        }

        $craftsmanColumn = $this->schema->hasColumn($table, 'craftsman_id')
            ? 'craftsman_id'
            : ($this->schema->hasColumn($table, 'craftman_id') ? 'craftman_id' : null);

        if ($craftsmanColumn === null) {
            return [];
        }

        if ($source['shrink_column'] !== 'computed_mounting') {
            $column = $source['shrink_column'];

            if (! $this->schema->hasColumn($table, $column)) {
                return [];
            }
        }

        $primaryKey = $this->schema->hasColumn($table, 'row_id') ? 'row_id' : 'id';

        $query = DB::connection('third')->table($table)
            ->where($craftsmanColumn, $craftsmanId);

        if ($this->schema->hasColumn($table, 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $this->applyCraftsmanPerformanceProcessPeriodFilter($query, $table, $source['date_column']);

        $hasSendColumn = $this->schema->hasColumn($table, 'send_craftsman_date');
        $hasReceivedColumn = $this->schema->hasColumn($table, 'received_craftsman_date');
        $hasDateFrom = $this->schema->hasColumn($table, 'date_from');
        $hasDateTo = $this->schema->hasColumn($table, 'date_to');
        $hasSpkId = $this->schema->hasColumn($table, 'spk_id');

        $records = $query->get();
        $rows = [];

        foreach ($records as $record) {
            $sentAtCarbon = $hasSendColumn
                ? $this->nullableCarbon($record->send_craftsman_date ?? null)
                : null;
            $receivedAtCarbon = $hasReceivedColumn
                ? $this->nullableCarbon($record->received_craftsman_date ?? null)
                : null;

            if ($sentAtCarbon === null && $hasDateFrom) {
                $sentAtCarbon = $this->nullableCarbon($record->date_from ?? null);
            }

            if ($receivedAtCarbon === null && $hasDateTo) {
                $receivedAtCarbon = $this->nullableCarbon($record->date_to ?? null);
            }

            $durationMinutes = $this->craftsmanPerformanceDurationMinutes($sentAtCarbon, $receivedAtCarbon);
            $shrink = $this->craftsmanPerformanceShrinkValue($record, $source['shrink_column']);
            $spkId = $hasSpkId && isset($record->spk_id) && (int) $record->spk_id > 0
                ? (int) $record->spk_id
                : null;

            $rows[] = [
                'id' => (int) ($record->{$primaryKey} ?? 0),
                'spkId' => $spkId,
                'process' => $source['label'],
                'sentAt' => $sentAtCarbon?->format('d-M-Y H:i'),
                'receivedAt' => $receivedAtCarbon?->format('d-M-Y H:i'),
                'workDuration' => $this->craftsmanPerformanceFormatDuration($durationMinutes),
                'shrink' => $shrink !== null ? $this->formatWeight($shrink) : null,
                'sortDate' => $sentAtCarbon?->format('Y-m-d H:i:s') ?? '9999-12-31',
            ];
        }

        return $rows;
    }

    /**
     * @param  list<int>  $spkIds
     * @return array<int, string>
     */
    private function resolveSpkNumbers(array $spkIds): array
    {
        if ($spkIds === [] || ! $this->schema->hasTable('spk')) {
            return [];
        }

        return DB::connection('third')
            ->table('spk')
            ->whereIn('row_id', array_values(array_unique($spkIds)))
            ->pluck('spk_no', 'row_id')
            ->map(fn (mixed $spkNo): string => trim((string) $spkNo))
            ->filter(fn (string $spkNo): bool => $spkNo !== '')
            ->all();
    }

    private function nullableCarbon(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function craftsmanPerformanceDurationMinutes(?Carbon $sentAt, ?Carbon $receivedAt): ?int
    {
        if ($sentAt === null || $receivedAt === null || $receivedAt->lt($sentAt)) {
            return null;
        }

        $minutes = (int) $sentAt->diffInMinutes($receivedAt);

        if ($minutes === 0 && $receivedAt->gt($sentAt)) {
            return 0;
        }

        return $minutes;
    }

    private function craftsmanPerformanceFormatDuration(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        if ($minutes === 0) {
            return '< 1 menit';
        }

        if ($minutes < 60) {
            return "{$minutes} menit";
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($remainingMinutes === 0) {
            return "{$hours} jam";
        }

        return "{$hours} jam {$remainingMinutes} menit";
    }

    private function craftsmanPerformanceShrinkValue(object $record, string $shrinkColumn): ?float
    {
        if ($shrinkColumn === 'computed_mounting') {
            $before = isset($record->total_weigth_frame_diamond)
                ? (float) $record->total_weigth_frame_diamond
                : null;
            $after = isset($record->weight_finish_goods)
                ? (float) $record->weight_finish_goods
                : null;

            if ($before === null || $after === null) {
                return isset($record->mounting_shrink)
                    ? round((float) $record->mounting_shrink, 3)
                    : null;
            }

            return round($before - $after, 3);
        }

        if (! isset($record->{$shrinkColumn}) || $record->{$shrinkColumn} === null || $record->{$shrinkColumn} === '') {
            return null;
        }

        return round((float) $record->{$shrinkColumn}, 3);
    }

    private function craftsmanPerformanceGoldInValue(object $record, string $shrinkColumn): ?float
    {
        if ($shrinkColumn === 'computed_mounting') {
            if (isset($record->total_weigth_frame_diamond) && $record->total_weigth_frame_diamond !== null && $record->total_weigth_frame_diamond !== '') {
                return round((float) $record->total_weigth_frame_diamond, 3);
            }

            if (! isset($record->weight_frame) || $record->weight_frame === null || $record->weight_frame === '') {
                return null;
            }

            $diamond = isset($record->weight_diamond) && $record->weight_diamond !== null && $record->weight_diamond !== ''
                ? (float) $record->weight_diamond
                : 0.0;

            return round((float) $record->weight_frame + $diamond, 3);
        }

        $start = isset($record->start_weight) && $record->start_weight !== null && $record->start_weight !== ''
            ? (float) $record->start_weight
            : 0.0;
        $submit = isset($record->submit_materialgold) && $record->submit_materialgold !== null && $record->submit_materialgold !== ''
            ? (float) $record->submit_materialgold
            : 0.0;
        $goldIn = $start + $submit;

        if (abs($goldIn) < 0.0005) {
            return null;
        }

        return round($goldIn, 3);
    }

    private function formatGainAwarePercent(float $percent): string
    {
        if ($percent < -0.0005) {
            return '+'.number_format(abs($percent), 2, '.', '').'%';
        }

        return number_format($percent, 2, '.', '').'%';
    }

    /**
     * @return list<array{process: string, jobCount: int, reparasiJobCount: int, nonReparasiJobCount: int, craftsmanCount: int, totalShrink: string}>
     */
    private function resolveCraftsmanJobsByProcess(): array
    {
        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        $byProcess = [];

        foreach ($sources as $source) {
            $table = $source['table'];

            if (! $this->schema->hasTable($table)) {
                continue;
            }

            $craftsmanColumn = $this->schema->hasColumn($table, 'craftsman_id')
                ? 'craftsman_id'
                : ($this->schema->hasColumn($table, 'craftman_id') ? 'craftman_id' : null);

            if ($craftsmanColumn === null) {
                continue;
            }

            $qualifiedCraftsmanColumn = "{$table}.{$craftsmanColumn}";
            $query = DB::connection('third')->table($table)
                ->whereNotNull($qualifiedCraftsmanColumn)
                ->where($qualifiedCraftsmanColumn, '>', 0);

            if ($this->schema->hasColumn($table, 'is_deleted')) {
                $query->where("{$table}.is_deleted", 0);
            }

            $this->applyCraftsmanPerformanceProcessPeriodFilter($query, $table, $source['date_column']);

            $reparasiCountSql = '0';
            $nonReparasiCountSql = 'COUNT(*)';

            if ($source['shrink_column'] === 'computed_mounting') {
                $stats = $query
                    ->selectRaw("
                        COUNT(*) as job_count,
                        {$reparasiCountSql} as reparasi_job_count,
                        {$nonReparasiCountSql} as non_reparasi_job_count,
                        COUNT(DISTINCT {$qualifiedCraftsmanColumn}) as craftsman_count,
                        SUM(COALESCE({$table}.total_weigth_frame_diamond, 0) - COALESCE({$table}.weight_finish_goods, 0)) as total_shrink
                    ")
                    ->first();
            } else {
                $column = $source['shrink_column'];

                if (! $this->schema->hasColumn($table, $column)) {
                    continue;
                }

                $stats = $query
                    ->selectRaw("
                        COUNT(*) as job_count,
                        {$reparasiCountSql} as reparasi_job_count,
                        {$nonReparasiCountSql} as non_reparasi_job_count,
                        COUNT(DISTINCT {$qualifiedCraftsmanColumn}) as craftsman_count,
                        SUM(COALESCE({$table}.{$column}, 0)) as total_shrink
                    ")
                    ->first();
            }

            $jobCount = (int) ($stats->job_count ?? 0);

            if ($jobCount === 0) {
                continue;
            }

            $byProcess[] = [
                'process' => $source['label'],
                'jobCount' => $jobCount,
                'reparasiJobCount' => (int) ($stats->reparasi_job_count ?? 0),
                'nonReparasiJobCount' => (int) ($stats->non_reparasi_job_count ?? 0),
                'craftsmanCount' => (int) ($stats->craftsman_count ?? 0),
                'totalShrink' => $this->formatWeight(round((float) ($stats->total_shrink ?? 0), 3)),
            ];
        }

        usort($byProcess, fn (array $left, array $right): int => $right['jobCount'] <=> $left['jobCount']);

        return $byProcess;
    }

    /**
     * @return list<array{sku: string, item: string, spkCount: int, qty: int, doneSpk: int, doneQty: int, completionPercent: string}>
     */
    private function resolveSkuOutputRows(int $limit): array
    {
        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'sku_id')
        ) {
            return [];
        }

        $doneExpr = $this->doneExpression();

        $rows = $this->monthScopedSpkBase()
            ->whereNotNull('sku_id')
            ->where('sku_id', '>', 0)
            ->selectRaw("
                sku_id,
                MAX(TRIM(COALESCE(item_name, ''))) as item_label,
                COUNT(*) as spk_count,
                SUM(COALESCE(qty, 1)) as qty_total,
                SUM(CASE WHEN ({$doneExpr}) THEN 1 ELSE 0 END) as done_spk,
                SUM(CASE WHEN ({$doneExpr}) THEN COALESCE(qty, 1) ELSE 0 END) as done_qty
            ")
            ->groupBy('sku_id')
            ->orderByDesc('qty_total')
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $skuIds = $rows->map(fn (object $row): int => (int) $row->sku_id)->all();
        $skuCodes = $this->resolveSkuCodes($skuIds);

        return $rows->map(function (object $row) use ($skuCodes): array {
            $skuId = (int) $row->sku_id;
            $spkCount = (int) $row->spk_count;
            $doneSpk = (int) $row->done_spk;
            $item = trim((string) ($row->item_label ?? ''));

            return [
                'sku' => $skuCodes[$skuId] ?? "SKU #{$skuId}",
                'item' => $item !== '' ? $item : '—',
                'spkCount' => $spkCount,
                'qty' => (int) round((float) $row->qty_total),
                'doneSpk' => $doneSpk,
                'doneQty' => (int) round((float) $row->done_qty),
                'completionPercent' => $spkCount > 0
                    ? number_format(($doneSpk / $spkCount) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    /**
     * @return list<array{item: string, spkCount: int, qty: int, doneSpk: int, doneQty: int, completionPercent: string}>
     */
    private function resolveItemOutputRows(int $limit): array
    {
        if (! $this->spkHasCategoryPrefixColumn()) {
            return [];
        }

        $doneExpr = $this->doneExpression();
        $groupExpr = $this->tipeItemPrefixIdGroupExpression();

        $rows = $this->monthScopedSpkBase()
            ->selectRaw("
                {$groupExpr} as prefix_group,
                COUNT(*) as spk_count,
                SUM(COALESCE(qty, 1)) as qty_total,
                SUM(CASE WHEN ({$doneExpr}) THEN 1 ELSE 0 END) as done_spk,
                SUM(CASE WHEN ({$doneExpr}) THEN COALESCE(qty, 1) ELSE 0 END) as done_qty
            ")
            ->groupByRaw($groupExpr)
            ->orderByDesc('qty_total')
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $prefixIds = $rows
            ->map(fn (object $row): int => (int) $row->prefix_group)
            ->unique()
            ->values()
            ->all();
        $labels = $this->resolveTipeItemLabels($prefixIds);

        return $rows->map(function (object $row) use ($labels): array {
            $spkCount = (int) $row->spk_count;
            $doneSpk = (int) $row->done_spk;
            $prefixGroup = (int) $row->prefix_group;
            $item = $labels[$prefixGroup] ?? ($prefixGroup > 0 ? "Tipe Item #{$prefixGroup}" : 'Custom');

            return [
                'item' => $item,
                'spkCount' => $spkCount,
                'qty' => (int) round((float) $row->qty_total),
                'doneSpk' => $doneSpk,
                'doneQty' => (int) round((float) $row->done_qty),
                'completionPercent' => $spkCount > 0
                    ? number_format(($doneSpk / $spkCount) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function resolveSkuCodes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        try {
            if (! Schema::connection('second')->hasTable('sku_master')) {
                return [];
            }

            return DB::connection('second')
                ->table('sku_master')
                ->whereIn('id', $ids)
                ->pluck('sku_code', 'id')
                ->map(fn (mixed $code): string => (string) $code)
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Position names keyed by craftsman row id.
     * Craftsmen without a linked employee are omitted so callers can fall back to "-".
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function resolveCraftsmanPositions(array $ids): array
    {
        if (
            $ids === []
            || ! $this->schema->hasTable('mscraftsman')
            || ! $this->schema->hasColumn('mscraftsman', 'employee_id')
            || ! Schema::hasTable('employee')
            || ! Schema::hasTable('positions')
        ) {
            return [];
        }

        /** @var array<int, int> $employeeIdsByCraftsman */
        $employeeIdsByCraftsman = DB::connection('third')
            ->table('mscraftsman')
            ->whereIn('row_id', $ids)
            ->whereNotNull('employee_id')
            ->where('employee_id', '>', 0)
            ->pluck('employee_id', 'row_id')
            ->map(fn (mixed $employeeId): int => (int) $employeeId)
            ->all();

        if ($employeeIdsByCraftsman === []) {
            return [];
        }

        $positionNames = Employee::query()
            ->with('position:id,name')
            ->whereIn('id', array_values(array_unique($employeeIdsByCraftsman)))
            ->get(['id', 'position_id'])
            ->mapWithKeys(fn (Employee $employee): array => [
                $employee->id => trim((string) $employee->position?->name),
            ]);

        $positions = [];

        foreach ($employeeIdsByCraftsman as $craftsmanId => $employeeId) {
            $position = $positionNames->get($employeeId, '');

            if ($position !== '') {
                $positions[(int) $craftsmanId] = $position;
            }
        }

        return $positions;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function resolveCraftsmanNames(array $ids): array
    {
        if ($ids === [] || ! $this->schema->hasTable('mscraftsman')) {
            return [];
        }

        return DB::connection('third')
            ->table('mscraftsman')
            ->whereIn('row_id', $ids)
            ->pluck('name', 'row_id')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();
    }

    /**
     * Master pengrajin (non-deleted) with a non-empty name.
     *
     * @return list<int>
     */
    private function listNonDeletedCraftsmanIds(): array
    {
        if (! $this->schema->hasTable('mscraftsman')) {
            return [];
        }

        $query = DB::connection('third')
            ->table('mscraftsman')
            ->where('row_id', '>', 0);

        if ($this->schema->hasColumn('mscraftsman', 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        return $query
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('row_id')
            ->pluck('row_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * Label tukang keyed by craftsman row id.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function resolveCraftsmanLabelTukang(array $ids): array
    {
        if (
            $ids === []
            || ! $this->schema->hasTable('mscraftsman')
            || ! $this->schema->hasColumn('mscraftsman', 'label_tukang')
        ) {
            return [];
        }

        return DB::connection('third')
            ->table('mscraftsman')
            ->whereIn('row_id', $ids)
            ->pluck('label_tukang', 'row_id')
            ->map(fn (mixed $label): string => trim((string) $label))
            ->all();
    }

    /**
     * @return array{issued: string, returned: string, used: string, difference: string}
     */
    private function resolveGoldAnalytics(): array
    {
        $empty = [
            'issued' => '0.000',
            'returned' => '0.000',
            'used' => '0.000',
            'difference' => '0.000',
        ];

        if (! $this->schema->hasTable('trmaterialgold')) {
            return $empty;
        }

        $query = DB::connection('third')
            ->table('trmaterialgold')
            ->whereIn('transtype_id', [5, 6])
            ->whereNotNull('spk_id')
            ->where('spk_id', '>', 0);

        $this->constrainToMonthScopedSpkIds($query);

        if ($this->schema->hasColumn('trmaterialgold', 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $weights = (clone $query)->selectRaw('
            COALESCE(SUM(CASE WHEN transtype_id = 5 THEN weight ELSE 0 END), 0) as issued_sum,
            COALESCE(SUM(CASE WHEN transtype_id = 6 THEN weight ELSE 0 END), 0) as returned_sum
        ')->first();

        $issued = round((float) ($weights->issued_sum ?? 0), 3);
        $returned = round((float) ($weights->returned_sum ?? 0), 3);
        $used = round($issued - $returned, 2);
        $difference = round($issued - $used - $returned, 2);

        return [
            'issued' => $this->formatWeight($issued),
            'returned' => $this->formatWeight($returned),
            'used' => $this->formatWeight($used),
            'difference' => $this->formatWeight($difference),
        ];
    }

    /**
     * @return array{startCrt: string, endCrt: string, difference: string}
     */
    private function resolveStoneAnalytics(): array
    {
        $empty = [
            'startCrt' => '0.0000',
            'endCrt' => '0.0000',
            'difference' => '0.0000',
        ];

        if (! $this->schema->hasTable('trstone')) {
            return $empty;
        }

        $query = DB::connection('third')
            ->table('trstone')
            ->whereIn('transtype_id', [7, 8])
            ->whereNotNull('spk_id')
            ->where('spk_id', '>', 0);

        $this->constrainToMonthScopedSpkIds($query);

        if ($this->schema->hasColumn('trstone', 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $crtTotals = (clone $query)->selectRaw('
            COALESCE(SUM(CASE WHEN transtype_id = 7 THEN crt ELSE 0 END), 0) as start_sum,
            COALESCE(SUM(CASE WHEN transtype_id = 8 THEN crt ELSE 0 END), 0) as end_sum
        ')->first();

        $startCrt = round((float) ($crtTotals->start_sum ?? 0), 4);
        $endCrt = round((float) ($crtTotals->end_sum ?? 0), 4);
        $difference = round($startCrt - $endCrt, 4);

        return [
            'startCrt' => number_format($startCrt, 4, '.', ''),
            'endCrt' => number_format($endCrt, 4, '.', ''),
            'difference' => number_format($difference, 4, '.', ''),
        ];
    }

    /**
     * SPK yang masuk semua metrik dashboard (Reparasi dikecualikan).
     */
    private function dashboardSpkIdentityQuery(): Builder
    {
        return $this->spkRead->dashboardIdentityQuery();
    }

    private function spkBase(): Builder
    {
        return $this->spkRead->spkBase();
    }

    private function applyExcludesReparationSpkJobFilter(Builder $query, string $table): void
    {
        if (
            ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn($table, 'spk_id')
            || ! $this->schema->hasColumn('spk', 'spk_type')
        ) {
            return;
        }

        $query->where(function (Builder $builder): void {
            $builder->whereNull('spk_id')
                ->orWhere('spk_id', '<=', 0)
                ->orWhereIn('spk_id', $this->dashboardSpkIdentityQuery()->select('row_id'));
        });
    }

    /**
     * Scope backlog: SPK dibuat di tahun kalender berjalan.
     */
    private function yearScopedSpkBase(): Builder
    {
        return $this->spkRead->yearScoped();
    }

    /**
     * SPK dibuat di tahun kalender tertentu (kohort backlog yearly KPI / dashboard).
     */
    private function spkCreatedInYearBase(int $year): Builder
    {
        return $this->spkRead->spkCreatedInYearBase($year);
    }

    private function applyCurrentYearFilter(Builder $query): void
    {
        $yearStart = now()->copy()->startOfYear()->startOfDay();
        $yearEnd = now()->copy()->endOfYear()->endOfDay();

        if ($this->schema->hasColumn('spk', 'created_date')) {
            $query->whereNotNull('created_date')
                ->whereBetween('created_date', [
                    $yearStart->toDateTimeString(),
                    $yearEnd->toDateTimeString(),
                ]);

            return;
        }

        $query->where('spk_no', 'like', now()->format('Y').'/%');
    }

    private function applyPeriodFilter(Builder $query, string $column): void
    {
        $query->whereNotNull($column)
            ->whereBetween($column, [
                $this->periodStart->toDateTimeString(),
                $this->periodEnd->toDateTimeString(),
            ]);
    }

    /**
     * Scope dashboard (selain backlog): SPK dibuat di bulan terpilih
     * ATAU estimasi delivery di bulan terpilih.
     * Backlog memakai yearScopedSpkBase() (tahun berjalan).
     */
    private function applyMonthScopeFilter(Builder $query): void
    {
        $query->where(function (Builder $builder): void {
            $builder->where(function (Builder $created): void {
                $this->applyPeriodFilter($created, 'created_date');
            });

            if ($this->schema->hasColumn('spk', 'estimated_delivery_time')) {
                $builder->orWhere(function (Builder $estimated): void {
                    $this->applyPeriodFilter($estimated, 'estimated_delivery_time');
                });
            }
        });
    }

    private function monthScopedSpkBase(): Builder
    {
        return $this->spkRead->monthScoped($this->periodStart, $this->periodEnd);
    }

    /**
     * Satu kali pluck per request — hindari subquery bulan dievaluasi ulang di tiap tabel proses/material.
     *
     * @return list<int>
     */
    private function monthScopedSpkIds(): array
    {
        if ($this->monthScopedSpkIdsCache !== null) {
            return $this->monthScopedSpkIdsCache;
        }

        if (! $this->schema->hasTable('spk')) {
            return $this->monthScopedSpkIdsCache = [];
        }

        $this->monthScopedSpkIdsCache = $this->monthScopedSpkBase()
            ->pluck('row_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        return $this->monthScopedSpkIdsCache;
    }

    private function constrainToMonthScopedSpkIds(Builder $query, string $column = 'spk_id'): void
    {
        $ids = $this->monthScopedSpkIds();

        if ($ids === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereIntegerInRaw($column, $ids);
    }

    private function primeDashboardCaches(): void
    {
        if (! $this->schema->hasTable('spk')) {
            return;
        }

        $columns = ['row_id'];

        if ($this->schema->hasColumn('spk', 'last_process')) {
            $columns[] = 'last_process';
        }

        $yearRows = $this->yearScopedSpkBase()
            ->orderByDesc('row_id')
            ->limit(self::DASHBOARD_PRIME_ROW_LIMIT)
            ->get($columns);

        $monthRows = $this->monthScopedSpkBase()
            ->orderByDesc('row_id')
            ->limit(self::DASHBOARD_PRIME_ROW_LIMIT)
            ->get($columns);

        $rows = $yearRows->merge($monthRows)->unique('row_id');

        if ($rows->isEmpty()) {
            return;
        }

        $spkIds = $rows
            ->map(fn (object $row): int => (int) $row->row_id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        $this->completions->completedProductionKinds($spkIds);

        if (in_array('last_process', $columns, true)) {
            $this->resolveLastProcessDates($rows, 'Y-m-d H:i:s');
        }
    }

    /**
     * SPK yang produksi terminal-nya selesai di bulan terpilih (tanggal dokumen proses).
     */
    private function monthProductionCompletedSpkBase(): Builder
    {
        $expression = $this->productionCompletedInPeriodExpression();

        if ($expression === '0') {
            return $this->spkBase()->whereRaw('0 = 1');
        }

        return $this->spkBase()->whereRaw("({$expression})");
    }

    private function applyProductionCompletedBetweenFilter(
        Builder $query,
        CarbonInterface $start,
        CarbonInterface $end,
    ): Builder {
        $expression = $this->productionCompletedBetweenExpression($start, $end);

        if ($expression === '0') {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereRaw("({$expression})");
    }

    /**
     * OR dari penyelesaian terminal (Rangka / Barang Jadi) dengan tanggal proses di bulan terpilih.
     */
    private function productionCompletedInPeriodExpression(): string
    {
        return $this->productionCompletedBetweenExpression($this->periodStart, $this->periodEnd);
    }

    /**
     * OR dari penyelesaian terminal dengan tanggal dokumen proses di rentang tertentu.
     */
    private function productionCompletedBetweenExpression(CarbonInterface $start, CarbonInterface $end): string
    {
        $parts = [];
        $refTypes = collect(SpkService::REFERENCE_TYPES)
            ->map(fn (string $type): string => "'{$type}'")
            ->implode(', ');

        if ($this->schema->hasTable('polishfinishedgood')) {
            $chromeStatuses = collect(self::POLES_CHROME_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $deleted = $this->schema->hasColumn('polishfinishedgood', 'is_deleted')
                ? 'AND COALESCE(pfg_completed.is_deleted, 0) = 0'
                : '';

            $dateFilter = $this->processDateBetweenSql('polishfinishedgood', 'pfg_completed', $start, $end);

            $parts[] = "EXISTS (
                SELECT 1
                FROM polishfinishedgood pfg_completed
                WHERE pfg_completed.spk_id = spk.row_id
                  AND pfg_completed.status IN ({$chromeStatuses})
                  {$deleted}
                  AND {$dateFilter}
            )";

            $refStatuses = collect(self::POLES_BARANG_JADI_REF_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $parts[] = "EXISTS (
                SELECT 1
                FROM polishfinishedgood pfg_completed
                WHERE pfg_completed.spk_id = spk.row_id
                  AND pfg_completed.status IN ({$refStatuses})
                  AND spk.spk_type IN ({$refTypes})
                  {$deleted}
                  AND {$dateFilter}
            )";
        }

        if ($this->schema->hasTable('finishinghandmade')) {
            $refStatuses = collect(self::FINISHING_REF_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $deleted = $this->schema->hasColumn('finishinghandmade', 'is_deleted')
                ? 'AND COALESCE(fhm_completed.is_deleted, 0) = 0'
                : '';

            $dateFilter = $this->processDateBetweenSql('finishinghandmade', 'fhm_completed', $start, $end);

            $parts[] = "EXISTS (
                SELECT 1
                FROM finishinghandmade fhm_completed
                WHERE fhm_completed.spk_id = spk.row_id
                  AND fhm_completed.status IN ({$refStatuses})
                  AND spk.spk_type IN ({$refTypes})
                  {$deleted}
                  AND {$dateFilter}
            )";
        }

        if (
            $this->schema->hasTable('diamondmounting')
            && $this->schema->hasTable('polishframe')
        ) {
            $pasangBatuStatuses = collect(self::PASANG_BATU_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $rangkaStatuses = collect(self::POLES_RANGKA_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $dmDeleted = $this->schema->hasColumn('diamondmounting', 'is_deleted')
                ? 'AND COALESCE(dm_completed.is_deleted, 0) = 0'
                : '';

            $pfDeleted = $this->schema->hasColumn('polishframe', 'is_deleted')
                ? 'AND COALESCE(pf_for_dm.is_deleted, 0) = 0'
                : '';

            $dateFilter = $this->processDateBetweenSql('diamondmounting', 'dm_completed', $start, $end);

            $parts[] = "EXISTS (
                SELECT 1
                FROM diamondmounting dm_completed
                INNER JOIN polishframe pf_for_dm
                    ON pf_for_dm.spk_id = spk.row_id
                    AND pf_for_dm.status IN ({$rangkaStatuses})
                    {$pfDeleted}
                WHERE dm_completed.spk_id = spk.row_id
                  AND dm_completed.status IN ({$pasangBatuStatuses})
                  {$dmDeleted}
                  AND {$dateFilter}
            )";
        }

        if ($this->schema->hasTable('polishframe')) {
            $rangkaStatuses = collect(self::POLES_RANGKA_DONE_STATUSES)
                ->map(fn (string $status): string => "'{$status}'")
                ->implode(', ');

            $deleted = $this->schema->hasColumn('polishframe', 'is_deleted')
                ? 'AND COALESCE(pf_completed.is_deleted, 0) = 0'
                : '';

            $dateFilter = $this->processDateBetweenSql('polishframe', 'pf_completed', $start, $end);
            $withoutLaterProcesses = $this->withoutPasangBatuOrPolesChromeExpression('spk.row_id');

            $parts[] = "(
                EXISTS (
                    SELECT 1
                    FROM polishframe pf_completed
                    WHERE pf_completed.spk_id = spk.row_id
                      AND pf_completed.status IN ({$rangkaStatuses})
                      {$deleted}
                      AND {$dateFilter}
                )
                AND {$withoutLaterProcesses}
            )";
        }

        $parts = array_values(array_filter($parts, fn (string $part): bool => $part !== ''));

        if ($parts === []) {
            return '0';
        }

        return '('.implode(' OR ', $parts).')';
    }

    private function processRecordDateExpression(string $table, string $alias): string
    {
        $candidates = [
            'received_craftsman_date',
            'send_craftsman_date',
            'date_to',
            'trans_date',
            'modified_date',
            'created_date',
        ];

        $columns = array_values(array_filter(
            $candidates,
            fn (string $column): bool => $this->schema->hasColumn($table, $column),
        ));

        if ($columns === []) {
            return 'NULL';
        }

        if (count($columns) === 1) {
            return "{$alias}.{$columns[0]}";
        }

        $parts = array_map(
            fn (string $column): string => "{$alias}.{$column}",
            $columns,
        );

        return 'COALESCE('.implode(', ', $parts).')';
    }

    private function processDateBetweenSql(
        string $table,
        string $alias,
        CarbonInterface $start,
        CarbonInterface $end,
    ): string {
        $dateExpression = $this->processRecordDateExpression($table, $alias);
        $startValue = $start->toDateTimeString();
        $endValue = $end->toDateTimeString();

        return "({$dateExpression} IS NOT NULL AND {$dateExpression} >= '{$startValue}' AND {$dateExpression} <= '{$endValue}')";
    }

    /**
     * @return array{0: string, 1: string} done case, pending case SQL fragments for SUM()
     */
    private function terminalProductionStatusCaseExpressions(): array
    {
        $doneExpr = $this->doneExpression();

        if ($doneExpr === '0') {
            return ['0', '1'];
        }

        return [
            "CASE WHEN ({$doneExpr}) THEN 1 ELSE 0 END",
            "CASE WHEN ({$doneExpr}) THEN 0 ELSE 1 END",
        ];
    }

    private function applyProcessPeriodFilter(Builder $query, string $table, string $preferredDateColumn): void
    {
        if (
            $this->schema->hasTable('spk')
            && $this->schema->hasColumn($table, 'spk_id')
        ) {
            $this->constrainToMonthScopedSpkIds($query);

            return;
        }

        $dateColumn = $this->schema->hasColumn($table, $preferredDateColumn)
            ? $preferredDateColumn
            : ($this->schema->hasColumn($table, 'created_date') ? 'created_date' : null);

        if ($dateColumn === null) {
            return;
        }

        $this->applyPeriodFilter($query, $dateColumn);
    }

    /**
     * Performance pengrajin: filter job by tanggal proses di bulan terpilih
     * (mis. send_craftsman_date), bukan scope SPK created/estimated delivery.
     */
    private function applyCraftsmanPerformanceProcessPeriodFilter(Builder $query, string $table, string $preferredDateColumn): void
    {
        $dateColumn = null;

        if ($this->schema->hasColumn($table, $preferredDateColumn)) {
            $dateColumn = $preferredDateColumn;
        } elseif ($this->schema->hasColumn($table, 'send_craftsman_date')) {
            $dateColumn = 'send_craftsman_date';
        } elseif ($this->schema->hasColumn($table, 'created_date')) {
            $dateColumn = 'created_date';
        }

        if ($dateColumn === null) {
            if (
                $this->schema->hasTable('spk')
                && $this->schema->hasColumn($table, 'spk_id')
            ) {
                $query->whereIn('spk_id', $this->monthScopedSpkBase()->select('row_id'));
            }

            $this->applyExcludesReparationSpkJobFilter($query, $table);

            return;
        }

        $this->applyPeriodFilter($query, $dateColumn);
        $this->applyExcludesReparationSpkJobFilter($query, $table);
    }

    private function formatPeriodLabel(): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return ($months[$this->periodStart->month] ?? $this->periodStart->format('F'))
            .' '.$this->periodStart->year;
    }

    private function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }

    private function formatWeight(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /**
     * @return list<array{label: string, count: int, percent: string}>
     */
    private function aggregateSpkDistribution(
        Builder $base,
        string $column,
        int $limit,
        ?int $totalOverride = null,
    ): array {
        if (
            $column !== 'spk_type'
            || ! $this->schema->hasColumn('spk', $column)
        ) {
            return [];
        }

        $rows = (clone $base)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->selectRaw("TRIM(`{$column}`) as label, COUNT(*) as aggregate_count")
            ->groupByRaw("TRIM(`{$column}`)")
            ->orderByDesc('aggregate_count')
            ->limit($limit)
            ->get();

        $total = $totalOverride ?? (int) $rows->sum('aggregate_count');

        return $rows->map(function (object $row) use ($total): array {
            $count = (int) $row->aggregate_count;
            $label = trim((string) $row->label);

            return [
                'label' => $label !== '' ? $label : 'Lainnya',
                'count' => $count,
                'percent' => $total > 0
                    ? number_format(($count / $total) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    /**
     * @param  list<array{label: string, count: int}>  $rows
     * @return list<array{label: string, count: int, percent: string}>
     */
    private function labeledCountsWithPercent(array $rows, int $total): array
    {
        return collect($rows)->map(function (array $row) use ($total): array {
            $count = (int) ($row['count'] ?? 0);

            return [
                'label' => (string) ($row['label'] ?? ''),
                'count' => $count,
                'percent' => $total > 0
                    ? number_format(($count / $total) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    /**
     * @return list<array{label: string, count: int, percent: string}>
     */
    private function resolveInProgressByProcessForQuery(Builder $yearBase, int $inProgressTotal): array
    {
        if (
            ! $this->schema->hasColumn('spk', 'last_process')
            || $inProgressTotal === 0
        ) {
            return [];
        }

        ['inProgress' => $inProgressExpr, 'confirmed' => $confirmedExpr] = $this->statusExpressions();

        $processExpr = "CASE
            WHEN last_process IS NULL OR TRIM(last_process) = '' THEN 'Tanpa Proses'
            ELSE TRIM(last_process)
        END";

        $rows = (clone $yearBase)
            ->whereRaw('NOT ('.$this->doneExpression().')')
            ->whereRaw("NOT ({$confirmedExpr})")
            ->whereRaw("({$inProgressExpr})")
            ->selectRaw("{$processExpr} as process_label, COUNT(*) as aggregate_count")
            ->groupByRaw($processExpr)
            ->orderByDesc('aggregate_count')
            ->get();

        return $rows->map(function (object $row) use ($inProgressTotal): array {
            $count = (int) $row->aggregate_count;
            $label = trim((string) $row->process_label);

            return [
                'label' => $label !== '' ? $label : 'Tanpa Proses',
                'count' => $count,
                'percent' => $inProgressTotal > 0
                    ? number_format(($count / $inProgressTotal) * 100, 1, '.', '')
                    : '0.0',
            ];
        })->values()->all();
    }

    private function applyPluSetScopeOnSpk(Builder $query): Builder
    {
        $query->whereNotNull('plu')
            ->where('plu', '!=', '')
            ->whereRaw("TRIM(plu) <> ''");

        return $query;
    }

    private function applyPluUnsetScopeOnSpk(Builder $query): Builder
    {
        $query->where(function (Builder $builder): void {
            $builder->whereNull('plu')
                ->orWhere('plu', '')
                ->orWhereRaw("TRIM(plu) = ''");
        });

        return $query;
    }

    private function sumSpkQty(Builder $query): int
    {
        if (! $this->schema->hasColumn('spk', 'qty')) {
            return (clone $query)->count();
        }

        return (int) round((float) (clone $query)->sum(DB::raw('COALESCE(qty, 1)')));
    }

    /**
     * @return array{0: int, 1: 'send_to_merch_date'|'production_completion'|null}
     */
    private function resolveYearlyPluIssuedMetrics(
        CarbonInterface $start,
        CarbonInterface $end,
    ): array {
        if (! $this->schema->hasColumn('spk', 'plu')) {
            return [0, null];
        }

        $base = $this->spkBase()
            ->whereNotNull('plu')
            ->where('plu', '!=', '')
            ->whereRaw("TRIM(plu) <> ''");

        if ($this->schema->hasColumn('spk', 'send_to_merch_date')) {
            return [
                (clone $base)
                    ->whereNotNull('send_to_merch_date')
                    ->whereBetween('send_to_merch_date', [
                        $start->toDateString(),
                        $end->toDateString(),
                    ])
                    ->count(),
                'send_to_merch_date',
            ];
        }

        return [
            $this->applyProductionCompletedBetweenFilter(
                clone $base,
                $start,
                $end,
            )->count(),
            'production_completion',
        ];
    }
}
>>>>>>> 36f14467 (add open SKU conflict check on SPK form and improve SKU image resolution)
