<?php

use App\Models\Production;
use App\Support\InventoryPluSkuLookup;
use App\Support\SpkBarangJadiPluList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

test('spk barang jadi plu list includes current production plu', function () {
    $production = Production::factory()->create([
        'plu' => 'PLU-SHOW-'.fake()->numerify('######'),
        'is_deleted' => 0,
    ]);

    try {
        $list = app(SpkBarangJadiPluList::class)->forProduction($production);

        expect($list['spkNo'])->toBe((string) $production->spk_no)
            ->and($list['rows'])->not->toBeEmpty();

        $match = collect($list['rows'])->firstWhere('plu', $production->plu);

        expect($match)->not->toBeNull()
            ->and($match['isCurrentSpkPlu'])->toBeTrue()
            ->and($match)->toHaveKeys(['deliveryDate', 'inventoryInputDate']);
    } finally {
        $production->delete();
    }
});

test('spk barang jadi plu list merges inventory rows with same spk number', function () {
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

    $spkNo = '2026/PRD/'.fake()->numerify('99999');
    $plu = 'PLU-INV-'.fake()->numerify('######');
    $production = Production::factory()->create([
        'spk_no' => $spkNo,
        'plu' => null,
        'is_deleted' => 0,
    ]);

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

    if ($lookup->hasColumn('created_at')) {
        $insert['created_at'] = '2026-07-10 08:30:00';
    } elseif ($lookup->hasColumn('created_date')) {
        $insert['created_date'] = '2026-07-10 08:30:00';
    }

    $inventoryRowId = DB::connection('second')->table('inventory')->insertGetId($insert);

    try {
        $list = app(SpkBarangJadiPluList::class)->forProduction($production);

        expect(collect($list['rows'])->pluck('plu'))->toContain($plu);

        if ($lookup->hasColumn('created_at') || $lookup->hasColumn('created_date')) {
            $inventoryRow = collect($list['rows'])->firstWhere('plu', $plu);

            expect($inventoryRow['inventoryInputDate'] ?? null)->toBe('10-Jul-2026');
        }
    } finally {
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $production->delete();
    }
});

test('spk barang jadi plu list uses send to merch date as delivery date', function () {
    if (! Schema::connection('third')->hasColumn('spk', 'send_to_merch_date')) {
        expect(true)->toBeTrue();

        return;
    }

    $production = Production::factory()->create([
        'plu' => 'PLU-SHIP-'.fake()->numerify('######'),
        'send_to_merch_date' => '2026-08-15',
        'is_deleted' => 0,
    ]);

    try {
        $list = app(SpkBarangJadiPluList::class)->forProduction($production);
        $match = collect($list['rows'])->firstWhere('plu', $production->plu);

        expect($match)->not->toBeNull()
            ->and($match['deliveryDate'])->toBe('15-Aug-2026');
    } finally {
        $production->delete();
    }
});
