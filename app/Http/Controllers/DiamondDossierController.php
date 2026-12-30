<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkDestroyDiamondDossierRequest;
use App\Http\Requests\ImportDiamondDossierRequest;
use App\Http\Requests\StoreDiamondDossierRequest;
use App\Http\Requests\UpdateDiamondDossierRequest;
use App\Support\DiamondDossierImporter;
use App\Support\DiamondDossierImportTemplateExport;
use App\Support\DiamondDossierIndexExport;
use App\Support\DiamondDossierInventory;
use App\Support\DiamondDossierStockReportWorkbookExport;
use App\Support\SpkStoneAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DiamondDossierController extends Controller
{
    public function index(
        Request $request,
        DiamondDossierInventory $inventory,
    ): Response {
        $filters = $this->validatedIndexFilters($request, includePerPage: true);

        return Inertia::render('inventory/batu-dossier/index', [
            'diamonds' => $inventory->paginate(
                $filters['search'],
                $filters['status'],
                $filters['per_page'],
                $filters['diamond_type'],
                $filters['shape_id'],
                $filters['supplier'],
                $filters['sort'],
                $filters['direction'],
                $filters['duplicate_certificate'],
            ),
            'summary' => $inventory->summary(
                $filters['search'],
                $filters['status'],
                $filters['diamond_type'],
                $filters['shape_id'],
                $filters['supplier'],
                $filters['duplicate_certificate'],
            ),
            'statusSummaries' => $inventory->statusSummaries(
                $filters['search'],
                $filters['diamond_type'],
                $filters['shape_id'],
                $filters['supplier'],
                $filters['duplicate_certificate'],
            ),
            'duplicateCertificateAlert' => $inventory->duplicateCertificateAlert(),
            'filters' => [
                'search' => $filters['search'],
                'status' => $filters['status'],
                'per_page' => $filters['per_page'],
                'diamond_type' => $filters['diamond_type'],
                'shape_id' => $filters['shape_id'],
                'supplier' => $filters['supplier'],
                'sort' => $filters['sort'],
                'direction' => $filters['direction'],
                'duplicate_certificate' => $filters['duplicate_certificate'],
            ],
            'filterOptions' => [
                'sort' => DiamondDossierInventory::indexSortOptions(),
                'direction' => [
                    ['value' => 'asc', 'label' => 'A–Z / terkecil'],
                    ['value' => 'desc', 'label' => 'Z–A / terbesar'],
                ],
            ],
            'shapeOptions' => $inventory->shapeOptions(),
            'diamondTypeOptions' => DiamondDossierInventory::diamondTypeOptions(),
            'supplierOptions' => $inventory->supplierOptions(),
            'defaults' => [
                'diamondType' => 'Dossier',
                'entryDate' => now()->toDateString(),
            ],
            'lastUpdatedAt' => $inventory->lastInventoryModifiedAt(),
        ]);
    }

    public function stockReport(
        Request $request,
        DiamondDossierInventory $inventory,
    ): Response {
        $filters = Validator::make($request->only([
            'status',
            'diamond_type',
        ]), [
            'status' => ['nullable', Rule::in([
                DiamondDossierInventory::STATUS_AVAILABLE,
                DiamondDossierInventory::STATUS_RESERVED,
                DiamondDossierInventory::STATUS_USED,
            ])],
            'diamond_type' => ['nullable', Rule::in(DiamondDossierInventory::diamondTypes())],
        ])->validate();

        $status = filled($filters['status'] ?? null)
            ? (string) $filters['status']
            : null;
        $diamondType = filled($filters['diamond_type'] ?? null)
            ? (string) $filters['diamond_type']
            : null;

        $report = $inventory->matrixStockReport($status, $diamondType);

        return Inertia::render('inventory/batu-dossier/stock-report', [
            'sections' => $report['sections'],
            'grandTotals' => $report['grandTotals'],
            'unmapped' => $report['unmapped'],
            'filters' => [
                'status' => $status,
                'diamond_type' => $diamondType,
            ],
            'diamondTypeOptions' => DiamondDossierInventory::diamondTypeOptions(),
            'lastUpdatedAt' => $inventory->lastInventoryModifiedAt(),
        ]);
    }

    public function stockReportDiamonds(
        Request $request,
        DiamondDossierInventory $inventory,
    ): JsonResponse {
        $filters = Validator::make($request->query(), [
            'shape_id' => ['nullable', 'integer'],
            'crt_min' => ['nullable', 'numeric'],
            'crt_max' => ['nullable', 'numeric'],
            'status' => ['nullable', Rule::in([
                DiamondDossierInventory::STATUS_AVAILABLE,
                DiamondDossierInventory::STATUS_RESERVED,
                DiamondDossierInventory::STATUS_USED,
                DiamondDossierInventory::STATUS_ACTUAL_AVAILABLE,
            ])],
            'diamond_type' => ['nullable', Rule::in(DiamondDossierInventory::diamondTypes())],
        ])->validate();

        $status = filled($filters['status'] ?? null)
            ? (string) $filters['status']
            : null;
        $diamondType = filled($filters['diamond_type'] ?? null)
            ? (string) $filters['diamond_type']
            : null;

        $shapeId = filled($filters['shape_id'] ?? null)
            ? (int) $filters['shape_id']
            : null;
        $crtMin = filled($filters['crt_min'] ?? null)
            ? number_format((float) $filters['crt_min'], 3, '.', '')
            : null;
        $crtMax = filled($filters['crt_max'] ?? null)
            ? number_format((float) $filters['crt_max'], 3, '.', '')
            : null;

        return response()->json([
            'diamonds' => $inventory->listForMatrixCell(
                $shapeId,
                $crtMin,
                $crtMax,
                $status,
                $diamondType,
            ),
        ]);
    }

    public function indexExport(
        Request $request,
        DiamondDossierInventory $inventory,
    ): BinaryFileResponse {
        $filters = $this->validatedExportFilters($request);

        $fileNameParts = array_filter([
            'stok-batu-dossier',
            $filters['status'] !== null
                ? Str::slug($filters['status'])
                : null,
            $filters['diamond_type'] !== null
                ? Str::slug($filters['diamond_type'])
                : null,
            $filters['duplicate_certificate'] ? 'duplikat-sertifikat' : null,
            $filters['search'] !== ''
                ? Str::slug(Str::limit($filters['search'], 40, ''))
                : null,
            $filters['entry_date_from'] !== null && $filters['entry_date_to'] !== null
                ? "masuk-{$filters['entry_date_from']}_{$filters['entry_date_to']}"
                : ($filters['entry_date_from'] ?? $filters['entry_date_to']),
            $filters['out_date_from'] !== null && $filters['out_date_to'] !== null
                ? "keluar-{$filters['out_date_from']}_{$filters['out_date_to']}"
                : ($filters['out_date_from'] ?? $filters['out_date_to']),
        ]);

        return Excel::download(
            new DiamondDossierIndexExport(
                $inventory,
                $filters['search'],
                $filters['status'],
                $filters['diamond_type'],
                $filters['shape_id'],
                $filters['supplier'],
                $filters['sort'],
                $filters['direction'],
                $filters['duplicate_certificate'],
                $filters['entry_date_from'],
                $filters['entry_date_to'],
                $filters['out_date_from'],
                $filters['out_date_to'],
            ),
            implode('-', $fileNameParts).'.xlsx',
        );
    }

    public function stockReportExport(
        Request $request,
        DiamondDossierInventory $inventory,
    ): BinaryFileResponse {
        $filters = Validator::make($request->only([
            'status',
            'diamond_type',
        ]), [
            'status' => ['nullable', Rule::in([
                DiamondDossierInventory::STATUS_AVAILABLE,
                DiamondDossierInventory::STATUS_RESERVED,
                DiamondDossierInventory::STATUS_USED,
            ])],
            'diamond_type' => ['nullable', Rule::in(DiamondDossierInventory::diamondTypes())],
        ])->validate();

        $status = filled($filters['status'] ?? null)
            ? (string) $filters['status']
            : null;
        $diamondType = filled($filters['diamond_type'] ?? null)
            ? (string) $filters['diamond_type']
            : null;

        $report = $inventory->matrixStockReport($status, $diamondType);

        $shapeDiamonds = [];

        foreach ($report['sections'] as $section) {
            $shapeId = (int) $section['shapeId'];
            $shapeDiamonds[$shapeId] = $inventory->listForStockReportShapeExport(
                $status,
                $diamondType,
                $shapeId,
            );
        }

        return Excel::download(
            new DiamondDossierStockReportWorkbookExport($report, $shapeDiamonds),
            'laporan-stok-batu-dossier-'.now()->format('Y-m-d-His').'.xlsx',
        );
    }

    public function store(
        StoreDiamondDossierRequest $request,
        DiamondDossierInventory $inventory,
    ): RedirectResponse {
        $validated = $request->validated();
        $diamondId = $inventory->create($validated, $this->actorName($request));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Batu dossier berhasil ditambahkan.',
        ]);

        return back();
    }

    public function importTemplate(DiamondDossierInventory $inventory): BinaryFileResponse
    {
        $sampleShape = 'RD';

        if (Schema::connection('third')->hasTable('msshape')) {
            $shape = DB::connection('third')
                ->table('msshape')
                ->select(['name', 'code'])
                ->when(
                    Schema::connection('third')->hasColumn('msshape', 'is_deleted'),
                    fn ($query) => $query->where('is_deleted', 0),
                )
                ->orderBy('name')
                ->first();

            if ($shape !== null) {
                $code = trim((string) ($shape->code ?? ''));
                $name = trim((string) ($shape->name ?? ''));
                $sampleShape = $code !== '' ? $code : ($name !== '' ? $name : $sampleShape);
            }
        }

        return Excel::download(
            new DiamondDossierImportTemplateExport([
                [
                    now()->toDateString(),
                    $sampleShape,
                    '0.500',
                    'D',
                    '',
                    'RJ',
                ],
            ]),
            'template-import-batu-dossier.xlsx',
        );
    }

    public function import(
        ImportDiamondDossierRequest $request,
        DiamondDossierImporter $importer,
    ): RedirectResponse {
        $result = $importer->import(
            $request->file('file'),
            $this->actorName($request),
        );

        if ($result['imported'] > 0) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => $result['imported'] === 1
                    ? '1 batu dossier berhasil diimport.'
                    : "{$result['imported']} batu dossier berhasil diimport.",
            ]);
        }

        if ($result['errors'] !== []) {
            $preview = collect($result['errors'])
                ->take(3)
                ->map(function (array $error): string {
                    $messages = implode(' ', $error['messages']);

                    return "Baris {$error['row']}: {$messages}";
                })
                ->implode(' ');

            $remaining = count($result['errors']) - 3;
            $suffix = $remaining > 0 ? " (+{$remaining} baris lainnya)" : '';

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => "Import gagal. {$preview}{$suffix}",
            ]);
        }

        return back();
    }

    public function show(
        int $diamond,
        DiamondDossierInventory $inventory,
    ): Response {
        $detail = $inventory->find($diamond);

        abort_if($detail === null, 404);

        $canEdit = $inventory->editableBlockReason($diamond) === null;
        $allocationService = app(SpkStoneAllocationService::class);
        $canRevokeAllocation = $detail['status'] === DiamondDossierInventory::STATUS_RESERVED
            && $allocationService->tableAvailable()
            && $allocationService->diamondIsReserved($diamond);

        $deleteBlockReason = $inventory->deletableBlockReason($diamond);

        return Inertia::render('inventory/batu-dossier/show', [
            'diamond' => $detail,
            'canEdit' => $canEdit,
            'canDelete' => $deleteBlockReason === null,
            'deleteBlockReason' => $deleteBlockReason,
            'canRevokeAllocation' => $canRevokeAllocation,
            'shapeOptions' => $inventory->shapeOptions(),
            'diamondTypeOptions' => DiamondDossierInventory::diamondTypeOptions(),
            'form' => $canEdit ? $inventory->formPayload($diamond) : null,
        ]);
    }

    public function revokeAllocation(
        int $diamond,
        Request $request,
        SpkStoneAllocationService $allocations,
    ): RedirectResponse {
        $allocations->revokeDossierByDiamondId($diamond, $this->actorName($request));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Alokasi batu dossier ke SPK dibatalkan.',
        ]);

        return back();
    }

    public function update(
        UpdateDiamondDossierRequest $request,
        int $diamond,
        DiamondDossierInventory $inventory,
    ): RedirectResponse {
        $inventory->update($diamond, $request->validated(), $this->actorName($request));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Batu dossier berhasil diperbarui.',
        ]);

        return back();
    }

    public function destroyMany(
        BulkDestroyDiamondDossierRequest $request,
        DiamondDossierInventory $inventory,
    ): RedirectResponse {
        $deletedCount = $inventory->softDeleteMany(
            $request->diamondIds(),
            $this->actorName($request),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $deletedCount === 1
                ? '1 batu dossier berhasil dihapus.'
                : "{$deletedCount} batu dossier berhasil dihapus.",
        ]);

        return back();
    }

    public function destroy(
        Request $request,
        int $diamond,
        DiamondDossierInventory $inventory,
    ): RedirectResponse {
        $inventory->softDeleteMany([$diamond], $this->actorName($request));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Batu dossier berhasil dihapus.',
        ]);

        return to_route('inventory.diamond-dossiers.index');
    }

    /**
     * @return array{
     *     search: string,
     *     status: string|null,
     *     per_page: int,
     *     diamond_type: string|null,
     *     shape_id: int|null,
     *     supplier: string|null,
     *     sort: string,
     *     direction: string,
     *     duplicate_certificate: bool,
     *     entry_date_from: string|null,
     *     entry_date_to: string|null,
     *     out_date_from: string|null,
     *     out_date_to: string|null
     * }
     */
    private function validatedExportFilters(Request $request): array
    {
        $filters = $this->validatedIndexFilters($request, includePerPage: false);

        $dateFilters = Validator::make($request->only([
            'entry_date_from',
            'entry_date_to',
            'out_date_from',
            'out_date_to',
        ]), [
            'entry_date_from' => ['nullable', 'date_format:Y-m-d'],
            'entry_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:entry_date_from'],
            'out_date_from' => ['nullable', 'date_format:Y-m-d'],
            'out_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:out_date_from'],
        ])->validate();

        return [
            ...$filters,
            'entry_date_from' => filled($dateFilters['entry_date_from'] ?? null)
                ? (string) $dateFilters['entry_date_from']
                : null,
            'entry_date_to' => filled($dateFilters['entry_date_to'] ?? null)
                ? (string) $dateFilters['entry_date_to']
                : null,
            'out_date_from' => filled($dateFilters['out_date_from'] ?? null)
                ? (string) $dateFilters['out_date_from']
                : null,
            'out_date_to' => filled($dateFilters['out_date_to'] ?? null)
                ? (string) $dateFilters['out_date_to']
                : null,
        ];
    }

    /**
     * @return array{
     *     search: string,
     *     status: string|null,
     *     per_page: int,
     *     diamond_type: string|null,
     *     shape_id: int|null,
     *     supplier: string|null,
     *     sort: string,
     *     direction: string,
     *     duplicate_certificate: bool
     * }
     */
    private function validatedIndexFilters(Request $request, bool $includePerPage): array
    {
        $rules = [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([
                DiamondDossierInventory::STATUS_AVAILABLE,
                DiamondDossierInventory::STATUS_RESERVED,
                DiamondDossierInventory::STATUS_USED,
            ])],
            'diamond_type' => ['nullable', Rule::in(DiamondDossierInventory::diamondTypes())],
            'shape_id' => ['nullable', 'integer'],
            'supplier' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(DiamondDossierInventory::indexSorts())],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'duplicate_certificate' => ['nullable', 'boolean'],
        ];

        if ($includePerPage) {
            $rules['per_page'] = ['nullable', 'integer'];
        }

        $validated = Validator::make($request->only(array_keys($rules)), $rules)->validate();

        $perPage = (int) ($validated['per_page'] ?? 50);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 50;

        return [
            'search' => trim((string) ($validated['search'] ?? '')),
            'status' => filled($validated['status'] ?? null)
                ? (string) $validated['status']
                : null,
            'per_page' => $perPage,
            'diamond_type' => filled($validated['diamond_type'] ?? null)
                ? (string) $validated['diamond_type']
                : null,
            'shape_id' => filled($validated['shape_id'] ?? null)
                ? (int) $validated['shape_id']
                : null,
            'supplier' => filled($validated['supplier'] ?? null)
                ? trim((string) $validated['supplier'])
                : null,
            'sort' => DiamondDossierInventory::resolveIndexSort(
                (string) ($validated['sort'] ?? 'entry_date'),
            ),
            'direction' => DiamondDossierInventory::resolveIndexDirection(
                (string) ($validated['direction'] ?? 'desc'),
            ),
            'duplicate_certificate' => $request->boolean('duplicate_certificate'),
        ];
    }

    private function actorName(Request $request): string
    {
        return $request->user()?->name ?? 'system';
    }
}
