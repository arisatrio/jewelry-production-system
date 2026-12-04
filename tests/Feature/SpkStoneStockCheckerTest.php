<?php

use App\Models\DiamondCrtMatrix;
use App\Models\MsShape;
use App\Models\MsStone;
use App\Models\SpkStone;
use App\Support\SpkStoneStockChecker;
use App\Support\StoneLedger;
use Database\Seeders\DiamondCrtMatrixSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    foreach (['msshape', 'msstone', 'trstone', 'trdiamond', 'diamond_crt_matrix'] as $table) {
        if (! Schema::connection('third')->hasTable($table)) {
            $this->markTestSkipped("Table {$table} is not available.");
        }
    }

    DB::connection('third')->beginTransaction();
    $this->seed(DiamondCrtMatrixSeeder::class);
});

afterEach(function () {
    $connection = DB::connection('third');

    if ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }
});

function stockTestShapeId(string $code): int
{
    return (int) MsShape::query()->notDeleted()->where('code', $code)->value('row_id');
}

function stockTestStone(int $lineId, int $shapeId, int $pcs, string $totalCarat, ?string $size = null): SpkStone
{
    $stone = new SpkStone([
        'shape_id' => $shapeId,
        'pcs' => $pcs,
        'carat' => $totalCarat,
        'size' => $size,
    ]);
    $stone->line_id = $lineId;

    return $stone;
}

function createAvailableDossierDiamond(int $shapeId, string $crt): void
{
    DB::connection('third')->table('trdiamond')->insert([
        'doc_no' => 'T'.Str::upper(Str::random(12)),
        'diamond_type' => 'Dossier',
        'entry_date' => '2026-09-30',
        'supplier' => 'RJ',
        'crt' => $crt,
        'shape_id' => $shapeId,
        'color' => 'D',
        'diamondmounting_id' => 0,
        'is_used' => 0,
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'tester',
        'modified_date' => now(),
        'modified_by' => 'tester',
    ]);
}

test('stone with carat per pcs at least 0.18 uses dossier stock within the matrix range', function () {
    $checker = app(SpkStoneStockChecker::class);
    $shapeId = stockTestShapeId('HS');

    $baseline = $checker->forStones(collect([stockTestStone(1, $shapeId, 1, '0.450')]))[1]['availablePcs'];

    createAvailableDossierDiamond($shapeId, '0.400');
    createAvailableDossierDiamond($shapeId, '0.490');
    createAvailableDossierDiamond($shapeId, '0.500');

    $results = $checker->forStones(collect([
        stockTestStone(1, $shapeId, $baseline + 2, (string) (0.45 * ($baseline + 2))),
        stockTestStone(2, $shapeId, $baseline + 3, (string) (0.45 * ($baseline + 3))),
    ]));

    expect($results[1])->toMatchArray([
        'source' => SpkStoneStockChecker::SOURCE_DOSSIER,
        'status' => SpkStoneStockChecker::STATUS_AVAILABLE,
        'availablePcs' => $baseline + 2,
        'note' => 'Range CRT 0.400 – 0.490 ct',
    ])
        ->and($results[2]['status'])->toBe(SpkStoneStockChecker::STATUS_AVAILABLE)
        ->and($results[2]['availablePcs'])->toBe($baseline + 2);
});

test('emerald criscut spk stone loads dossier stock in matching stones', function () {
    $shapeId = stockTestShapeId('EMC');

    if ($shapeId <= 0) {
        test()->markTestSkipped('EMC shape is not available.');
    }

    createAvailableDossierDiamond($shapeId, '0.710');

    $result = app(SpkStoneStockChecker::class)->matchingStones(
        stockTestStone(18853, $shapeId, 1, '0.700', '6.21 x 4.13'),
    );

    expect(count($result['dossier']['rows'] ?? []))->toBeGreaterThan(0)
        ->and($result['dossier']['stock']['note'] ?? '')->toContain('0.700');
});

