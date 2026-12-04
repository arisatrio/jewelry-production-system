<?php

namespace App\Support;

use App\Models\DiamondCrtMatrix;
use Illuminate\Support\Facades\DB;

class DiamondCrtMatrixSettings
{
    public function __construct(
        private readonly DiamondCrtMatrixCatalog $catalog,
    ) {}

    /**
     * Range CRT dossier (sama untuk semua shape).
     *
     * @return list<array{crtMin: string, crtMax: string}>
     */
    public function rows(): array
    {
        return array_values($this->catalog->canonicalRanges()
            ->map(fn (DiamondCrtMatrix $range): array => [
                'crtMin' => $range->crt_min,
                'crtMax' => $range->crt_max,
            ])
            ->all());
    }

    /**
     * @return array{by: string|null, at: string}|null
     */
    public function lastUpdate(): ?array
    {
        $latest = DiamondCrtMatrix::query()->latest('updated_at')->first();

        if ($latest?->updated_at === null) {
            return null;
        }

        return [
            'by' => $latest->updated_by,
            'at' => $latest->updated_at->format('d/m/Y H:i'),
        ];
    }

    /**
     * Ganti seluruh matrix: range yang sama diterapkan ke semua shape aktif.
     *
     * @param  list<array{crt_min: float|string, crt_max: float|string}>  $rows
     */
    public function sync(array $rows, string $actor): void
    {
        $shapeIds = $this->catalog->shapeIdsForMatrix();
        $now = now();
        $sortOrder = 0;
        $records = [];

        foreach ($shapeIds as $shapeId) {
            foreach ($rows as $row) {
                $records[] = [
                    'shape_id' => $shapeId,
                    'crt_min' => number_format((float) $row['crt_min'], 3, '.', ''),
                    'crt_max' => number_format((float) $row['crt_max'], 3, '.', ''),
                    'sort_order' => ++$sortOrder,
                    'updated_by' => $actor,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::connection('third')->transaction(function () use ($records): void {
            DiamondCrtMatrix::query()->delete();

            foreach (array_chunk($records, 500) as $chunk) {
                DiamondCrtMatrix::query()->insert($chunk);
            }
        });
    }
}
