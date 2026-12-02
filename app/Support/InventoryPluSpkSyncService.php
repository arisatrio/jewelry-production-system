<?php

namespace App\Support;

use App\Models\Production;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InventoryPluSpkSyncService
{
    private const PREVIEW_LIMIT = 1000;

    public function __construct(
        private InventorySpkSync $inventorySpkSync,
    ) {}

    public function isAvailable(): bool
    {
        return $this->inventorySpkSync->inventoryTableAvailable()
            && $this->inventorySpkSync->inventoryHasColumn('spk')
            && $this->inventoryPluColumn() !== null;
    }

    /**
     * @return array{
     *     available: bool,
     *     truncated: bool,
     *     summary: array{
     *         total: int,
     *         canApply: int,
     *         cannotApply: int,
     *     },
     *     rows: list<array{
     *         rowId: int,
     *         spkNo: string,
     *         productionPluCurrent: string|null,
     *         productionPluAfter: string|null,
     *         issueLabels: list<string>,
     *         canApply: bool,
     *         syncProductionPlu: bool,
     *         syncInventorySpk: bool,
     *         inventorySpkCurrent: string|null,
     *         inventorySpkAfter: string|null,
     *     }>
     * }
     */
    public function preview(): array
    {
        if (! $this->isAvailable()) {
            return [
                'available' => false,
                'truncated' => false,
                'summary' => [
                    'total' => 0,
                    'canApply' => 0,
                    'cannotApply' => 0,
                ],
                'rows' => [],
            ];
        }

        $pluBySpkNo = $this->latestInventoryPluBySpkNo();
        $candidates = $this->syncCandidateProductionQuery()
            ->orderByDesc('row_id')
            ->limit(self::PREVIEW_LIMIT + 1)
            ->get(['row_id', 'spk_no', 'plu']);

        $truncated = $candidates->count() > self::PREVIEW_LIMIT;
        $candidates = $candidates->take(self::PREVIEW_LIMIT);

        $plus = $candidates
            ->map(fn (Production $production): ?string => $this->normalizedPlu($production->plu))
            ->filter(fn (?string $plu): bool => $plu !== null)
            ->unique()
            ->values()
            ->all();

        $inventorySpkByPlu = $this->latestInventorySpkByPlu($plus);

        $rows = [];

        foreach ($candidates as $production) {
            $resolved = $this->resolveRow(
                $production,
                $inventorySpkByPlu,
                $pluBySpkNo,
            );

            if ($resolved === null || ! $resolved['canApply']) {
                continue;
            }

            $rows[] = $resolved;
        }

        $total = count($rows);

        return [
            'available' => true,
            'truncated' => $truncated,
            'summary' => [
                'total' => $total,
                'canApply' => $total,
                'cannotApply' => 0,
            ],
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<int>  $rowIds
     * @return array{
     *     message: string,
     *     applied: int,
     *     skipped: int,
     * }
     */
    public function apply(array $rowIds, string $actor): array
    {
        if (! $this->isAvailable()) {
            return [
                'message' => 'Sinkronisasi PLU tidak tersedia di environment ini.',
                'applied' => 0,
                'skipped' => 0,
            ];
        }

        $rowIds = collect($rowIds)
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($rowIds === []) {
            return [
                'message' => 'Tidak ada SPK yang dipilih.',
                'applied' => 0,
                'skipped' => 0,
            ];
        }

        $productions = $this->syncCandidateProductionQuery()
            ->whereIn('row_id', $rowIds)
            ->get()
            ->keyBy('row_id');

        $pluBySpkNo = $this->latestInventoryPluBySpkNo();
        $plus = $productions
            ->map(fn (Production $production): ?string => $this->normalizedPlu($production->plu))
            ->filter(fn (?string $plu): bool => $plu !== null)
            ->unique()
            ->values()
            ->all();
        $inventorySpkByPlu = $this->latestInventorySpkByPlu($plus);

        $applied = 0;
        $skipped = 0;
        /** @var Collection<int, Production> $syncToInventory */
        $syncToInventory = collect();

        foreach ($rowIds as $rowId) {
            $production = $productions->get($rowId);

            if ($production === null) {
                $skipped++;

                continue;
            }

            $resolved = $this->resolveRow($production, $inventorySpkByPlu, $pluBySpkNo);

            if ($resolved === null || ! $resolved['canApply']) {
                $skipped++;

                continue;
            }

            if ($resolved['syncProductionPlu']) {
                $pluAfter = trim((string) $resolved['productionPluAfter']);
                $production->plu = $pluAfter;
                $production->save();
                $production->refresh();
                $inventorySpkByPlu[$pluAfter] = $inventorySpkByPlu[$pluAfter]
                    ?? $this->latestInventorySpkByPlu([$pluAfter])[$pluAfter]
                    ?? null;
            }

            if ($resolved['syncInventorySpk']) {
                $syncToInventory->put((int) $production->row_id, $production);
            }

            $applied++;
        }

        if ($syncToInventory->isNotEmpty()) {
            $this->inventorySpkSync->syncSpkNumbers($syncToInventory->values(), $actor);
        }

        return [
            'message' => $applied > 0
                ? "Berhasil menyinkronkan {$applied} SPK (produksi ↔ inventory)."
                : 'Tidak ada baris yang dapat disinkronkan.',
            'applied' => $applied,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<string, string|null>  $inventorySpkByPlu
     * @param  array<string, string>  $pluBySpkNo
     * @return array{
     *     rowId: int,
     *     spkNo: string,
     *     productionPluCurrent: string|null,
     *     productionPluAfter: string|null,
     *     issueLabels: list<string>,
     *     canApply: bool,
     *     syncProductionPlu: bool,
     *     syncInventorySpk: bool,
     *     inventorySpkCurrent: string|null,
     *     inventorySpkAfter: string|null,
     * }|null
     */
    private function resolveRow(
        Production $production,
        array $inventorySpkByPlu,
        array $pluBySpkNo,
    ): ?array {
        $spkNo = trim((string) $production->spk_no);
        $productionPlu = $this->normalizedPlu($production->plu);
        $pluFromInventory = $pluBySpkNo[$spkNo] ?? null;

        $issues = [];
        $syncProductionPlu = false;
        $syncInventorySpk = false;
        $productionPluAfter = null;
        $inventorySpkAfter = null;

        if ($productionPlu === null && $spkNo !== '') {
            if ($pluFromInventory === null) {
                $issues[] = 'PLU produksi kosong dan tidak ditemukan PLU di inventory untuk nomor SPK ini';
            } else {
                $issues[] = 'PLU produksi kosong — akan diisi dari inventory';
                $syncProductionPlu = true;
                $productionPluAfter = $pluFromInventory;
                $productionPlu = $pluFromInventory;
            }
        }

        if ($productionPlu !== null) {
            $hasInventoryRow = array_key_exists($productionPlu, $inventorySpkByPlu);
            $inventorySpk = $hasInventoryRow ? $inventorySpkByPlu[$productionPlu] : null;

            if (! $hasInventoryRow) {
                $issues[] = 'Tidak ada baris inventory untuk PLU ini';
            } elseif ($this->isBlankSpk($inventorySpk)) {
                $issues[] = 'Kolom SPK di inventory masih kosong — akan diisi dari produksi';
                $syncInventorySpk = true;
                $inventorySpkAfter = $spkNo;
            } elseif (trim((string) $inventorySpk) !== $spkNo) {
                $issues[] = 'Nomor SPK di inventory tidak sesuai — akan diselaraskan dari produksi';
                $syncInventorySpk = true;
                $inventorySpkAfter = $spkNo;
            }
        }

        if ($issues === []) {
            return null;
        }

        $canApply = $syncProductionPlu || $syncInventorySpk;

        return [
            'rowId' => (int) $production->row_id,
            'spkNo' => $spkNo,
            'productionPluCurrent' => $this->normalizedPlu($production->plu),
            'productionPluAfter' => $syncProductionPlu ? $productionPluAfter : null,
            'issueLabels' => $issues,
            'canApply' => $canApply,
            'syncProductionPlu' => $syncProductionPlu,
            'syncInventorySpk' => $syncInventorySpk,
            'inventorySpkCurrent' => $productionPlu !== null
                ? $this->displaySpkValue($inventorySpkByPlu[$productionPlu] ?? null)
                : null,
            'inventorySpkAfter' => $syncInventorySpk ? $inventorySpkAfter : null,
        ];
    }

    /**
     * @return Builder<Production>
     */
    private function syncCandidateProductionQuery(): Builder
    {
        return Production::query()
            ->notDeleted()
            ->where('spk_type', '!=', SpkService::REPARATION_TYPE)
            ->whereNotNull('spk_no')
            ->whereRaw("TRIM(spk_no) <> ''");
    }

    /**
     * @return array<string, string>
     */
    private function latestInventoryPluBySpkNo(): array
    {
        $pluColumn = $this->inventoryPluColumn();

        if ($pluColumn === null) {
            return [];
        }

        $query = DB::connection('second')->table('inventory');

        if ($this->inventorySpkSync->inventoryHasColumn('is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $select = [$pluColumn, 'spk'];

        if ($this->inventorySpkSync->inventoryHasColumn('row_id')) {
            $select[] = 'row_id';
            $query->orderByDesc('row_id');
        }

        /** @var array<string, string> $bySpkNo */
        $bySpkNo = [];

        foreach ($query->get($select) as $record) {
            $spkNo = trim((string) ($record->spk ?? ''));
            $plu = trim((string) ($record->{$pluColumn} ?? ''));

            if ($spkNo === '' || $plu === '' || isset($bySpkNo[$spkNo])) {
                continue;
            }

            $bySpkNo[$spkNo] = $plu;
        }

        return $bySpkNo;
    }

    /**
     * @param  list<string>  $plus
     * @return array<string, string|null>
     */
    private function latestInventorySpkByPlu(array $plus): array
    {
        $pluColumn = $this->inventoryPluColumn();

        if ($pluColumn === null || $plus === []) {
            return [];
        }

        $query = DB::connection('second')
            ->table('inventory')
            ->whereIn($pluColumn, $plus);

        if ($this->inventorySpkSync->inventoryHasColumn('is_deleted')) {
            $query->where('is_deleted', 0);
        }

        $select = [$pluColumn, 'spk'];

        if ($this->inventorySpkSync->inventoryHasColumn('row_id')) {
            $select[] = 'row_id';
            $query->orderByDesc('row_id');
        }

        /** @var array<string, string|null> $byPlu */
        $byPlu = [];

        foreach ($query->get($select) as $record) {
            $plu = trim((string) ($record->{$pluColumn} ?? ''));

            if ($plu === '' || array_key_exists($plu, $byPlu)) {
                continue;
            }

            $spk = $record->spk ?? null;
            $byPlu[$plu] = is_string($spk) ? trim($spk) : null;
        }

        return $byPlu;
    }

    private function inventoryPluColumn(): ?string
    {
        if ($this->inventorySpkSync->inventoryHasColumn('plu')) {
            return 'plu';
        }

        if ($this->inventorySpkSync->inventoryHasColumn('identity_code')) {
            return 'identity_code';
        }

        return null;
    }

    private function normalizedPlu(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        $plu = trim((string) $value);

        return $plu !== '' ? $plu : null;
    }

    private function isBlankSpk(?string $value): bool
    {
        return trim((string) ($value ?? '')) === '';
    }

    private function displaySpkValue(?string $value): ?string
    {
        return $this->isBlankSpk($value) ? null : trim((string) $value);
    }
}