test('dossier match falls back to canonical matrix ranges when shape has no matrix rows', function () {
    $extraShape = MsShape::query()
        ->notDeleted()
        ->whereNotIn('code', DiamondCrtMatrixSeeder::SHAPE_CODES)
        ->first();

    if ($extraShape === null) {
        test()->markTestSkipped('No shape outside the default CRT matrix seed list.');
    }

    $shapeId = (int) $extraShape->row_id;

    DiamondCrtMatrix::query()->where('shape_id', $shapeId)->delete();

    createAvailableDossierDiamond($shapeId, '0.710');
    createAvailableDossierDiamond($shapeId, '0.720');

    $result = app(SpkStoneStockChecker::class)->matchingStones(
        stockTestStone(1, $shapeId, 1, '0.700'),
    );

    $dossierRows = $result['dossier']['rows'] ?? [];

    expect($dossierRows)->not->toBeEmpty()
        ->and(collect($dossierRows)->contains(
            fn (array $row): bool => ($row['matchesSpkRequirement'] ?? false) === true,
        ))->toBeTrue()
        ->and($result['dossier']['stock']['note'] ?? null)->toContain('0.700');
});

test('dossier stock only counts diamonds with the same shape', function () {
    $checker = app(SpkStoneStockChecker::class);
    $heartShapeId = stockTestShapeId('HS');
    $ovalShapeId = stockTestShapeId('OV');
    $heartStone = fn (): SpkStone => stockTestStone(1, $heartShapeId, 1, '0.650');

    $baseline = $checker->forStones(collect([$heartStone()]))[1]['availablePcs'];

    createAvailableDossierDiamond($ovalShapeId, '0.650');
    createAvailableDossierDiamond($ovalShapeId, '0.660');

    expect($checker->forStones(collect([$heartStone()]))[1]['availablePcs'])->toBe($baseline);

    createAvailableDossierDiamond($heartShapeId, '0.650');

    expect($checker->forStones(collect([$heartStone()]))[1]['availablePcs'])->toBe($baseline + 1);
});

test('dossier stone outside the matrix is unavailable', function () {
    $shapeId = stockTestShapeId('R');

    DiamondCrtMatrix::query()->delete();
    DiamondCrtMatrix::query()->create([
        'shape_id' => $shapeId,
        'crt_min' => '0.400',
        'crt_max' => '0.490',
        'sort_order' => 1,
        'updated_by' => 'test',
    ]);

    $results = app(SpkStoneStockChecker::class)->forStones(collect([
        stockTestStone(1, $shapeId, 1, '0.181'),
    ]));

    expect($results[1])->toMatchArray([
        'source' => SpkStoneStockChecker::SOURCE_DOSSIER,
        'status' => SpkStoneStockChecker::STATUS_UNAVAILABLE,
        'availablePcs' => 0,
        'note' => 'CRT ini tidak ada di Matrix CRT Dossier.',
    ]);
});

test('matching stones lists micro stones for the shape when spk size does not match any master', function () {
    $ledger = app(StoneLedger::class);
    $activePeriod = $ledger->activePeriod();

    if ($activePeriod === null) {
        $this->markTestSkipped('No active stone period.');
    }

    $shapeId = stockTestShapeId('MQ');
    $otherSize = MsStone::factory()->create(['shape_id' => $shapeId, 'stone_size' => '8.00', 'mounting_rate' => 1]);
    $ledger->store($activePeriod['id'], 'addition', (int) $otherSize->row_id, '5', null, 'test', 'tester');

    $result = app(SpkStoneStockChecker::class)->matchingStones(
        stockTestStone(1, $shapeId, 1, '0.100', '9,66'),
    );

    expect(collect($result['rows'])->firstWhere('id', (int) $otherSize->row_id))
        ->not->toBeNull()
        ->and(collect($result['rows'])->firstWhere('id', (int) $otherSize->row_id)['matchesSpkRequirement'] ?? null)
        ->toBeFalse();
});

