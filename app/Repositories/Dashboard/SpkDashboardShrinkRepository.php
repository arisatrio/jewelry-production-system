<?php

namespace App\Repositories\Dashboard;

use App\Repositories\ThirdConnectionSchema;
use App\Services\Dashboard\SpkDashboardFormatting;
use App\Services\Dashboard\SpkDashboardScope;
use Illuminate\Support\Facades\DB;

final class SpkDashboardShrinkRepository
{
    public function __construct(
        private ThirdConnectionSchema $schema,
        private SpkDashboardScope $scope,
    ) {}

    /**
     * @return array{
     *     byProcess: list<array{process: string, totalShrink: string, recordCount: int, avgPercent: string|null, nokCount: int|null}>,
     *     totalShrink: string,
     *     okCount: int,
     *     nokCount: int
     * }
     */
    public function resolve(bool $includeByProcess = true): array
    {
        if (! $includeByProcess) {
            return $this->summaryWithoutProcessDetail();
        }

        /** @var list<array{table: string, label: string, shrink_column: string, date_column: string}> $sources */
        $sources = config('spk_processes.shrink_sources', []);
        $byProcess = [];
        $totalShrink = 0.0;
        $okCount = 0;
        $nokCount = 0;

        foreach ($sources as $source) {
            $row = $this->sourceAggregates($source);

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
                'totalShrink' => SpkDashboardFormatting::weight($row['processShrink']),
                'recordCount' => $row['recordCount'],
                'avgPercent' => $row['avgPercent'] !== null
                    ? number_format($row['avgPercent'], 2, '.', '')
                    : null,
                'nokCount' => $row['processNok'],
            ];
        }

        return [
            'byProcess' => $byProcess,
            'totalShrink' => SpkDashboardFormatting::weight($totalShrink),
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
    private function summaryWithoutProcessDetail(): array
    {
        $finishing = $this->finishingHandmadeAggregates();
        $otherTotal = $this->weightFromOtherProcessTables();
        $totalShrink = round($finishing['processShrink'] + $otherTotal, 3);

        return [
            'byProcess' => [],
            'totalShrink' => SpkDashboardFormatting::weight($totalShrink),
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
    private function sourceAggregates(array $source): ?array
    {
        $table = $source['table'];

        if (! $this->schema->hasTable($table)) {
            return null;
        }

        if ($table === 'finishinghandmade') {
            $finishing = $this->finishingHandmadeAggregates();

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

        $this->scope->applyProcessPeriodFilter($query, $table, $source['date_column']);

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
            'avgPercent' => SpkDashboardFormatting::nullableFloat($stats->avg_percent ?? null),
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
    private function finishingHandmadeAggregates(): array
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
        $this->scope->applyProcessPeriodFilter($query, $table, 'send_craftsman_date');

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
            'avgPercent' => SpkDashboardFormatting::nullableFloat($stats->avg_percent ?? null),
            'okCount' => (int) ($stats->ok_count ?? 0),
            'nokCount' => (int) ($stats->nok_count ?? 0),
        ];
    }

    private function weightFromOtherProcessTables(): float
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

            $this->scope->applyProcessPeriodFilter($branch, $table, $source['date_column']);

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
}
