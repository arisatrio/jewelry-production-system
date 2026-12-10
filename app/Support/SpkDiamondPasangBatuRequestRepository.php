<?php

namespace App\Support;

use App\Models\DiamondMounting;
use App\Models\SpkDiamond;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;

class SpkDiamondPasangBatuRequestRepository
{
    public const TAB_PENDING = 'pending';

    public const TAB_WITH_PASANG_BATU = 'with_pasang_batu';

    public const TABS = [self::TAB_PENDING, self::TAB_WITH_PASANG_BATU];

    public function __construct(
        private readonly SpkDiamondDocumentService $documents,
        private readonly SpkDiamondPasangBatuImport $spkDiamondImport,
    ) {}

    public function pendingCount(): int
    {
        if (! $this->documents->tableAvailable()) {
            return 0;
        }

        return $this->pendingQuery()->count();
    }

    /**
     * @return array{
     *     data: list<array{
     *         rowId: int,
     *         docNo: string,
     *         spkNo: string|null,
     *         transDate: string,
     *         transDateIso: string|null,
     *         status: string,
     *         statusLabel: string,
     *         stoneCountLabel: string,
     *         spkImageUrl: string|null,
     *         typeSkuLabel: string|null,
     *         itemDescription: string|null,
     *         skuAssigned: bool,
     *         createdBy: string|null,
     *         pasangBatu: array{id: int, docNo: string|null, statusLabel: string}|null
     *     }>,
     *     meta: array{
     *         currentPage: int,
     *         lastPage: int,
     *         perPage: int,
     *         total: int,
     *         tabCounts: array{pending: int, with_pasang_batu: int}
     *     }
     * }
     */
    public function paginate(string $tab = self::TAB_PENDING, string $search = '', int $page = 1, int $perPage = 25): array
    {
        if (! $this->documents->tableAvailable()) {
            return $this->emptyPaginatedResult($page, $perPage);
        }

        $tab = in_array($tab, self::TABS, true) ? $tab : self::TAB_PENDING;
        $page = max(1, $page);
        $perPage = max(1, min($perPage, 50));
        $search = trim($search);

        $query = $tab === self::TAB_WITH_PASANG_BATU
            ? $this->withPasangBatuQuery()
            : $this->pendingQuery();

        $this->applySearch($query, $search);

        $paginator = $query
            ->orderByDesc('row_id')
            ->paginate($perPage, ['*'], 'page', $page);

        $mountingsById = $tab === self::TAB_WITH_PASANG_BATU
            ? $this->mountingsByIdFor(
                $paginator->getCollection()
                    ->pluck('diamondmounting_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->filter(static fn (int $id): bool => $id > 0)
                    ->unique()
                    ->values()
                    ->all(),
            )
            : [];

        $rows = $paginator->getCollection()
            ->map(function (SpkDiamond $document) use ($tab, $mountingsById): array {
                $mountingId = (int) ($document->diamondmounting_id ?? 0);
                $mounting = $tab === self::TAB_WITH_PASANG_BATU && $mountingId > 0
                    ? ($mountingsById[$mountingId] ?? null)
                    : null;

                return $this->toListRow($document, $mounting);
            })
            ->values()
            ->all();

        $pendingCount = $tab === self::TAB_PENDING
            ? (int) $paginator->total()
            : $this->pendingQuery()->count();

        $withPasangBatuCount = $tab === self::TAB_WITH_PASANG_BATU
            ? (int) $paginator->total()
            : $this->withPasangBatuQuery()->count();

        return [
            'data' => $rows,
            'meta' => [
                'currentPage' => (int) $paginator->currentPage(),
                'lastPage' => max(1, (int) $paginator->lastPage()),
                'perPage' => (int) $paginator->perPage(),
                'total' => (int) $paginator->total(),
                'tabCounts' => [
                    self::TAB_PENDING => $pendingCount,
                    self::TAB_WITH_PASANG_BATU => $withPasangBatuCount,
                ],
            ],
        ];
    }

    private function pendingQuery(): Builder
    {
        return SpkDiamond::query()
            ->where('is_deleted', 0)
            ->with($this->productionRelations())
            ->tap(fn (Builder $builder) => $this->spkDiamondImport->applyEligibleForPasangBatuListing($builder, null))
            ->whereNotIn(
                'spk_row_id',
                DiamondMounting::query()
                    ->notDeleted()
                    ->where('spk_id', '>', 0)
                    ->select('spk_id'),
            );
    }

    private function withPasangBatuQuery(): Builder
    {
        return SpkDiamond::query()
            ->where('is_deleted', 0)
            ->with($this->productionRelations())
            ->when(
                $this->documents->diamondMountingIdColumnAvailable(),
                function (Builder $query): void {
                    $query->whereNotNull('diamondmounting_id')
                        ->where('diamondmounting_id', '>', 0);
                },
                function (Builder $query): void {
                    $query->whereRaw('1 = 0');
                },
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function productionRelations(): array
    {
        return [
            'production' => fn ($productionQuery) => $productionQuery
                ->notDeleted()
                ->select([
                    'row_id',
                    'spk_no',
                    'item_name',
                    'file_name',
                    'sku_id',
                    'description',
                    'category_prefix_id',
                ])
                ->with([
                    'categoryPrefix' => fn ($prefixQuery) => $prefixQuery
                        ->select(['id', 'prefix']),
                    'sku' => fn ($skuQuery) => $skuQuery
                        ->select(['id', 'sku_code', 'item_original']),
                ]),
        ];
    }

    private function applySearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';

        $query->where(function (Builder $innerQuery) use ($like): void {
            $innerQuery->where('doc_no', 'like', $like)
                ->orWhere('spk_no', 'like', $like)
                ->orWhereHas('production', function (Builder $productionQuery) use ($like): void {
                    $productionQuery->notDeleted()
                        ->where(function (Builder $productionInner) use ($like): void {
                            $productionInner->where('spk_no', 'like', $like)
                                ->orWhere('item_name', 'like', $like)
                                ->orWhere('customer_name', 'like', $like);
                        });
                });
        });
    }

    /**
     * @param  list<int>  $mountingIds
     * @return array<int, DiamondMounting>
     */
    private function mountingsByIdFor(array $mountingIds): array
    {
        if ($mountingIds === []) {
            return [];
        }

        return DiamondMounting::query()
            ->notDeleted()
            ->whereIn('row_id', $mountingIds)
            ->get(['row_id', 'doc_no', 'status'])
            ->keyBy('row_id')
            ->all();
    }

    /**
     * @return array{
     *     rowId: int,
     *     docNo: string,
     *     spkNo: string|null,
     *     transDate: string,
     *     transDateIso: string|null,
     *     status: string,
     *     statusLabel: string,
     *     stoneCountLabel: string,
     *     spkImageUrl: string|null,
     *     typeSkuLabel: string|null,
     *     itemDescription: string|null,
     *     skuAssigned: bool,
     *     createdBy: string|null,
     *     pasangBatu: array{id: int, docNo: string|null, statusLabel: string}|null
     * }
     */
    private function toListRow(SpkDiamond $document, ?DiamondMounting $mounting): array
    {
        $statusPayload = SpkDiamondStatus::payloadForDocument($document);
        $production = $document->production;
        $itemPresentation = SpkProductionListItemPresentation::forProduction($production);
        $storedItems = is_array($document->items) ? $document->items : [];
        $stoneTotals = $this->stonePcsTotalsBySource($storedItems);

        $pasangBatu = null;

        if ($mounting !== null) {
            $pasangBatu = [
                'id' => (int) $mounting->row_id,
                'docNo' => filled($mounting->doc_no) ? (string) $mounting->doc_no : null,
                'statusLabel' => $mounting->statusLabel(),
            ];
        }

        return [
            'rowId' => (int) $document->row_id,
            'docNo' => (string) $document->doc_no,
            'spkNo' => filled($document->spk_no)
                ? (string) $document->spk_no
                : ($production !== null ? $production->spk_no : null),
            'transDate' => $this->displayDate($document->tanggal),
            'transDateIso' => $this->isoDate($document->tanggal),
            'status' => $statusPayload['status'],
            'statusLabel' => $statusPayload['label'],
            'stoneCountLabel' => $this->formatStoneCountLabel(
                $stoneTotals['microPcs'],
                $stoneTotals['dossierPcs'],
            ),
            ...$itemPresentation,
            'createdBy' => filled($document->created_by) ? (string) $document->created_by : null,
            'pasangBatu' => $pasangBatu,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $storedItems
     * @return array{microPcs: int, dossierPcs: int}
     */
    private function stonePcsTotalsBySource(array $storedItems): array
    {
        $microPcs = 0;
        $dossierPcs = 0;

        foreach ($storedItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $pcs = (int) round((float) str_replace(',', '.', (string) ($item['reservedPcs'] ?? '0')));

            if ($pcs <= 0) {
                continue;
            }

            $source = (string) ($item['source'] ?? '');

            if ($source === SpkStoneAllocationService::SOURCE_MICRO) {
                $microPcs += $pcs;
            } elseif ($source === SpkStoneAllocationService::SOURCE_DOSSIER) {
                $dossierPcs += $pcs;
            }
        }

        return [
            'microPcs' => $microPcs,
            'dossierPcs' => $dossierPcs,
        ];
    }

    private function formatStoneCountLabel(int $microPcs, int $dossierPcs): string
    {
        return sprintf('Micro %d Pcs, Dossier %d Pcs', $microPcs, $dossierPcs);
    }

    private function displayDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            return Carbon::parse($value)->timezone(config('app.timezone'))->format('d-M-Y');
        } catch (\Throwable) {
            return '—';
        }
    }

    private function isoDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{
     *     data: list<never>,
     *     meta: array{
     *         currentPage: int,
     *         lastPage: int,
     *         perPage: int,
     *         total: int,
     *         tabCounts: array{pending: int, with_pasang_batu: int}
     *     }
     * }
     */
    private function emptyPaginatedResult(int $page, int $perPage): array
    {
        return [
            'data' => [],
            'meta' => [
                'currentPage' => max(1, $page),
                'lastPage' => 1,
                'perPage' => max(1, min($perPage, 50)),
                'total' => 0,
                'tabCounts' => [
                    self::TAB_PENDING => 0,
                    self::TAB_WITH_PASANG_BATU => 0,
                ],
            ],
        ];
    }
}
