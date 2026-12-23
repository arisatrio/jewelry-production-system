<?php

namespace App\Support;

use App\Repositories\SecondConnectionSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class RequestOrderRepository
{
    /** @var list<string> */
    private const EXCLUDED_SELECTOR_TYPE_ORDERS = ['REPARASI'];

    private SecondConnectionSchema $secondSchema;

    public function __construct(?SecondConnectionSchema $schema = null)
    {
        $this->secondSchema = $schema ?? app(SecondConnectionSchema::class);
    }

    /**
     * Search request orders for the SPK create selector.
     *
     * Uses the same joins as legacy vw_request_orderlist because the view
     * may be unavailable when the MySQL definer account is missing.
     *
     * @return Collection<int, array{rowId: int, docNo: string, customer: string, item: string, sales: string, refSku: string|null, skuCode: string|null, paymentStatusLabel: string|null, displayLabel: string, transDate: string|null, estimatedDate: string|null, notes: string|null, skuId: int|null, categoryPrefixId: int|null, typeSkuLabel: string|null, itemDescription: string|null, skuAssigned: bool}>
     */
    public function search(string $search = '', int $limit = 25): Collection
    {
        $limit = max(1, min($limit, 50));

        $query = $this->baseQuery()
            ->where(function (Builder $builder): void {
                $builder->whereNull('ro.type_order')
                    ->orWhereNotIn('ro.type_order', self::EXCLUDED_SELECTOR_TYPE_ORDERS);
            })
            ->orderByDesc('ro.row_id')
            ->limit($limit);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('ro.doc_no', 'like', $like)
                    ->orWhere('c.name', 'like', $like)
                    ->orWhere('i.name', 'like', $like)
                    ->orWhere('ro.ref_sku', 'like', $like)
                    ->orWhere('ro.nama_item', 'like', $like);
            });
        }

        return $query->get()->map(fn (stdClass $row): array => $this->toSelectorItem($row));
    }

    /**
     * Find a single request order by document number.
     *
     * @return array{rowId: int, docNo: string, customer: string|null, item: string|null, sales: string|null, itemId: int|null, refSku: string|null, paymentStatusLabel: string|null, displayLabel: string, transDate: string|null, estimatedDate: string|null, notes: string|null, skuId: int|null, categoryPrefixId: int|null}|null
     */
    public function findByDocNo(string $docNo): ?array
    {
        $row = $this->baseQuery()
            ->where('ro.doc_no', $docNo)
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'rowId' => (int) $row->row_id,
            'docNo' => (string) $row->doc_no,
            'customer' => filled($row->customer_name) ? (string) $row->customer_name : null,
            'item' => filled($row->item_name) ? (string) $row->item_name : null,
            'sales' => filled($row->sales_name) ? (string) $row->sales_name : null,
            'itemId' => $row->item_id !== null ? (int) $row->item_id : null,
            'refSku' => filled($row->ref_sku) ? (string) $row->ref_sku : null,
            'paymentStatusLabel' => $this->paymentStatusLabel($row->is_fully_paid),
            'displayLabel' => $this->pesananDisplayLabel(
                (string) $row->doc_no,
                filled($row->customer_name) ? (string) $row->customer_name : '-',
                $row->is_fully_paid,
            ),
            'transDate' => $this->orderDate($row->trans_date ?? null),
            'estimatedDate' => $this->orderDate($row->estimated_date ?? null),
            'notes' => filled($row->notes ?? null) ? (string) $row->notes : null,
            ...$this->selectorSkuFields($row),
        ];
    }

    public function catatanForSpkFromRequestOrder(?string $notes): ?string
    {
        $notes = trim((string) $notes);

        if ($notes === '') {
            return null;
        }

        return mb_substr('Catatan Request Order: '.$notes, 0, 4000);
    }

    /**
     * @param  list<string>  $docNos
     * @return array<string, stdClass>
     */
    public function rowsByDocNos(array $docNos): array
    {
        $docNos = collect($docNos)
            ->map(fn (mixed $docNo): string => trim((string) $docNo))
            ->filter(fn (string $docNo): bool => $docNo !== '')
            ->unique()
            ->values()
            ->all();

        if ($docNos === []) {
            return [];
        }

        return $this->baseQuery()
            ->whereIn('ro.doc_no', $docNos)
            ->get()
            ->keyBy(fn (stdClass $row): string => (string) $row->doc_no)
            ->all();
    }

    public function displayLabelByDocNo(string $docNo, ?string $customerName = null): string
    {
        if ($docNo === '') {
            return '-';
        }

        $row = $this->rowsByDocNos([$docNo])[$docNo] ?? null;

        if ($row === null) {
            $customer = filled($customerName) ? (string) $customerName : '-';

            return $this->pesananDisplayLabel($docNo, $customer);
        }

        $customer = $customerName ?? (filled($row->customer_name) ? (string) $row->customer_name : '-');

        return $this->pesananDisplayLabel(
            (string) $row->doc_no,
            $customer,
            $row->is_fully_paid,
        );
    }

    /**
     * Label tipe pesanan untuk tampilan (CUSTOM → Custom, DP STOCK → DP Stock, dll).
     */
    public function typeOrderLabel(mixed $typeOrder): ?string
    {
        $typeOrder = trim((string) $typeOrder);

        if ($typeOrder === '') {
            return null;
        }

        return match (strtoupper($typeOrder)) {
            'CUSTOM' => 'Custom',
            'STOCK' => 'Stock',
            'DP STOCK' => 'DP Stock',
            'DP PO' => 'DP PO',
            'REPARASI' => 'Reparasi',
            default => $typeOrder,
        };
    }

    public function paymentStatusLabel(mixed $isFullyPaid): ?string
    {
        if ($isFullyPaid === null) {
            return null;
        }

        return (int) $isFullyPaid === 1 ? 'Lunas' : 'Belum Lunas';
    }

    public function pesananHeading(?string $salesName): string
    {
        $name = trim((string) $salesName);

        if ($name === '' || in_array($name, ['-', '—'], true)) {
            return 'Pesanan';
        }

        return "Pesanan (Sales: {$name})";
    }

    public function pesananDisplayLabel(
        string $docNo,
        string $customerName = '-',
        mixed $isFullyPaid = null,
    ): string {
        $customer = trim($customerName) !== '' ? trim($customerName) : '-';
        $label = "{$docNo} ({$customer})";
        $paymentStatus = $this->paymentStatusLabel($isFullyPaid);

        if ($paymentStatus !== null) {
            $label .= " ({$paymentStatus})";
        }

        return $label;
    }

    public function existsByDocNo(string $docNo): bool
    {
        return $this->findByDocNo($docNo) !== null;
    }

    /**
     * Resolve request order transaction date (tanggal pesanan dibuat).
     */
    public function transDateByDocNo(string $docNo): ?string
    {
        if ($docNo === '') {
            return null;
        }

        $value = DB::connection('second')
            ->table('request_order')
            ->where('doc_no', $docNo)
            ->where('is_deleted', 0)
            ->value('trans_date');

        return filled($value) ? (string) $value : null;
    }

    /**
     * Request order transaction date as Y-m-d for SPK Tanggal Permintaan.
     */
    public function orderDateByDocNo(string $docNo): ?string
    {
        return $this->orderDate($this->transDateByDocNo($docNo));
    }

    /**
     * Request order estimated date as Y-m-d for SPK Tanggal Target Selesai.
     */
    public function estimatedDateByDocNo(string $docNo): ?string
    {
        if ($docNo === '') {
            return null;
        }

        $value = DB::connection('second')
            ->table('request_order')
            ->where('doc_no', $docNo)
            ->where('is_deleted', 0)
            ->value('estimated_date');

        return $this->orderDate($value);
    }

    /**
     * Resolve request order context for SPK priority display.
     *
     * @return array{typeOrder: string, isFullyPaid: bool|null}|null
     */
    public function priorityContextByDocNo(string $docNo): ?array
    {
        if ($docNo === '') {
            return null;
        }

        $row = DB::connection('second')
            ->table('request_order')
            ->where('doc_no', $docNo)
            ->where('is_deleted', 0)
            ->first(['type_order', 'is_fully_paid']);

        if ($row === null) {
            return null;
        }

        $isFullyPaid = $row->is_fully_paid;

        if ($isFullyPaid === null) {
            return [
                'typeOrder' => (string) ($row->type_order ?? ''),
                'isFullyPaid' => null,
            ];
        }

        return [
            'typeOrder' => (string) ($row->type_order ?? ''),
            'isFullyPaid' => (int) $isFullyPaid === 1,
        ];
    }

    /**
     * Mark request order as ON GOING after SPK final approval.
     */
    public function markOngoing(string $docNo): bool
    {
        if ($docNo === '') {
            return false;
        }

        return DB::connection('second')
            ->table('request_order')
            ->where('doc_no', $docNo)
            ->where('is_deleted', 0)
            ->update(['status' => 'ON GOING']) > 0;
    }

    /**
     * @return Builder
     */
    private function baseQuery()
    {
        $query = DB::connection('second')
            ->table('request_order as ro')
            ->leftJoin('customer as c', 'c.row_id', '=', 'ro.customer_id')
            ->leftJoin('item as i', 'i.row_id', '=', 'ro.item_id')
            ->leftJoin('sysuser as su', 'su.row_id', '=', 'ro.sales_id')
            ->where('ro.is_deleted', 0);

        $select = [
            'ro.row_id',
            'ro.doc_no',
            'ro.item_id',
            'ro.ref_sku',
            'ro.is_fully_paid',
            'ro.trans_date',
            'ro.estimated_date',
            'ro.type_order',
            'ro.notes',
            'ro.name',
            'c.name as customer_name',
            'su.name as sales_name',
            DB::raw('COALESCE(i.name, ro.nama_item) as item_name'),
        ];

        if ($this->secondSchema->hasColumn('request_order', 'sku_id')) {
            $query->leftJoin('sku_master as sm', 'sm.id', '=', 'ro.sku_id');
            $query->leftJoin('sku_prefix_categories as spc', 'spc.id', '=', 'sm.category_prefix_id');
            $select[] = 'ro.sku_id';
            $select[] = 'sm.category_prefix_id as sku_category_prefix_id';
            $select[] = 'sm.sku_code as sku_code';
            $select[] = 'spc.prefix as category_prefix';
        }

        return $query->select($select);
    }

    /**
     * @return array{skuId: int|null, categoryPrefixId: int|null}
     */
    private function selectorSkuFields(stdClass $row): array
    {
        $skuId = isset($row->sku_id) ? (int) $row->sku_id : 0;
        $categoryPrefixId = isset($row->sku_category_prefix_id)
            ? (int) $row->sku_category_prefix_id
            : 0;

        return [
            'skuId' => $skuId > 0 ? $skuId : null,
            'categoryPrefixId' => $categoryPrefixId > 0 ? $categoryPrefixId : null,
        ];
    }

    private function selectorSkuCode(stdClass $row): ?string
    {
        if (filled($row->sku_code ?? null)) {
            return trim((string) $row->sku_code);
        }

        if (filled($row->ref_sku ?? null)) {
            return trim((string) $row->ref_sku);
        }

        return null;
    }

    /**
     * @return array{typeSkuLabel: string|null, itemDescription: string|null, skuAssigned: bool}
     */
    private function selectorItemPresentation(stdClass $row): array
    {
        $skuId = isset($row->sku_id) ? (int) $row->sku_id : 0;
        $skuAssigned = $skuId > 0;

        $typeSkuLabel = null;

        if ($skuAssigned) {
            $typeCode = trim((string) ($row->category_prefix ?? ''));
            $skuCode = trim((string) ($row->sku_code ?? ''));

            if ($skuCode === '' && filled($row->ref_sku ?? null)) {
                $skuCode = trim((string) $row->ref_sku);
            }

            $parts = array_values(array_filter(
                [$typeCode, $skuCode],
                fn (string $part): bool => $part !== '',
            ));

            $typeSkuLabel = $parts !== [] ? implode(' | ', $parts) : null;
        }

        $itemDescription = null;
        $customName = trim((string) ($row->name ?? ''));

        if ($customName !== '') {
            $itemDescription = $customName;
        } else {
            $itemName = trim((string) ($row->item_name ?? ''));

            if ($itemName !== '') {
                $itemDescription = $itemName;
            }
        }

        return [
            'typeSkuLabel' => $typeSkuLabel,
            'itemDescription' => $itemDescription,
            'skuAssigned' => $skuAssigned,
        ];
    }

    /**
     * @return array{rowId: int, docNo: string, customer: string, item: string, sales: string, refSku: string|null, skuCode: string|null, paymentStatusLabel: string|null, displayLabel: string, transDate: string|null, estimatedDate: string|null, notes: string|null, skuId: int|null, categoryPrefixId: int|null, typeSkuLabel: string|null, itemDescription: string|null, skuAssigned: bool}
     */
    private function toSelectorItem(stdClass $row): array
    {
        return [
            'rowId' => (int) $row->row_id,
            'docNo' => (string) $row->doc_no,
            'customer' => filled($row->customer_name) ? (string) $row->customer_name : '—',
            'item' => filled($row->name ?? null) ? trim((string) $row->name) : '—',
            'sales' => filled($row->sales_name) ? (string) $row->sales_name : '—',
            'refSku' => filled($row->ref_sku) ? (string) $row->ref_sku : null,
            'skuCode' => $this->selectorSkuCode($row),
            'paymentStatusLabel' => $this->paymentStatusLabel($row->is_fully_paid),
            'displayLabel' => $this->pesananDisplayLabel(
                (string) $row->doc_no,
                filled($row->customer_name) ? (string) $row->customer_name : '—',
                $row->is_fully_paid,
            ),
            'transDate' => $this->orderDate($row->trans_date ?? null),
            'estimatedDate' => $this->orderDate($row->estimated_date ?? null),
            'notes' => filled($row->notes ?? null) ? (string) $row->notes : null,
            ...$this->selectorSkuFields($row),
            ...$this->selectorItemPresentation($row),
        ];
    }

    private function orderDate(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
