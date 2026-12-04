<?php

namespace App\Support;

use App\Models\DiamondCrtMatrix;
use App\Models\MsShape;
use Database\Seeders\DiamondCrtMatrixSeeder;
use Illuminate\Support\Facades\DB;

class DiamondCrtMatrixSettings
{
    /**
     * Range CRT dossier (sama untuk semua shape).
     *
     * @return list<array{crtMin: string, crtMax: string}>
     */
    public function rows(): array
    {
        $referenceShapeId = $this->referenceShapeId();

        if ($referenceShapeId === null) {
            return [];
        }

        return array_values(DiamondCrtMatrix::query()
            ->where('shape_id', $referenceShapeId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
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
        $shapeIds = $this->shapeIdsForMatrix();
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

    /**
     * @return list<int>
     */
    private function shapeIdsForMatrix(): array
    {
        $shapesByCode = MsShape::query()
            ->notDeleted()
            ->whereIn('code', DiamondCrtMatrixSeeder::SHAPE_CODES)
            ->get(['row_id', 'code'])
            ->keyBy('code');

        $ordered = [];

        foreach (DiamondCrtMatrixSeeder::SHAPE_CODES as $code) {
            $shape = $shapesByCode->get($code);

            if ($shape !== null) {
                $ordered[] = (int) $shape->row_id;
            }
        }

        return $ordered;
    }

    private function referenceShapeId(): ?int
    {
        foreach (DiamondCrtMatrixSeeder::SHAPE_CODES as $code) {
            $shapeId = MsShape::query()
                ->notDeleted()
                ->where('code', $code)
                ->value('row_id');

            if ($shapeId !== null) {
                return (int) $shapeId;
            }
        }

        return null;
    }
}
