<?php

namespace App\Support;

use App\Models\DiamondCrtMatrix;
use App\Models\MsShape;
use Database\Seeders\DiamondCrtMatrixSeeder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class DiamondCrtMatrixCatalog
{
    /**
     * Semua shape aktif yang menerima range CRT dossier (urutan seeder, lalu nama).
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

    public function referenceShapeId(): ?int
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

        return MsShape::query()
            ->notDeleted()
            ->orderBy('name')
            ->value('row_id');
    }

    /**
     * Range CRT referensi (sama untuk semua shape).
     *
     * @return EloquentCollection<int, DiamondCrtMatrix>
     */
    public function canonicalRanges(): EloquentCollection
    {
        $referenceShapeId = $this->referenceShapeId();

        if ($referenceShapeId === null) {
            return new EloquentCollection;
        }

        return DiamondCrtMatrix::query()
            ->where('shape_id', $referenceShapeId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return EloquentCollection<int, DiamondCrtMatrix>
     */
    public function rangesForShape(int $shapeId, ?EloquentCollection $shapeRanges = null): EloquentCollection
    {
        if ($shapeRanges !== null && $shapeRanges->isNotEmpty()) {
            return $shapeRanges;
        }

        return $this->canonicalRanges();
    }
}
