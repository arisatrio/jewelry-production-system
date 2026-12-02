<?php

namespace App\Support;

use App\Models\Production;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SpkBarangJadiPluList
{
    private const INVENTORY_CONNECTION = 'second';

    private const INVENTORY_TABLE = 'inventory';

    private const LEGACY_SPK_TABLE = 'spk';

    public function __construct(
        private InventoryPluSkuLookup $pluSkuLookup,
        private FakturBarangJadiReceiptService $fakturReceipts,
    ) {}

    /**
     * Daftar PLU yang terhubung ke nomor SPK ini (inventori + header produksi terkait).
     *
     * @return array{
     *     spkNo: string,
     *     inventoryAvailable: bool,
     *     rows: list<array{
     *         plu: string,
     *         productionSpkType: string|null,
     *         isCurrentSpkPlu: bool,
     *         deliveryDate: string|null,
     *         inventoryInputDate: string|null,
     *     }>
     * }
     */
    public function forProduction(Production $production): array
    {
        $spkNo = trim((string) $production->spk_no);
        $currentPlu = filled($production->plu) ? trim((string) $production->plu) : '';
        $currentRowId = (int) $production->row_id;

        /** @var array<string, array<string, mixed>> $byPlu */
        $byPlu = [];

        if ($spkNo !== '') {
            $this->mergeInventoryRows($byPlu, $spkNo);
            $this->mergeLegacyInventorySpkRows($byPlu, $spkNo);
            $this->mergeProductionHeaders($byPlu, $spkNo, $currentRowId, $production->ref_spk_id);
        }

        if ($currentPlu !== '') {
            $this->upsertPluRow($byPlu, $currentPlu, [
                'productionRowId' => $currentRowId,
                'productionSpkType' => filled($production->spk_type)
                    ? trim((string) $production->spk_type)
                    : null,
                'isCurrentSpkPlu' => true,
            ]);
        }

        $rows = [];

        foreach ($byPlu as $plu => $row) {
            $rows[] = [
                'plu' => trim((string) $plu),
                'productionRowId' => isset($row['productionRowId']) ? (int) $row['productionRowId'] : null,
                'productionSpkType' => filled($row['productionSpkType'] ?? null)
                    ? trim((string) $row['productionSpkType'])
                    : null,
                'isCurrentSpkPlu' => ($row['isCurrentSpkPlu'] ?? false) === true,
                'deliveryDate' => null,
                'inventoryInputDate' => null,
            ];
        }

        $this->applyDeliveryDates($rows);
        $this->applyInventoryInputDates($rows);

        $rows = array_map(
            fn (array $row): array => [
                'plu' => $row['plu'],
                'productionSpkType' => $row['productionSpkType'],
                'isCurrentSpkPlu' => $row['isCurrentSpkPlu'],
                'deliveryDate' => $row['deliveryDate'],
                'inventoryInputDate' => $row['inventoryInputDate'],
            ],
            $rows,
        );

        usort($rows, function (array $left, array $right): int {
            if ($left['isCurrentSpkPlu'] !== $right['isCurrentSpkPlu']) {
                return $left['isCurrentSpkPlu'] ? -1 : 1;
            }

            return strnatcasecmp((string) $left['plu'], (string) $right['plu']);
        });

        return [
            'spkNo' => $spkNo,
            'inventoryAvailable' => $this->pluSkuLookup->tableAvailable(),
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<array{plu: string, productionRowId: int|null, productionSpkType: string|null, isCurrentSpkPlu: bool, deliveryDate: string|null, inventoryInputDate: string|null}>  $rows
     */
    private function applyDeliveryDates(array &$rows): void
    {
        $productionRowIds = collect($rows)
            ->pluck('productionRowId')
            ->filter(fn (mixed $id): bool => is_int($id) && $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($productionRowIds === []) {
            return;
        }

        $sendToMerchByRowId = Production::query()
            ->whereIn('row_id', $productionRowIds)
            ->get(['row_id', 'send_to_merch_date'])
            ->mapWithKeys(function (Production $item): array {
                $date = $item->send_to_merch_date?->format('d-M-Y');

                return [(int) $item->row_id => filled($date) ? $date : null];
            })
            ->all();

        $fakturByRowId = $this->fakturReceipts->latestFakturDetailsBySpkRowIds($productionRowIds);

        foreach ($rows as &$row) {
            $rowId = $row['productionRowId'];

            if (! is_int($rowId) || $rowId <= 0) {
                continue;
            }

            $faktur = $fakturByRowId[$rowId] ?? null;
            $delivery = $sendToMerchByRowId[$rowId] ?? null;

            if ($delivery === null && $faktur !== null) {
                $tanggal = trim((string) ($faktur['tanggal'] ?? ''));

                if ($tanggal !== '' && $tanggal !== '-') {
                    $delivery = $tanggal;
                }
            }

            $row['deliveryDate'] = $delivery;
        }

        unset($row);
    }

    /**
     * @param  list<array{plu: string, productionRowId: int|null, productionSpkType: string|null, isCurrentSpkPlu: bool, deliveryDate: string|null, inventoryInputDate: string|null}>  $rows
     */
    private function applyInventoryInputDates(array &$rows): void
    {
        if (! $this->pluSkuLookup->tableAvailable() || $rows === []) {
            return;
        }

        $pluColumn = $this->pluSkuLookup->pluColumnName();

        if ($pluColumn === null) {
            return;
        }

        $dateColumn = $this->resolveInventoryInputDateColumn();

        if ($dateColumn === null) {
            return;
        }

        $plus = collect($rows)
            ->pluck('plu')
            ->filter(fn (mixed $plu): bool => is_string($plu) && trim($plu) !== '')
            ->map(fn (string $plu): string => trim($plu))
            ->unique()
            ->values()
            ->all();

        if ($plus === []) {
            return;
        }

        $query = DB::connection(self::INVENTORY_CONNECTION)
            ->table(self::INVENTORY_TABLE)
            ->whereIn($pluColumn, $plus);

        if ($this->pluSkuLookup->hasColumn('is_deleted')) {
            $query->where('is_deleted', 0);
        }

        if ($this->pluSkuLookup->hasColumn('row_id')) {
            $query->orderByDesc('row_id');
        }

        /** @var array<string, string|null> $inputDateByPlu */
        $inputDateByPlu = [];

        foreach ($query->get([$pluColumn, $dateColumn]) as $record) {
            $plu = trim((string) ($record->{$pluColumn} ?? ''));

            if ($plu === '' || isset($inputDateByPlu[$plu])) {
                continue;
            }

            $inputDateByPlu[$plu] = $this->formatInventoryInputDate($record->{$dateColumn} ?? null);
        }

        foreach ($rows as &$row) {
            $plu = trim((string) ($row['plu'] ?? ''));
            $row['inventoryInputDate'] = $inputDateByPlu[$plu] ?? null;
        }

        unset($row);
    }

    private function resolveInventoryInputDateColumn(): ?string
    {
        if ($this->pluSkuLookup->hasColumn('created_at')) {
            return 'created_at';
        }

        if ($this->pluSkuLookup->hasColumn('created_date')) {
            return 'created_date';
        }

        return null;
    }

    private function formatInventoryInputDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->format('d-M-Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $byPlu
     */
    private function mergeInventoryRows(array &$byPlu, string $spkNo): void
    {
        if (! $this->pluSkuLookup->tableAvailable()) {
            return;
        }

        $pluColumn = $this->pluSkuLookup->pluColumnName();

        if ($pluColumn === null || ! $this->pluSkuLookup->hasColumn('spk')) {
            return;
        }

        $query = DB::connection(self::INVENTORY_CONNECTION)
            ->table(self::INVENTORY_TABLE)
            ->whereRaw('TRIM(`spk`) = ?', [$spkNo])
            ->whereNotNull($pluColumn)
            ->whereRaw("TRIM(`{$pluColumn}`) <> ''");

        if ($this->pluSkuLookup->hasColumn('is_deleted')) {
            $query->where('is_deleted', 0);
        }

        if ($this->pluSkuLookup->hasColumn('row_id')) {
            $query->orderByDesc('row_id');
        }

        foreach ($query->get([$pluColumn]) as $row) {
            $plu = trim((string) ($row->{$pluColumn} ?? ''));

            if ($plu === '') {
                continue;
            }

            $this->upsertPluRow($byPlu, $plu, []);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $byPlu
     */
    private function mergeLegacyInventorySpkRows(array &$byPlu, string $spkNo): void
    {
        if (! Schema::connection(self::INVENTORY_CONNECTION)->hasTable(self::LEGACY_SPK_TABLE)) {
            return;
        }

        if (
            ! Schema::connection(self::INVENTORY_CONNECTION)->hasColumn(self::LEGACY_SPK_TABLE, 'spk_no')
            || ! Schema::connection(self::INVENTORY_CONNECTION)->hasColumn(self::LEGACY_SPK_TABLE, 'plu')
        ) {
            return;
        }

        $query = DB::connection(self::INVENTORY_CONNECTION)
            ->table(self::LEGACY_SPK_TABLE)
            ->whereRaw('TRIM(`spk_no`) = ?', [$spkNo])
            ->whereNotNull('plu')
            ->whereRaw("TRIM(`plu`) <> ''");

        if (Schema::connection(self::INVENTORY_CONNECTION)->hasColumn(self::LEGACY_SPK_TABLE, 'is_deleted')) {
            $query->where('is_deleted', 0);
        }

        foreach ($query->get(['plu']) as $row) {
            $plu = trim((string) ($row->plu ?? ''));

            if ($plu === '') {
                continue;
            }

            $this->upsertPluRow($byPlu, $plu, []);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $byPlu
     */
    private function mergeProductionHeaders(
        array &$byPlu,
        string $spkNo,
        int $currentRowId,
        ?int $refSpkId,
    ): void {
        $query = Production::query()
            ->notDeleted()
            ->whereNotNull('plu')
            ->where('plu', '!=', '')
            ->where(function ($builder) use ($spkNo, $currentRowId, $refSpkId): void {
                $builder->whereRaw('TRIM(`spk_no`) = ?', [$spkNo])
                    ->orWhere('row_id', $currentRowId);

                if ($refSpkId !== null && $refSpkId > 0) {
                    $builder->orWhere('row_id', $refSpkId)
                        ->orWhere('ref_spk_id', $currentRowId)
                        ->orWhere('ref_spk_id', $refSpkId);
                } else {
                    $builder->orWhere('ref_spk_id', $currentRowId);
                }
            });

        foreach ($query->get(['row_id', 'plu', 'spk_type']) as $row) {
            $plu = trim((string) $row->plu);

            if ($plu === '') {
                continue;
            }

            $this->upsertPluRow($byPlu, $plu, [
                'productionRowId' => (int) $row->row_id,
                'productionSpkType' => filled($row->spk_type) ? trim((string) $row->spk_type) : null,
                'isCurrentSpkPlu' => (int) $row->row_id === $currentRowId,
            ]);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $byPlu
     * @param  array<string, mixed>  $fields
     */
    private function upsertPluRow(array &$byPlu, string $plu, array $fields): void
    {
        if (! isset($byPlu[$plu])) {
            $byPlu[$plu] = [
                'productionRowId' => null,
                'productionSpkType' => null,
                'isCurrentSpkPlu' => false,
            ];
        }

        foreach ($fields as $key => $value) {
            if ($key === 'isCurrentSpkPlu') {
                $byPlu[$plu][$key] = $byPlu[$plu][$key] === true || $value === true;

                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $byPlu[$plu][$key] = $value;
        }
    }
}
