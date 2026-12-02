<?php

use App\Models\Production;
use App\Support\InventoryPluSkuLookup;
use App\Support\InventorySpkSync;
use Illuminate\Support\Facades\DB;

/**
 * @return array{production: Production, processId: int|null}
 */
function createDoneProductionForPluSyncTest(array $overrides = []): array
{
    $production = Production::factory()->create(array_merge([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ], $overrides));

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-PLU-SYNC-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => 'PRKDONE',
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    return ['production' => $production, 'processId' => $processId];
}

test('inventory barang jadi plu sync preview lists mismatched inventory spk', function () {
    $sync = app(InventorySpkSync::class);
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $sync->inventoryTableAvailable() || ! $sync->inventoryHasColumn('spk') || $lookup->pluColumnName() === null) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();
    $plu = 'PLU-SYNC-PREVIEW-'.fake()->numerify('######');
    $spkNo = '2026/SYNC/PREVIEW/'.fake()->numerify('#####');

    ['production' => $production, 'processId' => $processId] = createDoneProductionForPluSyncTest([
        'spk_no' => $spkNo,
        'plu' => $plu,
    ]);

    $insert = [
        $pluColumn => $plu,
        'spk' => '',
    ];

    if ($lookup->hasColumn('is_deleted')) {
        $insert['is_deleted'] = 0;
    }

    if ($lookup->hasColumn('company_id')) {
        $insert['company_id'] = 1;
    }

    foreach (['calc_price' => 0, 'production_cost' => 0, 'markup' => 0] as $column => $value) {
        if ($lookup->hasColumn($column)) {
            $insert[$column] = $value;
        }
    }

    $inventoryRowId = DB::connection('second')->table('inventory')->insertGetId($insert);

    try {
        $response = $this->getJson(route('inventory.barang-jadi.plu-sync.preview'))
            ->assertOk()
            ->assertJsonPath('available', true);

        $rows = $response->json('rows');

        expect(collect($rows)->contains(
            fn (array $row): bool => ($row['rowId'] ?? null) === (int) $production->row_id
                && ($row['canApply'] ?? false) === true
                && ($row['syncInventorySpk'] ?? false) === true
                && ($row['inventorySpkAfter'] ?? '') === $spkNo,
        ))->toBeTrue();
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $production->delete();
    }
});

test('inventory barang jadi plu sync preview omits rows without inventory target', function () {
    $spkNo = '2026/SYNC/NOTARGET/'.fake()->numerify('#####');

    $production = Production::factory()->create([
        'spk_no' => $spkNo,
        'plu' => 'PLU-NO-INV-'.fake()->numerify('####'),
        'spk_type' => 'Stock',
        'is_deleted' => 0,
    ]);

    try {
        $rows = $this->getJson(route('inventory.barang-jadi.plu-sync.preview'))
            ->assertOk()
            ->json('rows');

        expect(collect($rows)->contains(
            fn (array $row): bool => ($row['rowId'] ?? null) === (int) $production->row_id,
        ))->toBeFalse();
    } finally {
        $production->delete();
    }
});

test('inventory barang jadi plu sync preview includes in progress production with plu mismatch', function () {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->tableAvailable() || ! $lookup->hasColumn('spk') || $lookup->pluColumnName() === null) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();
    $spkNo = '2026/SYNC/INPROG/'.fake()->numerify('#####');
    $plu = 'PLU-INPROG-'.fake()->numerify('####');

    $production = Production::factory()->create([
        'spk_no' => $spkNo,
        'plu' => $plu,
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    $insert = [
        $pluColumn => $plu,
        'spk' => '',
    ];

    if ($lookup->hasColumn('is_deleted')) {
        $insert['is_deleted'] = 0;
    }

    if ($lookup->hasColumn('company_id')) {
        $insert['company_id'] = 1;
    }

    foreach (['calc_price' => 0, 'production_cost' => 0, 'markup' => 0] as $column => $value) {
        if ($lookup->hasColumn($column)) {
            $insert[$column] = $value;
        }
    }

    $inventoryRowId = DB::connection('second')->table('inventory')->insertGetId($insert);

    try {
        $rows = $this->getJson(route('inventory.barang-jadi.plu-sync.preview'))
            ->assertOk()
            ->json('rows');

        expect(collect($rows)->contains(
            fn (array $row): bool => ($row['rowId'] ?? null) === (int) $production->row_id
                && ($row['canApply'] ?? false) === true,
        ))->toBeTrue();
    } finally {
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $production->delete();
    }
});

test('inventory barang jadi plu sync apply updates inventory spk column', function () {
    $sync = app(InventorySpkSync::class);
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $sync->inventoryTableAvailable() || ! $sync->inventoryHasColumn('spk') || $lookup->pluColumnName() === null) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();
    $plu = 'PLU-SYNC-APPLY-'.fake()->numerify('######');
    $spkNo = '2026/SYNC/APPLY/'.fake()->numerify('#####');

    ['production' => $production, 'processId' => $processId] = createDoneProductionForPluSyncTest([
        'spk_no' => $spkNo,
        'plu' => $plu,
    ]);

    $insert = [
        $pluColumn => $plu,
        'spk' => 'SALAH-SPK',
    ];

    if ($lookup->hasColumn('is_deleted')) {
        $insert['is_deleted'] = 0;
    }

    if ($lookup->hasColumn('company_id')) {
        $insert['company_id'] = 1;
    }

    foreach (['calc_price' => 0, 'production_cost' => 0, 'markup' => 0] as $column => $value) {
        if ($lookup->hasColumn($column)) {
            $insert[$column] = $value;
        }
    }

    $inventoryRowId = DB::connection('second')->table('inventory')->insertGetId($insert);

    try {
        $this->postJson(route('inventory.barang-jadi.plu-sync.apply'), [
            'row_ids' => [(int) $production->row_id],
        ])
            ->assertOk()
            ->assertJsonPath('applied', 1);

        expect(
            trim((string) DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->value('spk')),
        )->toBe($spkNo);
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $production->delete();
    }
});

test('inventory barang jadi plu sync fills production plu from inventory spk match', function () {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->tableAvailable() || ! $lookup->hasColumn('spk')) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();

    if ($pluColumn === null) {
        expect(true)->toBeTrue();

        return;
    }

    $plu = 'PLU-SYNC-PROD-'.fake()->numerify('######');
    $spkNo = '2026/SYNC/PROD/'.fake()->numerify('#####');

    $insert = [
        $pluColumn => $plu,
        'spk' => $spkNo,
    ];

    if ($lookup->hasColumn('is_deleted')) {
        $insert['is_deleted'] = 0;
    }

    if ($lookup->hasColumn('company_id')) {
        $insert['company_id'] = 1;
    }

    foreach (['calc_price' => 0, 'production_cost' => 0, 'markup' => 0] as $column => $value) {
        if ($lookup->hasColumn($column)) {
            $insert[$column] = $value;
        }
    }

    $inventoryRowId = DB::connection('second')->table('inventory')->insertGetId($insert);

    ['production' => $production, 'processId' => $processId] = createDoneProductionForPluSyncTest([
        'spk_no' => $spkNo,
        'plu' => null,
    ]);

    try {
        $this->postJson(route('inventory.barang-jadi.plu-sync.apply'), [
            'row_ids' => [(int) $production->row_id],
        ])
            ->assertOk()
            ->assertJsonPath('applied', 1);

        $production->refresh();

        expect(trim((string) $production->plu))->toBe($plu);
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $production->delete();
    }
});
