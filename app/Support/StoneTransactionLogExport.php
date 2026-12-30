<?php

namespace App\Support;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StoneTransactionLogExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles
{
    /**
     * @param  list<array{
     *     createdDate: string|null,
     *     category: string,
     *     transactionType: string,
     *     stone: string,
     *     signedPcs: string,
     *     crt: string|null,
     *     documentNo: string|null,
     *     productionNo: string|null,
     *     notes: string|null,
     *     createdBy: string|null
     * }>  $rows
     */
    public function __construct(
        private readonly array $rows,
    ) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Tanggal',
            'Jenis',
            'Batu',
            'Tipe transaksi',
            'Pcs',
            'CRT',
            'No. Pasang Batu',
            'No. SPK',
            'Deskripsi',
            'Oleh',
        ];
    }

    /**
     * @return list<list<string|null>>
     */
    public function array(): array
    {
        return array_map(
            fn (array $row): array => [
                ExportSpreadsheetDate::formatDateOnly($row['createdDate']),
                $row['category'],
                $row['stone'],
                $row['transactionType'],
                $row['signedPcs'],
                $row['crt'],
                $row['documentNo'],
                $row['productionNo'],
                $row['notes'],
                $row['createdBy'],
            ],
            $this->rows,
        );
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E8F4EA'],
                ],
            ],
        ];
    }
}
