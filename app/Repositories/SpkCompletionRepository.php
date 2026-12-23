<?php

namespace App\Repositories;

use App\Support\SpkDashboardAnalytics;
use App\Support\SpkService;
use Illuminate\Support\Facades\DB;

final class SpkCompletionRepository
{
    /** @var array<int, true> */
    private array $resolvedCompletionSpkIds = [];

    /** @var array<int, SpkDashboardAnalytics::KEY_DONE_RANGKA|SpkDashboardAnalytics::KEY_DONE_BARANG_JADI> */
    private array $kindBySpkId = [];

    /** @var array<string, list<int>> */
    private array $completedSpkIdsFromTableMemo = [];

    /** @var array<string, list<int>> */
    private array $completedReferenceSpkIdsFromTableMemo = [];

    public function __construct(
        private ThirdConnectionSchema $schema,
    ) {}

    /**
     * @param  list<int|string|null>  $spkIds
     * @return array<int, SpkDashboardAnalytics::KEY_DONE_RANGKA|SpkDashboardAnalytics::KEY_DONE_BARANG_JADI>
     */
    public function completedProductionKinds(array $spkIds): array
    {
        $spkIds = $this->normalizeSpkIds($spkIds);

        if ($spkIds === []) {
            return [];
        }

        $toResolve = array_values(array_filter(
            $spkIds,
            fn (int $id): bool => ! isset($this->resolvedCompletionSpkIds[$id]),
        ));

        if ($toResolve !== []) {
            $this->resolveKindsForSpkIds($toResolve);
        }

        $kinds = [];

        foreach ($spkIds as $id) {
            if (isset($this->kindBySpkId[$id])) {
                $kinds[$id] = $this->kindBySpkId[$id];
            }
        }

        return $kinds;
    }