test('stone below 0.18 carat per pcs uses micro stone stock by shape and size', function () {
    $ledger = app(StoneLedger::class);
    $activePeriod = $ledger->activePeriod();

    if ($activePeriod === null) {
        $this->markTestSkipped('No active stone period.');
    }

    $checker = app(SpkStoneStockChecker::class);
    $shapeId = stockTestShapeId('MQ');
    $singleSizeStone = fn (int $pcs): SpkStone => stockTestStone(1, $shapeId, $pcs, (string) (0.01 * $pcs), '9,87');
    $rangeSizeStone = fn (int $pcs): SpkStone => stockTestStone(2, $shapeId, $pcs, (string) (0.01 * $pcs), '9.2');

    $baseline = $checker->forStones(collect([$singleSizeStone(1), $rangeSizeStone(1)]));

    $singleSize = MsStone::factory()->create(['shape_id' => $shapeId, 'stone_size' => '9.87 ', 'mounting_rate' => 1]);
    $rangeSize = MsStone::factory()->create(['shape_id' => $shapeId, 'stone_size' => '9.10 - 9.30', 'mounting_rate' => 1]);
    $ledger->store($activePeriod['id'], 'addition', (int) $singleSize->row_id, '50', null, 'test', 'tester');
    $ledger->store($activePeriod['id'], 'addition', (int) $rangeSize->row_id, '20', null, 'test', 'tester');

    $singleSizeAvailable = $baseline[1]['availablePcs'] + 50;
    $rangeSizeAvailable = $baseline[2]['availablePcs'] + 20;

    $results = $checker->forStones(collect([
        $singleSizeStone($singleSizeAvailable),
        $rangeSizeStone($rangeSizeAvailable + 1),
    ]));

    expect($results[1])->toMatchArray([
        'source' => SpkStoneStockChecker::SOURCE_MICRO,
        'status' => SpkStoneStockChecker::STATUS_AVAILABLE,
        'availablePcs' => $singleSizeAvailable,
    ])
        ->and($results[2])->toMatchArray([
            'source' => SpkStoneStockChecker::SOURCE_MICRO,
            'status' => SpkStoneStockChecker::STATUS_AVAILABLE,
            'availablePcs' => $rangeSizeAvailable,
        ]);
});

test('matching stones lists available dossier diamonds of the same shape within the range', function () {
    $checker = app(SpkStoneStockChecker::class);
    $heartShapeId = stockTestShapeId('HS');
    $heartStone = stockTestStone(1, $heartShapeId, 1, '0.450');

    createAvailableDossierDiamond($heartShapeId, '0.444');
    createAvailableDossierDiamond(stockTestShapeId('OV'), '0.444');
    createAvailableDossierDiamond($heartShapeId, '0.520');

    $result = $checker->matchingStones($heartStone);
    $crts = array_column($result['rows'], 'crt');
    $shapes = array_unique(array_column($result['rows'], 'shape'));
    $matchingRows = collect($result['rows'])->where('matchesSpkRequirement', true);

    expect($matchingRows->count())->toBeGreaterThanOrEqual(1)
        ->and($result['stock']['availablePcs'])->toBe($matchingRows->count())
        ->and($result['stock']['availablePcs'])->toBe($checker->forStones(collect([$heartStone]))[1]['availablePcs'])
        ->and($crts)->toContain('0.444')
        ->and($crts)->toContain('0.520')
        ->and($shapes)->toHaveCount(1)
        ->and($shapes[0])->toBe('Heart (HS)')
        ->and(collect($result['rows'])->firstWhere('crt', '0.444')['matchesSpkRequirement'] ?? null)->toBeTrue()
        ->and(collect($result['rows'])->firstWhere('crt', '0.520')['matchesSpkRequirement'] ?? null)->toBeFalse();
});

test('matching stones lists micro stones with their balance', function () {
    $ledger = app(StoneLedger::class);
    $activePeriod = $ledger->activePeriod();

    if ($activePeriod === null) {
        $this->markTestSkipped('No active stone period.');
    }

    $shapeId = stockTestShapeId('MQ');
    $microStone = MsStone::factory()->create(['shape_id' => $shapeId, 'stone_size' => '9.66', 'mounting_rate' => 1]);
    $ledger->store($activePeriod['id'], 'addition', (int) $microStone->row_id, '15', '0.3000', 'test', 'tester');

    $result = app(SpkStoneStockChecker::class)->matchingStones(
        stockTestStone(1, $shapeId, 10, '0.100', '9,66'),
    );
    $row = collect($result['rows'])->firstWhere('id', (int) $microStone->row_id);

    expect($row)->toMatchArray([
        'size' => '9.66',
        'balancePcs' => '15',
        'balanceCrt' => '0.300',
        'matchesSpkRequirement' => true,
    ])
        ->and($result['stock']['source'])->toBe(SpkStoneStockChecker::SOURCE_MICRO)
        ->and($result['stock']['availablePcs'])->toBeGreaterThanOrEqual(15);
});

