<?php

namespace App\Repositories;

use App\Support\SpkService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SpkReadRepository
{
    public function __construct(
        private ThirdConnectionSchema $schema,
    ) {}

    public function dashboardIdentityQuery(): Builder
    {
        $query = DB::connection('third')->table('spk')->where('is_deleted', 0);

        if ($this->schema->hasColumn('spk', 'spk_type')) {
            $query->where(function (Builder $builder): void {
                $builder->whereNull('spk_type')
                    ->orWhere('spk_type', '!=', SpkService::REPARATION_TYPE);
            });
        }

        return $query;
    }

    public function spkBase(): Builder
    {
        return $this->dashboardIdentityQuery();
    }

    public function yearScoped(): Builder
    {
        return $this->spkCreatedInYearBase((int) now()->format('Y'));
    }

    public function spkCreatedInYearBase(int $year): Builder
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = Carbon::create($year, 12, 31)->endOfDay();

        $query = $this->spkBase();

        if ($this->schema->hasColumn('spk', 'created_date')) {
            $query
                ->whereNotNull('created_date')
                ->whereBetween('created_date', [
                    $start->toDateTimeString(),
                    $end->toDateTimeString(),
                ]);

            return $query;
        }

        $query->where('spk_no', 'like', "{$year}/%");

        return $query;
    }

    public function monthScoped(CarbonInterface $periodStart, CarbonInterface $periodEnd): Builder
    {
        $query = $this->spkBase();

        $query->where(function (Builder $builder) use ($periodStart, $periodEnd): void {
            $builder->where(function (Builder $created) use ($periodStart, $periodEnd): void {
                $created->whereNotNull('created_date')
                    ->whereBetween('created_date', [
                        $periodStart->toDateTimeString(),
                        $periodEnd->toDateTimeString(),
                    ]);
            });

            if ($this->schema->hasColumn('spk', 'estimated_delivery_time')) {
                $builder->orWhere(function (Builder $estimated) use ($periodStart, $periodEnd): void {
                    $estimated->whereNotNull('estimated_delivery_time')
                        ->whereBetween('estimated_delivery_time', [
                            $periodStart->toDateTimeString(),
                            $periodEnd->toDateTimeString(),
                        ]);
                });
            }
        });

        return $query;
    }

    /**
     * @return list<string>
     */
    public function listSelectColumns(): array
    {
        $columns = [
            'row_id',
            'spk_no',
            'spk_type',
            'customer_name',
            'item_name',
            'order_date',
            'estimated_delivery_time',
            'last_process',
        ];

        foreach ([
            'status',
            'is_inprocess',
            'request_order_no',
            'created_date',
            'description',
            'sku_id',
            'category_prefix_id',
        ] as $column) {
            if ($this->schema->hasColumn('spk', $column)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * @param  list<string>|null  $columns
     * @return Collection<int, object>
     */
    public function listRows(Builder $query, int $limit = 200, ?array $columns = null): Collection
    {
        $columns ??= $this->listSelectColumns();

        return (clone $query)
            ->orderByDesc('row_id')
            ->limit($limit)
            ->get($columns);
    }

    /**
     * Month-scope KPI aggregates in a single query (count, gold sum, averages).
     *
     * @return array{
     *     total: int,
     *     goldRequirement: float,
     *     avgEstimatedDays: float|null,
     *     avgLeadDays: float|null,
     *     avgYieldPercent: float|null
     * }
     */
    public function monthDashboardStats(Builder $monthScoped): array
    {
        $selects = ['COUNT(*) as total_count'];

        if ($this->schema->hasColumn('spk', 'gold_weight')) {
            $selects[] = 'COALESCE(SUM(gold_weight), 0) as gold_requirement_sum';
        }

        if ($this->schema->hasColumn('spk', 'work_estimated')) {
            $selects[] = 'AVG(CASE WHEN work_estimated IS NOT NULL AND work_estimated > 0 THEN work_estimated END) as avg_work_estimated';
        }

        if (
            $this->schema->hasColumn('spk', 'created_date')
            && $this->schema->hasColumn('spk', 'modified_date')
        ) {
            $selects[] = "AVG(CASE WHEN status = 'SPKDONE' AND created_date IS NOT NULL AND modified_date IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_date, modified_date) / 24 END) as avg_lead_days";
        }

        if (
            $this->schema->hasColumn('spk', 'gold_weight')
            && $this->schema->hasColumn('spk', 'last_weight')
        ) {
            $selects[] = "AVG(CASE WHEN status = 'SPKDONE' AND gold_weight IS NOT NULL AND gold_weight > 0 AND last_weight IS NOT NULL AND last_weight > 0 THEN (last_weight / gold_weight) * 100 END) as avg_yield_percent";
        }

        /** @var object{
         *     total_count?: int|string|null,
         *     gold_requirement_sum?: float|string|null,
         *     avg_work_estimated?: float|string|null,
         *     avg_lead_days?: float|string|null,
         *     avg_yield_percent?: float|string|null
         * }|null $row
         */
        $row = (clone $monthScoped)->selectRaw(implode(', ', $selects))->first();

        return [
            'total' => (int) ($row->total_count ?? 0),
            'goldRequirement' => round((float) ($row->gold_requirement_sum ?? 0), 3),
            'avgEstimatedDays' => $this->nullableFloat($row->avg_work_estimated ?? null),
            'avgLeadDays' => $this->nullableFloat($row->avg_lead_days ?? null),
            'avgYieldPercent' => $this->nullableFloat($row->avg_yield_percent ?? null),
        ];
    }

    private function nullableFloat(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $float = (float) $value;

        return is_finite($float) ? $float : null;
    }
}
