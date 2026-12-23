<?php

namespace App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SpkProcessDateRepository
{
    /**
     * Per table / spk_id process date. Missing rows are stored as null (negative cache).
     *
     * @var array<string, array<int, string|null>>
     */
    private array $datesByTableAndSpkId = [];

    public function __construct(
        private ThirdConnectionSchema $schema,
    ) {}

    /**
     * @param  list<int>  $spkIds
     * @return array<int, string>
     */
    public function latestDatesForSpks(string $table, array $spkIds): array
    {
        $spkIds = collect($spkIds)
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($spkIds === []) {
            return [];
        }

        $uncached = array_values(array_filter(
            $spkIds,
            fn (int $id): bool => ! array_key_exists($id, $this->datesByTableAndSpkId[$table] ?? []),
        ));

        if ($uncached !== []) {
            $this->hydrateTableDates($table, $uncached);
        }

        $dates = [];

        foreach ($spkIds as $spkId) {
            $date = $this->datesByTableAndSpkId[$table][$spkId] ?? null;

            if ($date !== null && $date !== '') {
                $dates[$spkId] = $date;
            }
        }

        return $dates;
    }

    /**
     * @param  list<int>  $spkIds
     */
    private function hydrateTableDates(string $table, array $spkIds): void
    {
        foreach ($spkIds as $spkId) {
            $this->datesByTableAndSpkId[$table][$spkId] = null;
        }

        if (
            ! $this->schema->hasTable($table)
            || ! $this->schema->hasColumn($table, 'spk_id')
        ) {
            return;
        }

        $dateExpression = $this->processDateExpression($table);

        if ($dateExpression === null) {
            return;
        }

        $query = DB::connection('third')
            ->table($table)
            ->whereIn('spk_id', $spkIds)
            ->selectRaw("spk_id, MAX({$dateExpression}) as process_date")
            ->groupBy('spk_id');

        if ($this->schema->hasColumn($table, 'is_deleted')) {
            $query->where(function (Builder $builder): void {
                $builder->whereNull('is_deleted')
                    ->orWhere('is_deleted', 0);
            });
        }

        foreach ($query->pluck('process_date', 'spk_id') as $spkId => $date) {
            if (! filled($date)) {
                continue;
            }

            $this->datesByTableAndSpkId[$table][(int) $spkId] = (string) $date;
        }
    }

    private function processDateExpression(string $table): ?string
    {
        $candidates = [
            'send_craftsman_date',
            'date_to',
            'trans_date',
            'received_craftsman_date',
            'created_date',
        ];

        $columns = array_values(array_filter(
            $candidates,
            fn (string $column): bool => $this->schema->hasColumn($table, $column),
        ));

        if ($columns === []) {
            return null;
        }

        if (count($columns) === 1) {
            return $columns[0];
        }

        return 'COALESCE('.implode(', ', $columns).')';
    }
}
