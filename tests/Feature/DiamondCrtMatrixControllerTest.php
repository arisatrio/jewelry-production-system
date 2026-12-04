<?php

use App\Models\DiamondCrtMatrix;
use App\Models\MsShape;
use Database\Seeders\DiamondCrtMatrixSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach (['msshape', 'diamond_crt_matrix'] as $table) {
        if (! Schema::connection('third')->hasTable($table)) {
            $this->markTestSkipped("Table {$table} is not available.");
        }
    }

    DB::connection('third')->beginTransaction();
});

afterEach(function () {
    $connection = DB::connection('third');

    if ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }
});

function crtMatrixShapeCount(): int
{
    return (int) MsShape::query()
        ->notDeleted()
        ->whereIn('code', DiamondCrtMatrixSeeder::SHAPE_CODES)
        ->count();
}

test('matrix crt dossier edit page lists unique crt ranges', function () {
    DiamondCrtMatrix::query()->delete();
    $this->seed(DiamondCrtMatrixSeeder::class);

    $this->get(route('master-data.diamond-crt-matrix.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('master-data/diamond-crt-matrix/edit')
            ->has('rows', count(DiamondCrtMatrixSeeder::CRT_RANGES))
            ->where('rows.0.crtMin', '0.180')
            ->where('rows.0.crtMax', '0.180')
            ->has('lastUpdate')
        );
});

test('matrix crt dossier save applies same ranges to every shape', function () {
    DiamondCrtMatrix::query()->delete();
    $this->seed(DiamondCrtMatrixSeeder::class);

    $shapeCount = crtMatrixShapeCount();

    $this->put(route('master-data.diamond-crt-matrix.update'), [
        'rows' => [
            ['crt_min' => '0.5', 'crt_max' => '0.99'],
            ['crt_min' => '0.2', 'crt_max' => '0.299'],
        ],
    ])
        ->assertRedirect(route('master-data.diamond-crt-matrix.edit'));

    expect(DiamondCrtMatrix::query()->count())->toBe($shapeCount * 2);

    $shapeIds = DiamondCrtMatrix::query()->distinct()->pluck('shape_id')->sort()->values()->all();

    expect($shapeIds)->toHaveCount($shapeCount);

    foreach ($shapeIds as $shapeId) {
        $ranges = DiamondCrtMatrix::query()
            ->where('shape_id', $shapeId)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (DiamondCrtMatrix $range): array => [$range->crt_min, $range->crt_max])
            ->all();

        expect($ranges)->toBe([
            ['0.500', '0.990'],
            ['0.200', '0.299'],
        ]);
    }
});

test('matrix crt dossier rejects crt max below crt min', function () {
    $this->from(route('master-data.diamond-crt-matrix.edit'))
        ->put(route('master-data.diamond-crt-matrix.update'), [
            'rows' => [
                ['crt_min' => '0.5', 'crt_max' => '0.4'],
            ],
        ])
        ->assertRedirect(route('master-data.diamond-crt-matrix.edit'))
        ->assertSessionHasErrors('rows.0.crt_max');
});

test('matrix crt dossier rejects overlapping ranges', function () {
    $this->from(route('master-data.diamond-crt-matrix.edit'))
        ->put(route('master-data.diamond-crt-matrix.update'), [
            'rows' => [
                ['crt_min' => '0.2', 'crt_max' => '0.3'],
                ['crt_min' => '0.3', 'crt_max' => '0.4'],
            ],
        ])
        ->assertRedirect(route('master-data.diamond-crt-matrix.edit'))
        ->assertSessionHasErrors('rows.1.crt_min');
});

test('matrix crt dossier rejects empty payload', function () {
    $this->from(route('master-data.diamond-crt-matrix.edit'))
        ->put(route('master-data.diamond-crt-matrix.update'), ['rows' => []])
        ->assertSessionHasErrors('rows');
});