test('matching stones exposes dossier and micro sections when both sources apply', function () {
    $ledger = app(StoneLedger::class);
    $activePeriod = $ledger->activePeriod();

    if ($activePeriod === null) {
        $this->markTestSkipped('No active stone period.');
    }

    $shapeId = stockTestShapeId('MQ');
    createAvailableDossierDiamond($shapeId, '0.444');

    $microStone = MsStone::factory()->create([
        'shape_id' => $shapeId,
        'stone_size' => '9.66',
        'mounting_rate' => 1,
    ]);
    $ledger->store($activePeriod['id'], 'addition', (int) $microStone->row_id, '15', '0.3000', 'test', 'tester');

    $stone = stockTestStone(1, $shapeId, 2, '0.900', '9,66');

    $result = app(SpkStoneStockChecker::class)->matchingStones($stone);

    expect($result['dossier'])->not->toBeNull()
        ->and($result['micro'])->not->toBeNull()
        ->and($result['dossier']['rows'])->not->toBeEmpty()
        ->and(
            collect($result['micro']['rows'] ?? [])
                ->contains(fn (array $row): bool => ($row['matchesSpkRequirement'] ?? false) === true),
        )->toBeTrue();
});

test('spk stone check stock endpoint returns stock from form attributes', function () {
    $shapeId = stockTestShapeId('HS');

    $expected = app(SpkStoneStockChecker::class)->matchingFromAttributes($shapeId, 1, 0.45);

    $this->postJson(route('spk.stones.check-stock'), [
        'shape_id' => $shapeId,
        'pcs' => 1,
        'carat_per_pcs' => 0.45,
    ])
        ->assertOk()
        ->assertJsonPath('status', true)
        ->assertJsonPath('data.stock.source', $expected['stock']['source'])
        ->assertJsonPath('data.stock.availablePcs', $expected['stock']['availablePcs'])
        ->assertJsonStructure(['data' => ['stock' => ['source', 'status', 'requiredPcs', 'availablePcs', 'note'], 'rows']]);
});

test('spk stone check stock endpoint validates required fields', function () {
    $this->postJson(route('spk.stones.check-stock'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['shape_id', 'pcs']);
});

test('spk stone stock endpoint returns stock and matching rows', function () {
    $stone = SpkStone::query()->notDeleted()->whereNotNull('shape_id')->where('pcs', '>', 0)->first();

    if ($stone === null) {
        $this->markTestSkipped('No spk stone available.');
    }

    $expected = app(SpkStoneStockChecker::class)->forStones(collect([$stone->load('shape')]))[(int) $stone->line_id];

    $this->getJson(route('spk.stones.stock', $stone))
        ->assertOk()
        ->assertJsonPath('status', true)
        ->assertJsonPath('data.stock.source', $expected['source'])
        ->assertJsonPath('data.stock.availablePcs', $expected['availablePcs'])
        ->assertJsonStructure(['data' => ['stock' => ['source', 'status', 'requiredPcs', 'availablePcs', 'note'], 'rows']]);
});

test('micro stone without size is unavailable', function () {
    $results = app(SpkStoneStockChecker::class)->forStones(collect([
        stockTestStone(1, stockTestShapeId('R'), 4, '0.080'),
    ]));

    expect($results[1])->toMatchArray([
        'source' => SpkStoneStockChecker::SOURCE_MICRO,
        'status' => SpkStoneStockChecker::STATUS_UNAVAILABLE,
        'note' => 'Bentuk atau ukuran batu belum diisi.',
    ]);
});

test('preferred source for stone uses dossier at carat per pcs threshold', function () {
    $stone = stockTestStone(99901, stockTestShapeId('R'), 1, '0.180');

    expect(SpkStoneStockChecker::preferredSourceForStone($stone))
        ->toBe(SpkStoneStockChecker::SOURCE_DOSSIER)
        ->and(SpkStoneStockChecker::preferredSourceLabelForStone($stone))
        ->toBe('Dossier');
});

test('preferred source for stone uses micro below threshold', function () {
    $stone = stockTestStone(99902, stockTestShapeId('R'), 10, '1.000');

    expect(SpkStoneStockChecker::preferredSourceForStone($stone))
        ->toBe(SpkStoneStockChecker::SOURCE_MICRO)
        ->and(SpkStoneStockChecker::preferredSourceLabelForStone($stone))
        ->toBe('Mikro');
});
