<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DiamondDossierIndexExport implements FromQuery, WithHeadings, WithMapping, WithStyles, WithTitle
{
    public function __construct(
        private readonly DiamondDossierInventory $inventory,
        private readonly string $search,
        private readonly ?string $status,
        private readonly ?string $diamondType,
        private readonly ?int $shapeId,
        private readonly ?string $supplier,
        private readonly string $sort,
        private readonly string $direction,
        private readonly bool $duplicateCertificateOnly,
        private readonly ?string $entryDateFrom,
        private readonly ?string $entryDateTo,
        private readonly ?string $outDateFrom,
        private readonly ?string $outDateTo,
    ) {}

    public function title(): string
    {
        return 'Stok Batu Dossier';
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'ID',
            'Tipe',
            'Bentuk',
            'Warna',
            'CRT',
            'No. Sertifikat',
            'Supplier',
            'Tanggal masuk',
            'Tanggal keluar',
            'Status',
            'No. Pasang Batu',
            'No. SPK',
            'Dibuat oleh',
            'Diubah oleh',
        ];
    }

    public function query(): Builder
    {
        return $this->inventory->indexExportQuery(
            $this->search,
            $this->status,
            $this->diamondType,
            $this->shapeId,
            $this->supplier,
            $this->sort,
            $this->direction,
            $this->duplicateCertificateOnly,
            $this->entryDateFrom,
            $this->entryDateTo,
            $this->outDateFrom,
            $this->outDateTo,
        );
    }

    /**
     * @param  object  $row
     * @return list<int|string|null>
     */
    public function map(mixed $row): array
    {
        return $this->inventory->mapIndexExportRow($row);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F7F8F9'],
                ],
            ],
        ];
    }
}