    /**
     * @param  list<int>  $spkIds
     */
    private function resolveKindsForSpkIds(array $spkIds): void
    {
        foreach ($spkIds as $id) {
            $this->resolvedCompletionSpkIds[$id] = true;
        }

        $barangJadiIds = array_flip([
            ...$this->completedPolesChromeSpkIds($spkIds),
            ...$this->completedReferencePolesBarangJadiSpkIds($spkIds),
            ...$this->completedReferenceFinishingSpkIds($spkIds),
            ...$this->completedPasangBatuTrackBarangJadiSpkIds($spkIds),
        ]);
        $rangkaIds = array_flip($this->completedTerminalPolesRangkaSpkIds($spkIds));

        foreach ($spkIds as $id) {
            if (isset($barangJadiIds[$id])) {
                $this->kindBySpkId[$id] = SpkDashboardAnalytics::KEY_DONE_BARANG_JADI;
            } elseif (isset($rangkaIds[$id])) {
                $this->kindBySpkId[$id] = SpkDashboardAnalytics::KEY_DONE_RANGKA;
            }
        }
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function completedPolesChromeSpkIds(array $spkIds): array
    {
        return $this->completedSpkIdsFromTable(
            'polishfinishedgood',
            SpkDashboardAnalytics::POLES_CHROME_DONE_STATUSES,
            $spkIds,
        );
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function completedPolesRangkaSpkIds(array $spkIds): array
    {
        return $this->completedSpkIdsFromTable(
            'polishframe',
            SpkDashboardAnalytics::POLES_RANGKA_DONE_STATUSES,
            $spkIds,
        );
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function completedTerminalPolesRangkaSpkIds(array $spkIds): array
    {
        $rangkaIds = $this->completedPolesRangkaSpkIds($spkIds);

        if ($rangkaIds === []) {
            return [];
        }

        $withLaterProcesses = array_flip($this->spkIdsWithPasangBatuOrPolesChrome($rangkaIds));

        return array_values(array_filter(
            $rangkaIds,
            fn (int $id): bool => ! isset($withLaterProcesses[$id]),
        ));
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function completedPasangBatuTrackBarangJadiSpkIds(array $spkIds): array
    {
        $rangkaIds = $this->completedPolesRangkaSpkIds($spkIds);

        if ($rangkaIds === []) {
            return [];
        }

        $pasangBatuDoneIds = array_flip(
            $this->completedSpkIdsFromTable(
                'diamondmounting',
                SpkDashboardAnalytics::PASANG_BATU_DONE_STATUSES,
                $rangkaIds,
            ),
        );

        if (! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'last_process')) {
            return array_values(array_filter(
                $rangkaIds,
                fn (int $id): bool => isset($pasangBatuDoneIds[$id]),
            ));
        }

        $lastProcessPasangBatuIds = DB::connection('third')
            ->table('spk')
            ->whereIn('row_id', $rangkaIds)
            ->whereRaw("UPPER(TRIM(COALESCE(last_process, ''))) = 'PASANG BATU'")
            ->pluck('row_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return array_values(array_unique([
            ...array_filter($rangkaIds, fn (int $id): bool => isset($pasangBatuDoneIds[$id])),
            ...$lastProcessPasangBatuIds,
        ]));
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function spkIdsWithPasangBatuOrPolesChrome(array $spkIds): array
    {
        $spkIds = $this->normalizeSpkIds($spkIds);

        if ($spkIds === []) {
            return [];
        }

        $found = [];

        foreach (SpkDashboardAnalytics::PASANG_BATU_OR_POLES_CHROME_TABLES as $table) {
            if (! $this->schema->hasTable($table)) {
                continue;
            }

            $query = DB::connection('third')
                ->table($table)
                ->whereIn('spk_id', $spkIds);

            if ($this->schema->hasColumn($table, 'is_deleted')) {
                $query->where(function ($builder): void {
                    $builder->whereNull('is_deleted')
                        ->orWhere('is_deleted', 0);
                });
            }

            foreach ($query->distinct()->pluck('spk_id') as $spkId) {
                $found[(int) $spkId] = true;
            }
        }

        return array_map('intval', array_keys($found));
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function completedReferencePolesBarangJadiSpkIds(array $spkIds): array
    {
        return $this->completedReferenceSpkIdsFromTable(
            'polishfinishedgood',
            SpkDashboardAnalytics::POLES_BARANG_JADI_REF_DONE_STATUSES,
            $spkIds,
        );
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    public function completedReferenceFinishingSpkIds(array $spkIds): array
    {
        return $this->completedReferenceSpkIdsFromTable(
            'finishinghandmade',
            SpkDashboardAnalytics::FINISHING_REF_DONE_STATUSES,
            $spkIds,
        );
    }

    /**
     * @param  list<string>  $statuses
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    private function completedReferenceSpkIdsFromTable(string $table, array $statuses, array $spkIds): array
    {
        $spkIds = $this->normalizeSpkIds($spkIds);

        if ($spkIds === []) {
            return [];
        }

        $cacheKey = $this->tableStatusesSpkIdsKey($table, $statuses, $spkIds);

        if (array_key_exists($cacheKey, $this->completedReferenceSpkIdsFromTableMemo)) {
            return $this->completedReferenceSpkIdsFromTableMemo[$cacheKey];
        }

        if (
            ! $this->schema->hasTable($table)
            || ! $this->schema->hasTable('spk')
            || ! $this->schema->hasColumn('spk', 'spk_type')
        ) {
            return $this->completedReferenceSpkIdsFromTableMemo[$cacheKey] = [];
        }

        $query = DB::connection('third')
            ->table("{$table} as process")
            ->join('spk', 'spk.row_id', '=', 'process.spk_id')
            ->whereIn('process.spk_id', $spkIds)
            ->whereIn('process.status', $statuses)
            ->whereIn('spk.spk_type', SpkService::REFERENCE_TYPES);

        if ($this->schema->hasColumn($table, 'is_deleted')) {
            $query->where(function ($builder): void {
                $builder->whereNull('process.is_deleted')
                    ->orWhere('process.is_deleted', 0);
            });
        }

        return $this->completedReferenceSpkIdsFromTableMemo[$cacheKey] = $query
            ->distinct()
            ->pluck('process.spk_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<string>  $statuses
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    private function completedSpkIdsFromTable(string $table, array $statuses, array $spkIds): array
    {
        $spkIds = $this->normalizeSpkIds($spkIds);

        if ($spkIds === []) {
            return [];
        }

        $cacheKey = $this->tableStatusesSpkIdsKey($table, $statuses, $spkIds);

        if (array_key_exists($cacheKey, $this->completedSpkIdsFromTableMemo)) {
            return $this->completedSpkIdsFromTableMemo[$cacheKey];
        }

        if (! $this->schema->hasTable($table)) {
            return $this->completedSpkIdsFromTableMemo[$cacheKey] = [];
        }

        $query = DB::connection('third')
            ->table($table)
            ->whereIn('spk_id', $spkIds)
            ->whereIn('status', $statuses);

        if ($this->schema->hasColumn($table, 'is_deleted')) {
            $query->where(function ($builder): void {
                $builder->whereNull('is_deleted')
                    ->orWhere('is_deleted', 0);
            });
        }

        return $this->completedSpkIdsFromTableMemo[$cacheKey] = $query
            ->distinct()
            ->pluck('spk_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<string>  $statuses
     * @param  list<int>  $spkIds
     */
    private function tableStatusesSpkIdsKey(string $table, array $statuses, array $spkIds): string
    {
        sort($statuses);

        return $table.'|'.implode(',', $statuses).'|'.implode(',', $spkIds);
    }

    /**
     * @param  list<int|string|null>  $spkIds
     * @return list<int>
     */
    private function normalizeSpkIds(array $spkIds): array
    {
        return collect($spkIds)
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
