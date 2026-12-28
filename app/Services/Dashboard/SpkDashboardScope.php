<?php

namespace App\Services\Dashboard;

use App\Repositories\SpkReadRepository;
use App\Repositories\ThirdConnectionSchema;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/**
 * Periode dashboard & scope SPK bulan (created OR estimated delivery).
 */
final class SpkDashboardScope
{
    /** @var list<int>|null */
    private ?array $monthScopedSpkIdsCache = null;

    public function __construct(
        private SpkReadRepository $spkRead,
        private ThirdConnectionSchema $schema,
        private CarbonInterface $periodStart,
        private CarbonInterface $periodEnd,
    ) {}

    public function periodStart(): CarbonInterface
    {
        return $this->periodStart;
    }

    public function periodEnd(): CarbonInterface
    {
        return $this->periodEnd;
    }

    public function monthScopedSpkBase(): Builder
    {
        return $this->spkRead->monthScoped($this->periodStart, $this->periodEnd);
    }

    public function yearScopedSpkBase(): Builder
    {
        return $this->spkRead->yearScoped();
    }

    /**
     * @return list<int>
     */
    public function monthScopedSpkIds(): array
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

    public function constrainToMonthScopedSpkIds(Builder $query, string $column = 'spk_id'): void
    {
        $ids = $this->monthScopedSpkIds();

        if ($ids === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereIntegerInRaw($column, $ids);
    }

    public function applyProcessPeriodFilter(Builder $query, string $table, string $preferredDateColumn): void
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

    public function applyPeriodFilter(Builder $query, string $column): void
    {
        $query->whereNotNull($column)
            ->whereBetween($column, [
                $this->periodStart->toDateTimeString(),
                $this->periodEnd->toDateTimeString(),
            ]);
    }
}
