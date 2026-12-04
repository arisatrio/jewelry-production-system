<?php

namespace App\Support;

use App\Models\DiamondCrtMatrix;
use App\Models\MsShape;
use Database\Seeders\DiamondCrtMatrixSeeder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class DiamondCrtMatrixCatalog
{
    private const TOLERANCE = 0.0005;

    /**
     * Semua shape aktif (untuk menyalin range ke laporan stok per bentuk).
     *
     * @return list<int>
     */
    public function shapeIdsForMatrix(): array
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

        $remaining = MsShape::query()
            ->notDeleted()
            ->whereNotIn('row_id', $ordered)
            ->orderBy('name')
            ->pluck('row_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return array_values(array_merge($ordered, $remaining));
    }

    /**
     * Daftar range CRT dossier (unik, tidak tergantung shape).
     *
     * @return EloquentCollection<int, DiamondCrtMatrix>
     */
    public function crtRanges(): EloquentCollection
    {
        /** @var array<string, true> $seen */
        $seen = [];
        $ranges = new EloquentCollection;

        foreach (DiamondCrtMatrix::query()->orderBy('sort_order')->orderBy('id')->get() as $row) {
            $key = (string) $row->crt_min.'|'.(string) $row->crt_max;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $ranges->push($row);
        }

        if ($ranges->isNotEmpty()) {
            return $ranges;
        }

        foreach (DiamondCrtMatrixSeeder::CRT_RANGES as [$crtMin, $crtMax]) {
            $ranges->push(new DiamondCrtMatrix([
                'crt_min' => $crtMin,
                'crt_max' => $crtMax,
            ]));
        }

        return $ranges;
    }

    /**
     * @deprecated Use crtRanges()
     *
     * @return EloquentCollection<int, DiamondCrtMatrix>
     */
    public function canonicalRanges(): EloquentCollection
    {
        return $this->crtRanges();
    }

    public function matchingRange(float $caratPerPcs): ?DiamondCrtMatrix
    {
        foreach ($this->crtRanges() as $range) {
            if ($this->caratWithinRange($caratPerPcs, (string) $range->crt_min, (string) $range->crt_max)) {
                return $range;
            }
        }

        return null;
    }

    private function caratWithinRange(float $carat, string $crtMin, string $crtMax): bool
    {
        return $carat >= (float) $crtMin - self::TOLERANCE
            && $carat <= (float) $crtMax + self::TOLERANCE;
    }
}
