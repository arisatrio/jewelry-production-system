<?php

use App\Models\Production;
use App\Models\SkuMaster;
use App\Support\InventoryPluSkuLookup;
use Illuminate\Support\Facades\DB;

test('inventory barang jadi index page is accessible', function () {
    $this->get(route('inventory.barang-jadi.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('inventory/barang-jadi/index')
            ->has('items.data')
            ->has('items.total')
            ->where('filters.search', '')
            ->where('filters.per_page', 50)
            ->where('filters.status', [])
            ->has('filterOptions.status')
            ->has('filterOptions.per_page')
            ->has('pluSummary.belumDisetPlu')
            ->has('pluSummary.sudahDisetPlu')
            ->has('skuSummary.skuTidakSama')
            ->has('skuSummary.skuSesuai')
            ->has('skuCompareAvailable')
            ->has('canAssignSku')
            ->where('filters.plu_status', 'sudah')
            ->where('filters.sku_status', null)
        );
});

test('inventory barang jadi defaults to sudah delivery or set plu filter', function (string $processStatus) {
    $token = 'INV-BJ-DEF-'.fake()->unique()->numerify('####');

    $withPlu = Production::factory()->create([
        'spk_type' => 'Stock',
        'spk_no' => $token.'-PLU',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => 'PLU-'.$token,
    ]);

    $withoutPlu = Production::factory()->create([
        'spk_type' => 'Stock',
        'spk_no' => $token.'-NOPLU',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => null,
    ]);

    $processIds = [];

    foreach ([$withPlu, $withoutPlu] as $production) {
        $processIds[] = DB::connection('third')->table('polishframe')->insertGetId([
            'doc_no' => 'INV-BJ-DEF-PRK-'.$production->row_id,
            'spk_id' => $production->row_id,
            'status' => $processStatus,
            'is_deleted' => 0,
            'created_date' => now(),
            'created_by' => 'system',
        ], 'row_id');
    }

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $token]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.plu_status', 'sudah')
                ->has('items.data', 1)
                ->where('items.data.0.plu', $withPlu->plu)
            );

        $this->get(route('inventory.barang-jadi.index', [
            'search' => $token,
            'plu_status' => 'all',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.plu_status', null)
                ->where('items.total', fn (int $total): bool => $total >= 2)
            );
    } finally {
        DB::connection('third')->table('polishframe')->whereIn('row_id', $processIds)->delete();
        $withPlu->delete();
        $withoutPlu->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi lists done rangka spk', function (string $processStatus) {
    $production = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'gold_weight' => 4.5,
        'last_weight' => 3.25,
        'send_to_merch_date' => '2026-08-15',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => 'PLU-TEST-'.fake()->numerify('####'),
    ]);

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-PRK-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => $processStatus,
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $production->spk_no]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data.0.spkNo', (string) $production->spk_no)
                ->where('items.data.0.tipeProduksi', 'Stock')
                ->where('items.data.0.plu', $production->plu)
                ->where('items.data.0.goldWeight', '4.50')
                ->where('items.data.0.lastWeight', '3.25')
                ->where('items.data.0.prosesTerakhir', 'Poles Rangka')
                ->where('items.data.0.deliveryDate', '15-Aug-2026')
            );
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        $production->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi shows request stock number for stock spk', function (string $processStatus) {
    $requestStockNo = 'RS-BJ-'.strtoupper(fake()->unique()->bothify('????????'));

    $production = Production::factory()->create([
        'spk_type' => 'Stock',
        'request_stock_no' => $requestStockNo,
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => 'PLU-TEST-'.fake()->numerify('####'),
    ]);

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-RS-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => $processStatus,
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $production->spk_no]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data.0.requestStockNo', $requestStockNo)
                ->where('items.data.0.orderReference', null)
            );
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        $production->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi resolves sku from plu via store inventory', function (string $processStatus) {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->tableAvailable() || ! $lookup->hasColumn('sku_id')) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->hasColumn('plu') ? 'plu' : (
        $lookup->hasColumn('identity_code') ? 'identity_code' : null
    );

    if ($pluColumn === null) {
        expect(true)->toBeTrue();

        return;
    }

    $plu = 'PLU-BJ-SKU-'.fake()->numerify('######');
    $sku = SkuMaster::factory()->create();
    $inventoryRowId = null;

    $insert = [
        $pluColumn => $plu,
        'sku_id' => $sku->id,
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

    $production = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $plu,
    ]);

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-SKU-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => $processStatus,
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $production->spk_no]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data.0.plu', $plu)
                ->where('items.data.0.skuFromPlu.skuAssigned', true)
                ->where('items.data.0.skuFromPlu.typeSkuLabel', fn (mixed $value): bool => is_string($value) && str_contains($value, $sku->sku_code))
            );
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        $production->delete();
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $sku->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi defaults sort by latest inventory input date descending', function (string $processStatus) {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->tableAvailable()) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();

    if ($pluColumn === null) {
        expect(true)->toBeTrue();

        return;
    }

    if (! $lookup->hasColumn('created_at') && ! $lookup->hasColumn('created_date')) {
        expect(true)->toBeTrue();

        return;
    }

    $token = 'INV-BJ-SORT-'.fake()->unique()->numerify('####');
    $olderPlu = 'PLU-SORT-OLD-'.$token;
    $newerPlu = 'PLU-SORT-NEW-'.$token;

    $buildInventoryInsert = function (string $plu, string $timestamp) use ($lookup, $pluColumn): array {
        $insert = [$pluColumn => $plu];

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
            $insert['created_at'] = $timestamp;
        } else {
            $insert['created_date'] = $timestamp;
        }

        return $insert;
    };

    $olderInventoryId = DB::connection('second')->table('inventory')->insertGetId(
        $buildInventoryInsert($olderPlu, '2026-01-10 10:00:00'),
    );
    $newerInventoryId = DB::connection('second')->table('inventory')->insertGetId(
        $buildInventoryInsert($newerPlu, '2026-06-20 10:00:00'),
    );

    $newerProduction = Production::factory()->create([
        'spk_type' => 'Stock',
        'spk_no' => $token.'-NEW',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $newerPlu,
    ]);

    $olderProduction = Production::factory()->create([
        'spk_type' => 'Stock',
        'spk_no' => $token.'-OLD',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $olderPlu,
    ]);

    $processIds = [];

    foreach ([$olderProduction, $newerProduction] as $production) {
        $processIds[] = DB::connection('third')->table('polishframe')->insertGetId([
            'doc_no' => 'INV-BJ-SORT-'.$production->row_id,
            'spk_id' => $production->row_id,
            'status' => $processStatus,
            'is_deleted' => 0,
            'created_date' => now(),
            'created_by' => 'system',
        ], 'row_id');
    }

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $token]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('items.data', 2)
                ->where('items.data.0.plu', $newerPlu)
                ->where('items.data.1.plu', $olderPlu)
            );
    } finally {
        DB::connection('third')->table('polishframe')->whereIn('row_id', $processIds)->delete();
        $olderProduction->delete();
        $newerProduction->delete();
        DB::connection('second')->table('inventory')->whereIn('row_id', [$olderInventoryId, $newerInventoryId])->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi shows inventory input date from store inventory', function (string $processStatus) {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->tableAvailable()) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();

    if ($pluColumn === null) {
        expect(true)->toBeTrue();

        return;
    }

    if (! $lookup->hasColumn('created_at') && ! $lookup->hasColumn('created_date')) {
        expect(true)->toBeTrue();

        return;
    }

    $plu = 'PLU-BJ-INPUT-'.fake()->numerify('######');
    $insert = [
        $pluColumn => $plu,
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
        $insert['created_at'] = '2026-09-12 14:00:00';
    } else {
        $insert['created_date'] = '2026-09-12 14:00:00';
    }

    $inventoryRowId = DB::connection('second')->table('inventory')->insertGetId($insert);

    $production = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $plu,
    ]);

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-INPUT-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => $processStatus,
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $production->spk_no]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data.0.plu', $plu)
                ->where('items.data.0.inventoryInputDate', '12-Sep-2026')
            );
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        $production->delete();
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi plu summary counts set vs unset plu', function (string $processStatus) {
    $withPlu = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => 'PLU-COUNT-'.fake()->numerify('####'),
    ]);

    $withoutPlu = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => null,
    ]);

    $processIds = [];

    foreach ([$withPlu, $withoutPlu] as $production) {
        $processIds[] = DB::connection('third')->table('polishframe')->insertGetId([
            'doc_no' => 'INV-BJ-PLU-COUNT-'.$production->row_id,
            'spk_id' => $production->row_id,
            'status' => $processStatus,
            'is_deleted' => 0,
            'created_date' => now(),
            'created_by' => 'system',
        ], 'row_id');
    }

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => 'PLU-COUNT']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pluSummary.sudahDisetPlu', fn (int $count): bool => $count >= 1)
                ->where('pluSummary.belumDisetPlu', fn (int $count): bool => $count >= 1)
            );

        $this->get(route('inventory.barang-jadi.index', [
            'search' => (string) $withoutPlu->spk_no,
            'plu_status' => 'belum',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.plu_status', 'belum')
                ->where('items.data.0.plu', null)
            );

        $deliveredWithoutPlu = Production::factory()->create([
            'spk_type' => 'Stock',
            'status' => 'SPK010',
            'status_order' => 'NO',
            'last_process' => 'Poles Rangka',
            'is_inprocess' => 1,
            'is_deleted' => 0,
            'plu' => null,
            'send_to_merch_date' => '2026-08-20',
        ]);

        $deliveredProcessId = DB::connection('third')->table('polishframe')->insertGetId([
            'doc_no' => 'INV-BJ-DELIVERY-'.$deliveredWithoutPlu->row_id,
            'spk_id' => $deliveredWithoutPlu->row_id,
            'status' => $processStatus,
            'is_deleted' => 0,
            'created_date' => now(),
            'created_by' => 'system',
        ], 'row_id');

        $this->get(route('inventory.barang-jadi.index', [
            'search' => (string) $deliveredWithoutPlu->spk_no,
            'plu_status' => 'sudah',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.plu_status', 'sudah')
                ->where('items.data.0.plu', null)
                ->where('items.data.0.deliveryDate', '20-Aug-2026')
            );

        DB::connection('third')->table('polishframe')->where('row_id', $deliveredProcessId)->delete();
        $deliveredWithoutPlu->delete();
    } finally {
        DB::connection('third')->table('polishframe')->whereIn('row_id', $processIds)->delete();
        $withPlu->delete();
        $withoutPlu->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi shows keterangan when spk sku differs from plu inventory sku', function (string $processStatus) {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->tableAvailable() || ! $lookup->hasColumn('sku_id')) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->hasColumn('plu') ? 'plu' : (
        $lookup->hasColumn('identity_code') ? 'identity_code' : null
    );

    if ($pluColumn === null) {
        expect(true)->toBeTrue();

        return;
    }

    $plu = 'PLU-MISMATCH-'.fake()->numerify('######');
    $spkSku = SkuMaster::factory()->create();
    $inventorySku = SkuMaster::factory()->create();
    $inventoryRowId = null;

    $insert = [
        $pluColumn => $plu,
        'sku_id' => $inventorySku->id,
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

    $production = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $plu,
        'sku_id' => $spkSku->id,
    ]);

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-MISMATCH-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => $processStatus,
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => $production->spk_no]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data.0.keterangan', 'SKU Tidak Sama')
            );
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        $production->delete();
        DB::connection('second')->table('inventory')->where('row_id', $inventoryRowId)->delete();
        $spkSku->delete();
        $inventorySku->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi sku summary and beda filter', function (string $processStatus) {
    $lookup = app(InventoryPluSkuLookup::class);

    if (! $lookup->canCompareSkuByPlu()) {
        expect(true)->toBeTrue();

        return;
    }

    $pluColumn = $lookup->pluColumnName();

    $pluMismatch = 'PLU-SKU-BEDA-'.fake()->numerify('######');
    $pluMatch = 'PLU-SKU-OK-'.fake()->numerify('######');

    $spkSkuMismatch = SkuMaster::factory()->create();
    $inventorySkuMismatch = SkuMaster::factory()->create();
    $sharedSku = SkuMaster::factory()->create();

    $rows = [];

    foreach ([
        [$pluMismatch, $sharedSku->id, $inventorySkuMismatch->id],
        [$pluMatch, $sharedSku->id, $sharedSku->id],
    ] as [$plu, $spkSkuId, $inventorySkuId]) {
        $insert = [
            $pluColumn => $plu,
            'sku_id' => $inventorySkuId,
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

        $rows[] = DB::connection('second')->table('inventory')->insertGetId($insert);
    }

    $mismatchProduction = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $pluMismatch,
        'sku_id' => $spkSkuMismatch->id,
    ]);

    $matchProduction = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
        'plu' => $pluMatch,
        'sku_id' => $sharedSku->id,
    ]);

    $processIds = [];

    foreach ([$mismatchProduction, $matchProduction] as $production) {
        $processIds[] = DB::connection('third')->table('polishframe')->insertGetId([
            'doc_no' => 'INV-BJ-SKU-FLT-'.$production->row_id,
            'spk_id' => $production->row_id,
            'status' => $processStatus,
            'is_deleted' => 0,
            'created_date' => now(),
            'created_by' => 'system',
        ], 'row_id');
    }

    try {
        $this->get(route('inventory.barang-jadi.index', ['search' => 'PLU-SKU-']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('skuSummary.skuTidakSama', fn (int $count): bool => $count >= 1)
                ->where('skuSummary.skuSesuai', fn (int $count): bool => $count >= 1)
            );

        $this->get(route('inventory.barang-jadi.index', [
            'search' => (string) $mismatchProduction->spk_no,
            'sku_status' => 'beda',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.sku_status', 'beda')
                ->where('items.data.0.keterangan', 'SKU Tidak Sama')
            );
    } finally {
        DB::connection('third')->table('polishframe')->whereIn('row_id', $processIds)->delete();
        $mismatchProduction->delete();
        $matchProduction->delete();
        DB::connection('second')->table('inventory')->whereIn('row_id', $rows)->delete();
        $spkSkuMismatch->delete();
        $inventorySkuMismatch->delete();
        $sharedSku->delete();
    }
})->with([
    'poles rangka completed' => ['PRKDONE'],
    'serahkan jb poles rangka' => ['PRK040'],
]);

test('inventory barang jadi filters by done rangka status', function () {
    $production = Production::factory()->create([
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'status_order' => 'NO',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    $processId = DB::connection('third')->table('polishframe')->insertGetId([
        'doc_no' => 'INV-BJ-FILTER-'.$production->row_id,
        'spk_id' => $production->row_id,
        'status' => 'PRKDONE',
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    try {
        $this->get(route('inventory.barang-jadi.index', [
            'search' => $production->spk_no,
            'status' => ['DONE (Rangka)'],
            'plu_status' => 'all',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.status', ['DONE (Rangka)'])
                ->where('items.data.0.spkNo', (string) $production->spk_no)
            );
    } finally {
        DB::connection('third')->table('polishframe')->where('row_id', $processId)->delete();
        $production->delete();
    }
});

test('spk detail route resolves by spk number not row id', function () {
    $production = Production::factory()->create([
        'status' => 'SPK010',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    try {
        $this->get(route('spk.show', $production->spk_no))
            ->assertOk();

        $this->get('/spk/'.(int) $production->row_id)
            ->assertNotFound();
    } finally {
        $production->delete();
    }
});
