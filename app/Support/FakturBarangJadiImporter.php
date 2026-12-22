<?php

namespace App\Support;

use App\Http\Requests\PrintFakturBarangJadiRequest;
use App\Models\Employee;
use App\Models\Production;
use App\Models\SerahTerimaFakturBarangJadi;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class FakturBarangJadiImporter
{
    private const MAX_SPK_PER_RECEIPT = 100;

    private const IMPORT_TIME_LIMIT_SECONDS = 600;

    /** @var array<string, true>|null */
    private ?array $activeEmployeeNames = null;

    public const DEFAULT_IMPORT_WORKFLOW = FakturBarangJadiWorkflowStatus::RECEIVED;

    /**
     * @var list<string>
     */
    private const EXPECTED_HEADERS = [
        'no faktur',
        'tanggal',
        'dari',
        'untuk',
        'no spk',
        'plu',
        'berat akhir barang jadi (emas + batu)',
        'diserahkan oleh',
        'diketahui oleh',
        'diterima oleh',
    ];

    public function __construct(
        private readonly FakturBarangJadiReceiptService $receipts,
        private readonly SerahTerimaFakturBarangJadiDocNumberGenerator $docNumberGenerator,
    ) {}

    /**
     * @return array{
     *     importedReceipts: int,
     *     importedSpk: int,
     *     errors: list<array{row: int, messages: list<string>}>
     * }
     */
    /**
     * @return array{
     *     valid: bool,
     *     previewToken?: string,
     *     summary?: array{receiptCount: int, spkCount: int, skippedSpkCount: int},
     *     receipts?: list<array{
     *         docNo: string,
     *         tanggal: string,
     *         dari: string,
     *         untuk: string,
     *         items: list<array{spkNo: string, plu: string|null, lastWeight: string|null}>,
     *         skippedItems: list<array{spkNo: string, plu: string|null}>
     *     }>,
     *     errors?: list<array{row: int, messages: list<string>}>
     * }
     */
    public function preview(UploadedFile $file, int $userId): array
    {
        $this->extendTimeLimit();

        $built = $this->parseAndBuildGroups($file);

        if ($built['errors'] !== []) {
            return [
                'valid' => false,
                'errors' => $built['errors'],
            ];
        }

        if ($built['groups'] === []) {
            throw ValidationException::withMessages([
                'file' => 'Tidak ada faktur yang dapat diimport.',
            ]);
        }

        $previewToken = (string) Str::uuid();
        $spkCount = collect($built['groups'])
            ->sum(fn (array $group): int => $group['productions']->count());
        $skippedSpkCount = collect($built['groups'])
            ->sum(fn (array $group): int => count(array_unique(array_column($group['inventory_only_rows'], 'spk_no'))));

        Cache::put(
            $this->previewCacheKey($userId, $previewToken),
            $this->serializeGroups($built['groups']),
            now()->addHour(),
        );

        return [
            'valid' => true,
            'previewToken' => $previewToken,
            'summary' => [
                'receiptCount' => collect($built['groups'])
                    ->filter(fn (array $group): bool => $group['productions']->isNotEmpty())
                    ->count(),
                'spkCount' => $spkCount,
                'skippedSpkCount' => $skippedSpkCount,
            ],
            'receipts' => $this->presentGroupsForPreview($built['groups']),
        ];
    }

    public function commit(string $previewToken, int $userId, string $actor): array
    {
        $this->extendTimeLimit();

        if (! $this->receipts->tableAvailable()) {
            throw ValidationException::withMessages([
                'preview_token' => 'Penyimpanan faktur barang jadi belum tersedia di database.',
            ]);
        }

        $cacheKey = $this->previewCacheKey($userId, $previewToken);
        $cached = Cache::get($cacheKey);

        if (! is_array($cached) || $cached === []) {
            throw ValidationException::withMessages([
                'preview_token' => 'Pratinjau import sudah kedaluwarsa. Unggah ulang file Excel.',
            ]);
        }

        $groups = $this->hydrateGroups($cached);

        $result = $this->persistGroups($groups, $actor);

        Cache::forget($cacheKey);

        return $result;
    }

    /**
     * @return array{
     *     importedReceipts: int,
     *     importedSpk: int,
     *     errors: list<array{row: int, messages: list<string>}>
     * }
     */
    public function import(UploadedFile $file, string $actor): array
    {
        $this->extendTimeLimit();

        $built = $this->parseAndBuildGroups($file);

        if ($built['errors'] !== []) {
            return [
                'importedReceipts' => 0,
                'importedSpk' => 0,
                'skippedSpk' => 0,
                'errors' => $built['errors'],
            ];
        }

        if ($built['groups'] === []) {
            throw ValidationException::withMessages([
                'file' => 'Tidak ada faktur yang dapat diimport.',
            ]);
        }

        return $this->persistGroups($built['groups'], $actor);
    }

    /**
     * @param  list<array{
     *     doc_no: string|null,
     *     tanggal: string,
     *     dari: string,
     *     untuk: string,
     *     workflow: string,
     *     diserahkan_oleh: string|null,
     *     diketahui_oleh: string|null,
     *     diterima_oleh: string|null,
     *     productions: Collection<int, Production>,
     *     plu_by_row_id: array<int, string>,
     *     last_weight_by_row_id: array<int, string>,
     *     import_rows_by_row_id: array<int, list<array{plu: string|null, last_weight: string|null}>>,
     *     inventory_only_rows: list<array{spk_no: string, plu: string|null}>,
     * }>  $groups
     * @return array{
     *     importedReceipts: int,
     *     importedSpk: int,
     *     skippedSpk: int,
     *     errors: list<array{row: int, messages: list<string>}>
     * }
     */
    private function persistGroups(array $groups, string $actor): array
    {
        $importedReceipts = 0;
        $importedSpk = 0;
        $skippedSpk = 0;

        DB::connection('third')->transaction(function () use ($groups, $actor, &$importedReceipts, &$importedSpk, &$skippedSpk): void {
            foreach ($groups as $group) {
                if ($group['productions']->isNotEmpty()) {
                    $this->receipts->createReceiptFromImport($group, $actor, $this->docNumberGenerator);
                    $importedReceipts++;
                    $importedSpk += $group['productions']->count();
                }

                $skippedSpk += $this->syncInventoryOnlyRows($group['inventory_only_rows'], $actor);
            }
        });

        return [
            'importedReceipts' => $importedReceipts,
            'importedSpk' => $importedSpk,
            'skippedSpk' => $skippedSpk,
            'errors' => [],
        ];
    }

    /**
     * SPK yang sudah tercantum pada faktur aktif dengan tanggal pengiriman lebih baru:
     * data SPK dan faktur tidak diubah, hanya kolom spk pada inventory yang diisi.
     *
     * @param  list<array{spk_no: string, plu: string|null}>  $rows
     * @return int Jumlah SPK yang dilewati.
     */
    private function syncInventoryOnlyRows(array $rows, string $actor): int
    {
        $sync = app(InventorySpkSync::class);

        foreach ($rows as $row) {
            if (filled($row['plu'])) {
                $sync->syncInventorySpkNumberOnly((string) $row['plu'], $row['spk_no'], $actor);
            }
        }

        return count(array_unique(array_column($rows, 'spk_no')));
    }

    /**
     * @return array{
     *     errors: list<array{row: int, messages: list<string>}>,
     *     groups: list<array{
     *         doc_no: string|null,
     *         tanggal: string,
     *         dari: string,
     *         untuk: string,
     *         workflow: string,
     *         diserahkan_oleh: string|null,
     *         diketahui_oleh: string|null,
     *         diterima_oleh: string|null,
     *         productions: Collection<int, Production>,
     *         plu_by_row_id: array<int, string>,
     *         last_weight_by_row_id: array<int, string>,
     *         import_rows_by_row_id: array<int, list<array{plu: string|null, last_weight: string|null}>>,
     *         inventory_only_rows: list<array{spk_no: string, plu: string|null}>,
     *     }>
     * }
     */
    private function parseAndBuildGroups(UploadedFile $file): array
    {
        if (! $this->receipts->tableAvailable()) {
            throw ValidationException::withMessages([
                'file' => 'Penyimpanan faktur barang jadi belum tersedia di database.',
            ]);
        }

        $spreadsheet = IOFactory::load($file->getRealPath());
        $worksheet = $spreadsheet->getActiveSheet();
        $highestRow = (int) $worksheet->getHighestDataRow();

        if ($highestRow < 1) {
            throw ValidationException::withMessages([
                'file' => 'File Excel kosong.',
            ]);
        }

        $this->assertHeaderRow($worksheet->rangeToArray('A1:J1', null, true, false)[0] ?? []);

        $parsedRows = [];
        $errors = [];

        for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
            $cells = $worksheet->rangeToArray("A{$rowNumber}:J{$rowNumber}", null, true, false)[0] ?? [];

            if ($this->isBlankRow($cells)) {
                continue;
            }

            $rowErrors = $this->validateRowCells($cells, $rowNumber);

            if ($rowErrors !== []) {
                $errors[] = [
                    'row' => $rowNumber,
                    'messages' => $rowErrors,
                ];

                continue;
            }

            $parsedRows[] = [
                'row' => $rowNumber,
                'data' => $this->mapRow($cells),
            ];
        }

        if ($parsedRows === [] && $errors === []) {
            throw ValidationException::withMessages([
                'file' => 'Tidak ada baris data untuk diimport.',
            ]);
        }

        if ($errors !== []) {
            return [
                'errors' => $errors,
                'groups' => [],
            ];
        }

        $groups = $this->buildGroups($parsedRows, $errors);

        if ($errors !== []) {
            return [
                'errors' => $errors,
                'groups' => [],
            ];
        }

        return [
            'errors' => [],
            'groups' => $groups,
        ];
    }

    private function previewCacheKey(int $userId, string $previewToken): string
    {
        return "faktur-bj-import-preview:{$userId}:{$previewToken}";
    }

    /**
     * @param  list<array{
     *     doc_no: string|null,
     *     tanggal: string,
     *     dari: string,
     *     untuk: string,
     *     workflow: string,
     *     diserahkan_oleh: string|null,
     *     diketahui_oleh: string|null,
     *     diterima_oleh: string|null,
     *     productions: Collection<int, Production>,
     *     plu_by_row_id: array<int, string>,
     *     last_weight_by_row_id: array<int, string>,
     *     import_rows_by_row_id: array<int, list<array{plu: string|null, last_weight: string|null}>>,
     *     inventory_only_rows: list<array{spk_no: string, plu: string|null}>,
     * }>  $groups
     * @return list<array<string, mixed>>
     */
    private function serializeGroups(array $groups): array
    {
        return collect($groups)
            ->map(fn (array $group): array => [
                'doc_no' => $group['doc_no'],
                'tanggal' => $group['tanggal'],
                'dari' => $group['dari'],
                'untuk' => $group['untuk'],
                'workflow' => $group['workflow'],
                'diserahkan_oleh' => $group['diserahkan_oleh'],
                'diketahui_oleh' => $group['diketahui_oleh'],
                'diterima_oleh' => $group['diterima_oleh'],
                'production_row_ids' => $group['productions']
                    ->map(fn (Production $production): int => (int) $production->row_id)
                    ->values()
                    ->all(),
                'plu_by_row_id' => $group['plu_by_row_id'],
                'last_weight_by_row_id' => $group['last_weight_by_row_id'],
                'import_rows_by_row_id' => $group['import_rows_by_row_id'],
                'inventory_only_rows' => $group['inventory_only_rows'],
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $serialized
     * @return list<array{
     *     doc_no: string|null,
     *     tanggal: string,
     *     dari: string,
     *     untuk: string,
     *     workflow: string,
     *     diserahkan_oleh: string|null,
     *     diketahui_oleh: string|null,
     *     diterima_oleh: string|null,
     *     productions: Collection<int, Production>,
     *     plu_by_row_id: array<int, string>,
     *     last_weight_by_row_id: array<int, string>,
     *     import_rows_by_row_id: array<int, list<array{plu: string|null, last_weight: string|null}>>,
     *     inventory_only_rows: list<array{spk_no: string, plu: string|null}>,
     * }>
     */
    private function hydrateGroups(array $serialized): array
    {
        $rowIds = collect($serialized)
            ->flatMap(fn (array $group): array => $group['production_row_ids'] ?? [])
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $productionsById = Production::query()
            ->notDeleted()
            ->whereIn('row_id', $rowIds)
            ->get()
            ->keyBy('row_id');

        $groups = [];

        foreach ($serialized as $group) {
            $productions = collect($group['production_row_ids'] ?? [])
                ->map(fn (mixed $id): ?Production => $productionsById->get((int) $id))
                ->filter(fn (?Production $production): bool => $production !== null)
                ->values();

            $inventoryOnlyRows = is_array($group['inventory_only_rows'] ?? null) ? $group['inventory_only_rows'] : [];

            if ($productions->isEmpty() && $inventoryOnlyRows === []) {
                continue;
            }

            $groups[] = [
                'doc_no' => $group['doc_no'] ?? null,
                'tanggal' => (string) ($group['tanggal'] ?? ''),
                'dari' => (string) ($group['dari'] ?? ''),
                'untuk' => (string) ($group['untuk'] ?? ''),
                'workflow' => (string) ($group['workflow'] ?? self::DEFAULT_IMPORT_WORKFLOW),
                'diserahkan_oleh' => $group['diserahkan_oleh'] ?? null,
                'diketahui_oleh' => $group['diketahui_oleh'] ?? null,
                'diterima_oleh' => $group['diterima_oleh'] ?? null,
                'productions' => $productions,
                'plu_by_row_id' => is_array($group['plu_by_row_id'] ?? null) ? $group['plu_by_row_id'] : [],
                'last_weight_by_row_id' => is_array($group['last_weight_by_row_id'] ?? null) ? $group['last_weight_by_row_id'] : [],
                'import_rows_by_row_id' => is_array($group['import_rows_by_row_id'] ?? null) ? $group['import_rows_by_row_id'] : [],
                'inventory_only_rows' => $inventoryOnlyRows,
            ];
        }

        if ($groups === []) {
            throw ValidationException::withMessages([
                'preview_token' => 'Data SPK pada pratinjau tidak lagi valid.',
            ]);
        }

        return $groups;
    }

    /**
     * @param  list<array{
     *     doc_no: string|null,
     *     tanggal: string,
     *     dari: string,
     *     untuk: string,
     *     workflow: string,
     *     diserahkan_oleh: string|null,
     *     diketahui_oleh: string|null,
     *     diterima_oleh: string|null,
     *     productions: Collection<int, Production>,
     *     plu_by_row_id: array<int, string>,
     *     last_weight_by_row_id: array<int, string>,
     *     import_rows_by_row_id: array<int, list<array{plu: string|null, last_weight: string|null}>>,
     *     inventory_only_rows: list<array{spk_no: string, plu: string|null}>,
     * }>  $groups
     * @return list<array{
     *     docNo: string,
     *     tanggal: string,
     *     dari: string,
     *     untuk: string,
     *     items: list<array{spkNo: string, plu: string|null, lastWeight: string|null}>,
     *     skippedItems: list<array{spkNo: string, plu: string|null}>
     * }>
     */
    private function presentGroupsForPreview(array $groups): array
    {
        $receipts = [];

        foreach ($groups as $group) {
            $items = [];

            foreach ($group['productions'] as $production) {
                $rowId = (int) $production->row_id;
                $importRows = $group['import_rows_by_row_id'][$rowId] ?? [];

                if ($importRows === []) {
                    $items[] = [
                        'spkNo' => (string) ($production->spk_no ?? ''),
                        'plu' => $group['plu_by_row_id'][$rowId] ?? null,
                        'lastWeight' => $group['last_weight_by_row_id'][$rowId] ?? null,
                    ];

                    continue;
                }

                foreach ($importRows as $importRow) {
                    $items[] = [
                        'spkNo' => (string) ($production->spk_no ?? ''),
                        'plu' => $importRow['plu'],
                        'lastWeight' => $importRow['last_weight'],
                    ];
                }
            }

            $receipts[] = [
                'docNo' => filled($group['doc_no']) ? (string) $group['doc_no'] : '(otomatis)',
                'tanggal' => (string) $group['tanggal'],
                'dari' => (string) $group['dari'],
                'untuk' => (string) $group['untuk'],
                'items' => $items,
                'skippedItems' => array_map(
                    fn (array $row): array => [
                        'spkNo' => $row['spk_no'],
                        'plu' => $row['plu'],
                    ],
                    $group['inventory_only_rows'],
                ),
            ];
        }

        return $receipts;
    }

    /**
     * @param  list<array{row: int, data: array<string, mixed>}>  $parsedRows
     * @param  list<array{row: int, messages: list<string>}>  $errors
     * @return list<array{
     *     doc_no: string|null,
     *     tanggal: string,
     *     dari: string,
     *     untuk: string,
     *     workflow: string,
     *     diserahkan_oleh: string|null,
     *     diketahui_oleh: string|null,
     *     diterima_oleh: string|null,
     *     productions: Collection<int, Production>,
     * }>
     */
    private function buildGroups(array $parsedRows, array &$errors): array
    {
        /** @var array<string, list<array{row: int, data: array<string, mixed>}>>  $buckets */
        $buckets = [];
        /** @var array<string, array{row: int, plus: list<string>}> $spkAssignments */
        $spkAssignments = [];

        foreach ($parsedRows as $parsedRow) {
            $data = $parsedRow['data'];
            $key = $this->groupKey($data);
            $buckets[$key][] = $parsedRow;

            $spkNo = (string) $data['spk_no'];
            $plu = trim((string) ($data['plu'] ?? ''));

            if (! isset($spkAssignments[$spkNo])) {
                $spkAssignments[$spkNo] = [
                    'row' => $parsedRow['row'],
                    'plus' => [$plu],
                ];

                continue;
            }

            $first = $spkAssignments[$spkNo];

            if ($plu === '' || in_array($plu, $first['plus'], true) || in_array('', $first['plus'], true)) {
                $errors[] = [
                    'row' => $parsedRow['row'],
                    'messages' => [
                        "No SPK {$spkNo} muncul lebih dari sekali (baris {$first['row']}); setiap baris wajib memiliki PLU yang berbeda.",
                    ],
                ];

                continue;
            }

            $spkAssignments[$spkNo]['plus'][] = $plu;
        }

        if ($errors !== []) {
            return [];
        }

        $blockedIds = $this->receipts->spkRowIdsOnOpenReceipts();
        /** @var array<int, string>|null $latestReceiptDates */
        $latestReceiptDates = null;
        $groups = [];

        foreach ($buckets as $bucket) {
            $header = $bucket[0]['data'];
            $headerRow = $bucket[0]['row'];

            foreach ($bucket as $entry) {
                if (! $this->headersMatch($header, $entry['data'])) {
                    $errors[] = [
                        'row' => $entry['row'],
                        'messages' => [
                            'Kolom faktur (No Faktur, Tanggal, Dari, Untuk, tanda tangan) harus sama untuk SPK dalam satu faktur.',
                        ],
                    ];
                }
            }

            if ($errors !== []) {
                continue;
            }

            /** @var array<string, array{row: int, data: array<string, mixed>}> $uniqueEntries */
            $uniqueEntries = [];

            foreach ($bucket as $entry) {
                $uniqueEntries[(string) $entry['data']['spk_no']] ??= $entry;
            }

            $spkNos = array_map(strval(...), array_keys($uniqueEntries));

            $productions = Production::query()
                ->notDeleted()
                ->whereIn('spk_no', $spkNos)
                ->get()
                ->keyBy(fn (Production $production): string => (string) $production->spk_no);

            foreach ($uniqueEntries as $entry) {
                $spkNo = (string) $entry['data']['spk_no'];

                if (! $productions->has($spkNo)) {
                    $errors[] = [
                        'row' => $entry['row'],
                        'messages' => ["No SPK {$spkNo} tidak ditemukan atau bukan tipe yang dapat difakturkan."],
                    ];
                }
            }

            if ($errors !== []) {
                continue;
            }

            /** @var array<string, true> $skippedSpkNos */
            $skippedSpkNos = [];

            foreach ($uniqueEntries as $entry) {
                $production = $productions->get((string) $entry['data']['spk_no']);
                $rowId = (int) $production->row_id;

                if (isset($blockedIds[$rowId])) {
                    $latestReceiptDates ??= $this->receipts->latestFakturDatesBySpkRowIds(array_keys($blockedIds));

                    if ($this->isOlderThanCurrentDelivery((string) $header['tanggal'], $production, $latestReceiptDates)) {
                        $skippedSpkNos[(string) $production->spk_no] = true;

                        continue;
                    }

                    $currentDelivery = $this->currentDeliveryDate($production, $latestReceiptDates) ?? '-';

                    $errors[] = [
                        'row' => $entry['row'],
                        'messages' => [
                            "SPK {$production->spk_no} sudah tercantum pada faktur barang jadi aktif (tanggal pengiriman saat ini: {$currentDelivery}, tanggal import: {$header['tanggal']}).",
                        ],
                    ];

                    continue;
                }

                $from = (string) $header['dari'];
                $currentLocation = trim((string) ($production->location ?? Production::DEFAULT_LOCATION));

                if (strcasecmp($currentLocation, $from) !== 0) {
                    $errors[] = [
                        'row' => $entry['row'],
                        'messages' => ["SPK {$production->spk_no} tidak berada di lokasi {$from}."],
                    ];
                }
            }

            if ($errors !== []) {
                continue;
            }

            $receiptEntries = array_filter(
                $uniqueEntries,
                fn (array $entry): bool => ! isset($skippedSpkNos[(string) $entry['data']['spk_no']]),
            );

            if (count($receiptEntries) > self::MAX_SPK_PER_RECEIPT) {
                $errors[] = [
                    'row' => $headerRow,
                    'messages' => ['Satu faktur maksimal '.self::MAX_SPK_PER_RECEIPT.' SPK.'],
                ];

                continue;
            }

            $docNo = $header['doc_no'];

            if ($receiptEntries !== [] && filled($docNo)) {
                $exists = SerahTerimaFakturBarangJadi::query()
                    ->withTrashed()
                    ->where('doc_no', $docNo)
                    ->exists();

                if ($exists) {
                    $errors[] = [
                        'row' => $headerRow,
                        'messages' => ["No Faktur {$docNo} sudah digunakan."],
                    ];

                    continue;
                }
            }

            $orderedProductions = collect($receiptEntries)
                ->map(fn (array $entry): Production => $productions->get((string) $entry['data']['spk_no']))
                ->values();

            $pluByRowId = [];
            $lastWeightByRowId = [];
            $importRowsByRowId = [];
            $inventoryOnlyRows = [];

            foreach ($bucket as $entry) {
                $spkNo = (string) $entry['data']['spk_no'];

                if (isset($skippedSpkNos[$spkNo])) {
                    $skippedPlu = trim((string) ($entry['data']['plu'] ?? ''));

                    $inventoryOnlyRows[] = [
                        'spk_no' => $spkNo,
                        'plu' => $skippedPlu !== '' ? $skippedPlu : null,
                    ];

                    continue;
                }

                $production = $productions->get($spkNo);
                $rowId = (int) $production->row_id;
                $plu = $entry['data']['plu'] ?? null;
                $lastWeight = $entry['data']['last_weight'] ?? null;

                if (filled($plu)) {
                    $pluByRowId[$rowId] = trim((string) $plu);
                }

                if (filled($lastWeight)) {
                    $lastWeightByRowId[$rowId] = (string) $lastWeight;
                }

                $importRowsByRowId[$rowId][] = [
                    'plu' => filled($plu) ? trim((string) $plu) : null,
                    'last_weight' => filled($lastWeight) ? (string) $lastWeight : null,
                ];
            }

            $groups[] = [
                'doc_no' => filled($docNo) ? (string) $docNo : null,
                'tanggal' => (string) $header['tanggal'],
                'dari' => (string) $header['dari'],
                'untuk' => (string) $header['untuk'],
                'workflow' => (string) $header['workflow'],
                'diserahkan_oleh' => $header['diserahkan_oleh'],
                'diketahui_oleh' => $header['diketahui_oleh'],
                'diterima_oleh' => $header['diterima_oleh'],
                'productions' => $orderedProductions,
                'plu_by_row_id' => $pluByRowId,
                'last_weight_by_row_id' => $lastWeightByRowId,
                'import_rows_by_row_id' => $importRowsByRowId,
                'inventory_only_rows' => $inventoryOnlyRows,
            ];
        }

        return $groups;
    }

    /**
     * Tanggal faktur import tidak lebih baru daripada tanggal pengiriman SPK saat ini
     * (send_to_merch_date, atau tanggal faktur aktif terbaru jika kosong).
     *
     * @param  array<int, string>  $latestReceiptDates
     */
    private function isOlderThanCurrentDelivery(string $importDate, Production $production, array $latestReceiptDates): bool
    {
        $currentDelivery = $this->currentDeliveryDate($production, $latestReceiptDates);

        return $currentDelivery !== null && $importDate <= $currentDelivery;
    }

    /**
     * @param  array<int, string>  $latestReceiptDates
     */
    private function currentDeliveryDate(Production $production, array $latestReceiptDates): ?string
    {
        return $production->send_to_merch_date?->toDateString()
            ?? ($latestReceiptDates[(int) $production->row_id] ?? null);
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     */
    private function headersMatch(array $left, array $right): bool
    {
        foreach (['doc_no', 'tanggal', 'dari', 'untuk', 'diserahkan_oleh', 'diketahui_oleh', 'diterima_oleh'] as $field) {
            if (($left[$field] ?? null) !== ($right[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function groupKey(array $data): string
    {
        $docNo = trim((string) ($data['doc_no'] ?? ''));

        if ($docNo !== '') {
            return 'doc:'.$docNo;
        }

        return 'hdr:'.implode('|', [
            (string) $data['tanggal'],
            (string) $data['dari'],
            (string) $data['untuk'],
            (string) ($data['diserahkan_oleh'] ?? ''),
            (string) ($data['diketahui_oleh'] ?? ''),
            (string) ($data['diterima_oleh'] ?? ''),
        ]);
    }

    /**
     * @param  list<mixed>  $headerCells
     */
    private function assertHeaderRow(array $headerCells): void
    {
        $normalized = [];

        foreach (self::EXPECTED_HEADERS as $index => $expected) {
            $value = $this->cellString($headerCells[$index] ?? null);
            $normalized[] = $this->normalizeHeader($value);
        }

        if ($normalized !== self::EXPECTED_HEADERS) {
            throw ValidationException::withMessages([
                'file' => 'Format kolom tidak sesuai template. Unduh template terbaru lalu isi ulang file Excel.',
            ]);
        }
    }

    /**
     * @param  list<mixed>  $cells
     * @return list<string>
     */
    private function validateRowCells(array $cells, int $rowNumber): array
    {
        $mapped = $this->mapRow($cells);
        $messages = [];

        if ($mapped['tanggal'] === null) {
            $messages[] = 'Tanggal wajib diisi dengan format yang valid (contoh: 2026-11-20 atau 20-11-2026).';
        }

        if (! in_array($mapped['dari'], PrintFakturBarangJadiRequest::LOCATIONS, true)) {
            $messages[] = 'Dari harus Head Office, Workshop, atau Store.';
        }

        if (! in_array($mapped['untuk'], PrintFakturBarangJadiRequest::LOCATIONS, true)) {
            $messages[] = 'Untuk harus Head Office, Workshop, atau Store.';
        }

        if (
            in_array($mapped['dari'], PrintFakturBarangJadiRequest::LOCATIONS, true)
            && in_array($mapped['untuk'], PrintFakturBarangJadiRequest::LOCATIONS, true)
            && strcasecmp((string) $mapped['dari'], (string) $mapped['untuk']) === 0
        ) {
            $messages[] = 'Untuk tidak boleh sama dengan Dari.';
        }

        if ($mapped['spk_no'] === '') {
            $messages[] = 'No SPK wajib diisi.';
        }

        if (filled($mapped['plu']) && mb_strlen((string) $mapped['plu']) > 50) {
            $messages[] = 'PLU maksimal 50 karakter.';
        }

        if ($mapped['last_weight'] === null) {
            $weightRaw = $this->cellString($cells[6] ?? null);

            if ($weightRaw === '') {
                $messages[] = 'Berat Akhir Barang Jadi (Emas + Batu) wajib diisi.';
            } else {
                $messages[] = 'Berat Akhir Barang Jadi (Emas + Batu) harus berupa angka (maks. 2 desimal).';
            }
        }

        foreach (['diserahkan_oleh' => 'Diserahkan Oleh', 'diketahui_oleh' => 'Diketahui Oleh', 'diterima_oleh' => 'Diterima Oleh'] as $field => $label) {
            $value = $mapped[$field];

            if (! filled($value)) {
                continue;
            }

            if (! $this->isActiveEmployeeName((string) $value)) {
                $messages[] = "{$label} tidak dikenali sebagai karyawan aktif.";
            }
        }

        return $messages;
    }

    private function extendTimeLimit(): void
    {
        @set_time_limit(self::IMPORT_TIME_LIMIT_SECONDS);
    }

    private function isActiveEmployeeName(string $name): bool
    {
        if ($this->activeEmployeeNames === null) {
            $this->activeEmployeeNames = Employee::query()
                ->where('status', Employee::STATUS_ACTIVE)
                ->where('is_deleted', 0)
                ->pluck('nama_lengkap')
                ->mapWithKeys(fn (mixed $employeeName): array => [mb_strtolower(trim((string) $employeeName)) => true])
                ->all();
        }

        $name = trim($name);

        return mb_strlen($name) <= 150
            && isset($this->activeEmployeeNames[mb_strtolower($name)]);
    }

    /**
     * @param  list<mixed>  $cells
     * @return array{
     *     doc_no: string|null,
     *     tanggal: string|null,
     *     dari: string,
     *     untuk: string,
     *     spk_no: string,
     *     plu: string|null,
     *     last_weight: string|null,
     *     workflow: string,
     *     diserahkan_oleh: string|null,
     *     diketahui_oleh: string|null,
     *     diterima_oleh: string|null,
     * }
     */
    private function mapRow(array $cells): array
    {
        return [
            'doc_no' => $this->nullableCellString($cells[0] ?? null),
            'tanggal' => $this->parseDate($cells[1] ?? null),
            'dari' => $this->cellString($cells[2] ?? null),
            'untuk' => $this->cellString($cells[3] ?? null),
            'spk_no' => $this->cellString($cells[4] ?? null),
            'plu' => $this->nullableCellString($cells[5] ?? null),
            'last_weight' => $this->parseLastWeight($cells[6] ?? null),
            'workflow' => self::DEFAULT_IMPORT_WORKFLOW,
            'diserahkan_oleh' => $this->nullableCellString($cells[7] ?? null),
            'diketahui_oleh' => $this->nullableCellString($cells[8] ?? null),
            'diterima_oleh' => $this->nullableCellString($cells[9] ?? null),
        ];
    }

    private function parseLastWeight(mixed $value): ?string
    {
        $string = $this->cellString($value);

        if ($string === '') {
            return null;
        }

        $normalized = str_replace(',', '.', $string);

        $validator = Validator::make(
            ['last_weight' => $normalized],
            ['last_weight' => ['numeric', 'min:0', 'decimal:0,2']],
        );

        if ($validator->fails()) {
            return null;
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    /**
     * @param  list<mixed>  $cells
     */
    private function isBlankRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($this->cellString($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeHeader(?string $value): string
    {
        $normalized = mb_strtolower(trim((string) $value));
        $normalized = str_replace('  ', ' ', $normalized);
        $normalized = preg_replace('/\s*\(opsional\)\s*$/u', '', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_string($value)) {
            return trim($value);
        }

        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return trim((string) $value);
    }

    private function nullableCellString(mixed $value): ?string
    {
        $string = $this->cellString($value);

        return $string === '' ? null : $string;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return CarbonImmutable::instance(
                    ExcelDate::excelToDateTimeObject((float) $value),
                )->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $string = $this->cellString($value);

        if ($string === '') {
            return null;
        }

        $formats = ['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y', 'd-M-Y', 'd M Y'];

        foreach ($formats as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat($format, $string);

                if ($parsed !== false) {
                    return $parsed->format('Y-m-d');
                }
            } catch (\Throwable) {
                continue;
            }
        }

        try {
            return CarbonImmutable::parse($string)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
