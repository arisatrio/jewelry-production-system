<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStoneTransactionRequest;
use App\Support\StoneLedger;
use App\Support\StoneTransactionLogExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StoneTransactionController extends Controller
{
    public function index(Request $request, StoneLedger $ledger): Response
    {
        $filters = $this->validatedFilters($request, includePerPage: true);
        $activePeriod = $ledger->activePeriod();

        return Inertia::render('inventory/transaksi-batu/index', [
            'transactions' => $activePeriod === null
                ? $this->emptyPaginator($filters['per_page'])
                : $ledger->paginate(
                    $activePeriod['id'],
                    $filters['search'],
                    $filters['date_from'],
                    $filters['date_to'],
                    $filters['event_type'],
                    $filters['per_page'],
                    $filters['sort'],
                    $filters['direction'],
                ),
            'total' => $activePeriod === null
                ? '0'
                : $ledger->total(
                    $activePeriod['id'],
                    $filters['search'],
                    $filters['date_from'],
                    $filters['date_to'],
                    $filters['event_type'],
                ),
            'activePeriod' => $activePeriod,
            'stoneOptions' => $ledger->stoneOptions($activePeriod['id'] ?? null),
            'filters' => [
                'search' => $filters['search'],
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
                'event_type' => $filters['event_type'],
                'per_page' => $filters['per_page'],
                'sort' => $filters['sort'],
                'direction' => $filters['direction'],
            ],
            'filterOptions' => [
                'sort' => StoneLedger::transactionSortOptions(),
                'direction' => StoneLedger::directionSortOptions(),
            ],
        ]);
    }

    public function export(Request $request, StoneLedger $ledger): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request, includePerPage: false);
        $activePeriod = $ledger->activePeriod();

        $rows = $activePeriod === null
            ? []
            : $ledger->exportRows(
                $activePeriod['id'],
                $filters['search'],
                $filters['date_from'],
                $filters['date_to'],
                $filters['event_type'],
                $filters['sort'],
                $filters['direction'],
            );

        $fileNameParts = array_filter([
            'log-transaksi-batu-mikro',
            $filters['event_type'] !== null
                ? Str::slug(match ($filters['event_type']) {
                    StoneLedger::TRANSACTION_EVENT_ENTRY => 'penambahan',
                    StoneLedger::TRANSACTION_EVENT_OUT => 'pemakaian',
                    default => $filters['event_type'],
                })
                : null,
            $filters['date_from'] !== null && $filters['date_to'] !== null
                ? "{$filters['date_from']}_{$filters['date_to']}"
                : ($filters['date_from'] ?? $filters['date_to']),
            $filters['search'] !== ''
                ? Str::slug(Str::limit($filters['search'], 40, ''))
                : null,
        ]);

        return Excel::download(
            new StoneTransactionLogExport($rows),
            implode('-', $fileNameParts).'.xlsx',
        );
    }

    public function store(
        StoreStoneTransactionRequest $request,
        StoneLedger $ledger,
    ): RedirectResponse {
        $activePeriod = $ledger->activePeriod();

        if ($activePeriod === null) {
            throw ValidationException::withMessages([
                'period' => 'Periode batu aktif tidak tersedia.',
            ]);
        }

        $validated = $request->validated();

        $ledger->store(
            $activePeriod['id'],
            (string) $validated['transaction_kind'],
            (int) $validated['stone_id'],
            (string) $validated['pcs'],
            (string) $validated['crt'],
            filled($validated['notes'] ?? null) ? (string) $validated['notes'] : null,
            $request->user()?->name ?? 'system',
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $validated['transaction_kind'] === 'addition'
                ? 'Penambahan batu berhasil disimpan.'
                : 'Pengurangan batu berhasil disimpan.',
        ]);

        return back();
    }

    /**
     * @return array{
     *     search: string,
     *     date_from: string|null,
     *     date_to: string|null,
     *     event_type: string|null,
     *     per_page: int,
     *     sort: string,
     *     direction: string
     * }
     */
    private function validatedFilters(Request $request, bool $includePerPage): array
    {
        $rules = [
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'event_type' => ['nullable', Rule::in([
                StoneLedger::TRANSACTION_EVENT_ENTRY,
                StoneLedger::TRANSACTION_EVENT_OUT,
            ])],
            'sort' => ['nullable', Rule::in(StoneLedger::transactionSorts())],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];

        if ($includePerPage) {
            $rules['per_page'] = ['nullable', 'integer'];
        }

        $filters = Validator::make($request->only(array_keys($rules)), $rules)->validate();

        $perPage = (int) ($filters['per_page'] ?? 50);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 50;

        return [
            'search' => trim((string) ($filters['search'] ?? '')),
            'date_from' => filled($filters['date_from'] ?? null)
                ? (string) $filters['date_from']
                : null,
            'date_to' => filled($filters['date_to'] ?? null)
                ? (string) $filters['date_to']
                : null,
            'event_type' => filled($filters['event_type'] ?? null)
                ? (string) $filters['event_type']
                : null,
            'per_page' => $perPage,
            'sort' => StoneLedger::resolveSort(
                (string) ($filters['sort'] ?? StoneLedger::DEFAULT_TRANSACTION_SORT),
                StoneLedger::transactionSorts(),
                StoneLedger::DEFAULT_TRANSACTION_SORT,
            ),
            'direction' => StoneLedger::resolveDirection(
                (string) ($filters['direction'] ?? StoneLedger::DEFAULT_TRANSACTION_DIRECTION),
            ),
        ];
    }

    /**
     * @return array{
     *     data: array<int, mixed>,
     *     current_page: int,
     *     last_page: int,
     *     per_page: int,
     *     total: int
     * }
     */
    private function emptyPaginator(int $perPage): array
    {
        return [
            'data' => [],
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $perPage,
            'total' => 0,
        ];
    }
}
