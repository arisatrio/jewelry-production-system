<?php

use App\Models\Production;
use App\Models\SerahTerimaFakturBarangJadi;
use App\Models\User;
use App\Support\FakturBarangJadiImportTemplateExport;
use App\Support\FakturBarangJadiWorkflowStatus;
use App\Support\InventorySpkSync;
use App\Support\SpkDashboardAnalytics;
use App\Support\SpkProcessMapper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * @param  list<list<string|null>>  $rows
 */
function createFakturBarangJadiImportUploadForTest(array $rows): UploadedFile
{
    $fileName = 'faktur-bj-import-'.Str::lower(Str::random(8)).'.xlsx';
    $relativePath = 'framework/testing/'.$fileName;

    Excel::store(
        new FakturBarangJadiImportTemplateExport($rows),
        $relativePath,
        'local',
    );

    $fullPath = Storage::disk('local')->path($relativePath);

    return new UploadedFile(
        $fullPath,
        $fileName,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );
}

function importFakturBarangJadiViaPreviewAndConfirm(User $user, UploadedFile $file): void
{
    $preview = test()
        ->actingAs($user)
        ->postJson(route('faktur-barang-jadi.import.preview'), [
            'file' => $file,
        ]);

    $preview->assertOk()
        ->assertJsonPath('valid', true);

    $previewToken = $preview->json('previewToken');
    expect($previewToken)->toBeString();

    test()
        ->actingAs($user)
        ->from(route('faktur-barang-jadi.index'))
        ->post(route('faktur-barang-jadi.import.confirm'), [
            'preview_token' => $previewToken,
        ])
        ->assertRedirect(route('faktur-barang-jadi.index'));
}

function createDoneBarangJadiProductionForImport(string $spkNo, string $spkType = 'Exchange'): Production
{
    $production = Production::factory()->create([
        'spk_no' => $spkNo,
        'spk_type' => $spkType,
        'status' => 'SPK010',
        'last_process' => 'Poles Barang Jadi',
        'is_inprocess' => 1,
        'location' => 'Workshop',
        'is_deleted' => 0,
    ]);

    DB::connection('third')->table('polishfinishedgood')->insertGetId([
        'doc_no' => 'TEST-FBJ-IMP-'.$production->row_id,
        'process_name' => 'Poles Barang Jadi',
        'spk_id' => $production->row_id,
        'status' => 'RPFDONE',
        'is_deleted' => 0,
        'created_date' => now(),
        'created_by' => 'system',
    ], 'row_id');

    return $production;
}

beforeEach(function () {
    if (! Schema::connection('third')->hasTable('serah_terima_faktur_barang_jadi')) {
        $this->markTestSkipped('Table serah_terima_faktur_barang_jadi is not available.');
    }
});

test('faktur barang jadi import template can be downloaded', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('faktur-barang-jadi.import-template'))
        ->assertOk()
        ->assertDownload('template-import-faktur-barang-jadi.xlsx');
});

test('faktur barang jadi import creates receipt and send_to_merch_date from excel', function () {
    $spkNo = 'TEST-FBJ-IMPORT-'.Str::upper(Str::random(6));
    $production = createDoneBarangJadiProductionForImport($spkNo);
    $importPlu = 'IMP-PLU-'.Str::upper(Str::random(4));
    $docNo = 'IMPORT/FBJ/'.Str::upper(Str::random(6));

    $file = createFakturBarangJadiImportUploadForTest([
        [
            $docNo,
            '2026-09-18',
            'Workshop',
            'Store',
            $spkNo,
            $importPlu,
            '4,66',
            '',
            '',
            '',
        ],
    ]);

    $user = User::factory()->create();
    importFakturBarangJadiViaPreviewAndConfirm($user, $file);

    $receipt = SerahTerimaFakturBarangJadi::query()->where('doc_no', $docNo)->first();

    expect($receipt)->not->toBeNull()
        ->and($receipt->tanggal->toDateString())->toBe('2026-09-18')
        ->and($receipt->spk_row_ids)->toBe([(int) $production->row_id]);

    if (FakturBarangJadiWorkflowStatus::columnAvailable()) {
        expect(FakturBarangJadiWorkflowStatus::normalize($receipt->workflow_status))
            ->toBe(FakturBarangJadiWorkflowStatus::RECEIVED);
    }

    $production->refresh();

    expect($production->location)->toBe('Store')
        ->and($production->plu)->toBe($importPlu)
        ->and($receipt->items[0]['plu'])->toBe($importPlu);

    if (Schema::connection('third')->hasColumn('spk', 'send_to_merch_date')) {
        expect($production->send_to_merch_date?->toDateString())->toBe('2026-09-18');
    }

    if (Schema::connection('third')->hasColumn('spk', 'last_weight')) {
        expect((float) $production->last_weight)->toBe(4.66);
    }

    $inventorySpk = app(InventorySpkSync::class);

    if (
        $inventorySpk->tableAvailable()
        && $inventorySpk->hasColumn('plu')
        && $inventorySpk->hasColumn('spk_no')
    ) {
        $inventoryRow = DB::connection('second')
            ->table('spk')
            ->where('plu', $importPlu)
            ->value('spk_no');

        expect($inventoryRow)->toBe($spkNo);
    }
});

test('faktur barang jadi import completes in progress production', function () {
    $spkNo = 'TEST-FBJ-INPROG-'.Str::upper(Str::random(6));
    $production = Production::factory()->create([
        'spk_no' => $spkNo,
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'last_process' => 'Poles Rangka',
        'is_inprocess' => 1,
        'location' => 'Workshop',
        'is_deleted' => 0,
    ]);

    $docNo = 'IMPORT/FBJ/INPROG/'.Str::upper(Str::random(6));
    $file = createFakturBarangJadiImportUploadForTest([
        [
            $docNo,
            '2026-09-20',
            'Workshop',
            'Store',
            $spkNo,
            '',
            '3.10',
            '',
            '',
            '',
        ],
    ]);

    importFakturBarangJadiViaPreviewAndConfirm(User::factory()->create(), $file);

    $production->refresh();

    expect(SpkDashboardAnalytics::completedProductionKind((int) $production->row_id))
        ->toBe(SpkDashboardAnalytics::KEY_DONE_BARANG_JADI)
        ->and($production->is_inprocess)->toBe(0)
        ->and(SerahTerimaFakturBarangJadi::query()->where('doc_no', $docNo)->exists())
        ->toBeTrue();

    $processTabs = collect(app(SpkProcessMapper::class)->forProduction((int) $production->row_id))
        ->filter(fn (array $tab): bool => ($tab['placement'] ?? 'proses-produksi') === 'proses-produksi');

    foreach ($processTabs as $tab) {
        expect($tab['recordCount'] ?? 0)->toBeGreaterThan(0, "Expected records for {$tab['key']}");

        foreach ($tab['sources'] ?? [] as $source) {
            foreach ($source['records'] ?? [] as $record) {
                expect($record['completed'] ?? false)->toBeTrue("Expected {$tab['key']} record completed");
            }
        }

    }
});

test('faktur barang jadi import accepts reparasi spk', function () {
    $spkNo = 'TEST-FBJ-REP-'.Str::upper(Str::random(6));
    $production = createDoneBarangJadiProductionForImport($spkNo, 'Reparasi');
    $docNo = 'IMPORT/FBJ-REP/'.Str::upper(Str::random(6));

    $file = createFakturBarangJadiImportUploadForTest([
        [
            $docNo,
            '2026-09-18',
            'Workshop',
            'Store',
            $spkNo,
            '',
            '4,66',
            '',
            '',
            '',
        ],
    ]);

    importFakturBarangJadiViaPreviewAndConfirm(User::factory()->create(), $file);

    $receipt = SerahTerimaFakturBarangJadi::query()->where('doc_no', $docNo)->first();

    expect($receipt)->not->toBeNull()
        ->and($receipt->spk_row_ids)->toBe([(int) $production->row_id]);
});

test('faktur barang jadi import preview returns receipts without persisting', function () {
    $spkNo = 'TEST-FBJ-PREVIEW-'.Str::upper(Str::random(6));
    createDoneBarangJadiProductionForImport($spkNo);
    $docNo = 'PREVIEW/FBJ/'.Str::upper(Str::random(6));

    $file = createFakturBarangJadiImportUploadForTest([
        [
            $docNo,
            '2026-10-01',
            'Workshop',
            'Store',
            $spkNo,
            '',
            '2.00',
            '',
            '',
            '',
        ],
    ]);

    $user = User::factory()->create();

    test()
        ->actingAs($user)
        ->postJson(route('faktur-barang-jadi.import.preview'), [
            'file' => $file,
        ])
        ->assertOk()
        ->assertJsonPath('summary.receiptCount', 1)
        ->assertJsonPath('summary.spkCount', 1)
        ->assertJsonPath('receipts.0.docNo', $docNo);

    expect(SerahTerimaFakturBarangJadi::query()->where('doc_no', $docNo)->exists())
        ->toBeFalse();
});

test('faktur barang jadi import accepts duplicate spk rows with different plu', function () {
    $spkNo = 'TEST-FBJ-DUP-'.Str::upper(Str::random(6));
    $production = createDoneBarangJadiProductionForImport($spkNo);
    $docNo = 'IMPORT/FBJ-DUP/'.Str::upper(Str::random(6));
    $firstPlu = 'DUP-PLU-A-'.Str::upper(Str::random(4));
    $secondPlu = 'DUP-PLU-B-'.Str::upper(Str::random(4));

    $inventorySpk = $this->mock(InventorySpkSync::class);
    $inventorySpk->shouldReceive('syncSpkNumbers')
        ->once()
        ->withArgs(function ($productions, string $actor, array $plusByRowId) use ($production, $firstPlu, $secondPlu): bool {
            return $productions->count() === 1
                && ($plusByRowId[(int) $production->row_id] ?? null) === [$firstPlu, $secondPlu];
        });

    $file = createFakturBarangJadiImportUploadForTest([
        [$docNo, '2026-09-18', 'Workshop', 'Store', $spkNo, $firstPlu, '4,66', '', '', ''],
        [$docNo, '2026-09-18', 'Workshop', 'Store', $spkNo, $secondPlu, '4,70', '', '', ''],
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('faktur-barang-jadi.import.preview'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('summary.spkCount', 1)
        ->assertJsonCount(2, 'receipts.0.items')
        ->assertJsonPath('receipts.0.items.0.plu', $firstPlu)
        ->assertJsonPath('receipts.0.items.1.plu', $secondPlu);

    importFakturBarangJadiViaPreviewAndConfirm($user, $file);

    $receipt = SerahTerimaFakturBarangJadi::query()->where('doc_no', $docNo)->first();
    $production->refresh();

    expect($receipt)->not->toBeNull()
        ->and($receipt->jumlah_spk)->toBe(1)
        ->and($receipt->spk_row_ids)->toBe([(int) $production->row_id])
        ->and($receipt->items[0]['plu'])->toBe($secondPlu)
        ->and($receipt->items[0]['plus'])->toBe([$firstPlu, $secondPlu])
        ->and($production->plu)->toBe($secondPlu);
});

test('faktur barang jadi import rejects duplicate spk rows without distinct plu', function (string $firstPlu, string $secondPlu) {
    $spkNo = 'TEST-FBJ-DUPBAD-'.Str::upper(Str::random(6));
    createDoneBarangJadiProductionForImport($spkNo);
    $docNo = 'IMPORT/FBJ-DUPBAD/'.Str::upper(Str::random(6));

    $file = createFakturBarangJadiImportUploadForTest([
        [$docNo, '2026-09-18', 'Workshop', 'Store', $spkNo, $firstPlu, '4,66', '', '', ''],
        [$docNo, '2026-09-18', 'Workshop', 'Store', $spkNo, $secondPlu, '4,70', '', '', ''],
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson(route('faktur-barang-jadi.import.preview'), ['file' => $file])
        ->assertJsonPath('valid', false)
        ->assertJsonPath('errors.0.row', 3);
})->with([
    'same plu' => ['SAME-PLU', 'SAME-PLU'],
    'blank plu' => ['PLU-A', ''],
]);

test('faktur barang jadi import accepts same spk on different invoices', function () {
    $spkNo = 'TEST-FBJ-DUPDOC-'.Str::upper(Str::random(6));
    $production = createDoneBarangJadiProductionForImport($spkNo);
    $firstDocNo = 'IMPORT/FBJ-DUPDOC-A/'.Str::upper(Str::random(6));
    $secondDocNo = 'IMPORT/FBJ-DUPDOC-B/'.Str::upper(Str::random(6));
    $firstPlu = 'DUPDOC-PLU-A-'.Str::upper(Str::random(4));
    $secondPlu = 'DUPDOC-PLU-B-'.Str::upper(Str::random(4));

    $file = createFakturBarangJadiImportUploadForTest([
        [$firstDocNo, '2026-09-18', 'Workshop', 'Store', $spkNo, $firstPlu, '4,66', '', '', ''],
        [$secondDocNo, '2026-09-18', 'Workshop', 'Store', $spkNo, $secondPlu, '4,70', '', '', ''],
    ]);

    importFakturBarangJadiViaPreviewAndConfirm(User::factory()->create(), $file);

    $firstReceipt = SerahTerimaFakturBarangJadi::query()->where('doc_no', $firstDocNo)->first();
    $secondReceipt = SerahTerimaFakturBarangJadi::query()->where('doc_no', $secondDocNo)->first();
    $production->refresh();

    expect($firstReceipt)->not->toBeNull()
        ->and($secondReceipt)->not->toBeNull()
        ->and($firstReceipt->items[0]['plu'])->toBe($firstPlu)
        ->and($secondReceipt->items[0]['plu'])->toBe($secondPlu)
        ->and($production->plu)->toBe($secondPlu)
        ->and($production->location)->toBe('Store');
});

test('faktur barang jadi import skips spk on active faktur with newer delivery and only updates inventory', function () {
    $spkNo = 'TEST-FBJ-SKIP-'.Str::upper(Str::random(6));
    $production = createDoneBarangJadiProductionForImport($spkNo);
    $currentPlu = 'SKIP-CUR-'.Str::upper(Str::random(4));
    $olderPlu = 'SKIP-OLD-'.Str::upper(Str::random(4));
    $user = User::factory()->create();

    importFakturBarangJadiViaPreviewAndConfirm($user, createFakturBarangJadiImportUploadForTest([
        ['IMPORT/FBJ-SKIP-A/'.Str::upper(Str::random(6)), '2026-09-18', 'Workshop', 'Store', $spkNo, $currentPlu, '4,66', '', '', ''],
    ]));

    $production->refresh();
    $receiptCount = SerahTerimaFakturBarangJadi::query()->count();

    $this->mock(InventorySpkSync::class)
        ->shouldReceive('syncInventorySpkNumberOnly')
        ->once()
        ->with($olderPlu, $spkNo, Mockery::type('string'));

    $file = createFakturBarangJadiImportUploadForTest([
        ['IMPORT/FBJ-SKIP-B/'.Str::upper(Str::random(6)), '2026-09-10', 'Workshop', 'Store', $spkNo, $olderPlu, '9,99', '', '', ''],
    ]);

    $this->actingAs($user)
        ->postJson(route('faktur-barang-jadi.import.preview'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('summary.receiptCount', 0)
        ->assertJsonPath('summary.spkCount', 0)
        ->assertJsonPath('summary.skippedSpkCount', 1)
        ->assertJsonPath('receipts.0.skippedItems.0.plu', $olderPlu);

    importFakturBarangJadiViaPreviewAndConfirm($user, $file);

    $production->refresh();

    expect(SerahTerimaFakturBarangJadi::query()->count())->toBe($receiptCount)
        ->and($production->plu)->toBe($currentPlu)
        ->and((float) $production->last_weight)->toBe(4.66)
        ->and($production->send_to_merch_date?->toDateString())->toBe('2026-09-18');
});

test('faktur barang jadi import skips spk on active faktur when import date equals current delivery', function () {
    $spkNo = 'TEST-FBJ-SAMEDATE-'.Str::upper(Str::random(6));
    createDoneBarangJadiProductionForImport($spkNo);
    $user = User::factory()->create();

    importFakturBarangJadiViaPreviewAndConfirm($user, createFakturBarangJadiImportUploadForTest([
        ['IMPORT/FBJ-SAMEDATE-A/'.Str::upper(Str::random(6)), '2026-09-18', 'Workshop', 'Store', $spkNo, 'SAME-A', '4,66', '', '', ''],
    ]));

    $this->actingAs($user)
        ->postJson(route('faktur-barang-jadi.import.preview'), [
            'file' => createFakturBarangJadiImportUploadForTest([
                ['IMPORT/FBJ-SAMEDATE-B/'.Str::upper(Str::random(6)), '2026-09-18', 'Store', 'Workshop', $spkNo, 'SAME-B', '4,66', '', '', ''],
            ]),
        ])
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('summary.skippedSpkCount', 1);
});

test('faktur barang jadi import still rejects spk on active faktur when import date is not older', function () {
    $spkNo = 'TEST-FBJ-NOSKIP-'.Str::upper(Str::random(6));
    createDoneBarangJadiProductionForImport($spkNo);
    $user = User::factory()->create();

    importFakturBarangJadiViaPreviewAndConfirm($user, createFakturBarangJadiImportUploadForTest([
        ['IMPORT/FBJ-NOSKIP-A/'.Str::upper(Str::random(6)), '2026-09-18', 'Workshop', 'Store', $spkNo, 'NOSKIP-A', '4,66', '', '', ''],
    ]));

    $this->actingAs($user)
        ->postJson(route('faktur-barang-jadi.import.preview'), [
            'file' => createFakturBarangJadiImportUploadForTest([
                ['IMPORT/FBJ-NOSKIP-B/'.Str::upper(Str::random(6)), '2026-09-25', 'Store', 'Workshop', $spkNo, 'NOSKIP-B', '4,66', '', '', ''],
            ]),
        ])
        ->assertJsonPath('valid', false)
        ->assertJsonPath('errors.0.row', 2)
        ->assertJsonPath('errors.0.messages.0', "SPK {$spkNo} sudah tercantum pada faktur barang jadi aktif (tanggal pengiriman saat ini: 2026-09-18, tanggal import: 2026-09-25).");
});

test('faktur barang jadi import creates faktur for remaining spk when others are skipped', function () {
    $activeSpkNo = 'TEST-FBJ-MIX-A-'.Str::upper(Str::random(6));
    $freshSpkNo = 'TEST-FBJ-MIX-B-'.Str::upper(Str::random(6));
    createDoneBarangJadiProductionForImport($activeSpkNo);
    $fresh = createDoneBarangJadiProductionForImport($freshSpkNo);
    $docNo = 'IMPORT/FBJ-MIX/'.Str::upper(Str::random(6));
    $user = User::factory()->create();

    importFakturBarangJadiViaPreviewAndConfirm($user, createFakturBarangJadiImportUploadForTest([
        ['IMPORT/FBJ-MIX-A/'.Str::upper(Str::random(6)), '2026-09-18', 'Workshop', 'Store', $activeSpkNo, '', '4,66', '', '', ''],
    ]));

    importFakturBarangJadiViaPreviewAndConfirm($user, createFakturBarangJadiImportUploadForTest([
        [$docNo, '2026-09-10', 'Workshop', 'Store', $activeSpkNo, '', '4,66', '', '', ''],
        [$docNo, '2026-09-10', 'Workshop', 'Store', $freshSpkNo, '', '3,00', '', '', ''],
    ]));

    $receipt = SerahTerimaFakturBarangJadi::query()->where('doc_no', $docNo)->first();

    expect($receipt)->not->toBeNull()
        ->and($receipt->spk_row_ids)->toBe([(int) $fresh->row_id])
        ->and($receipt->jumlah_spk)->toBe(1);
});

test('faktur barang jadi import rejects invalid spreadsheet headers', function () {
    Storage::disk('local')->makeDirectory('framework/testing');
    $relativePath = 'framework/testing/invalid-faktur-bj-import.xlsx';
    $path = Storage::disk('local')->path($relativePath);
    IOFactory::createWriter(
        tap(new Spreadsheet, function (Spreadsheet $spreadsheet): void {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->fromArray(['Salah', 'Header'], null, 'A1');
        }),
        'Xlsx',
    )->save($path);

    $file = new UploadedFile(
        $path,
        'invalid-faktur-bj-import.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $this->actingAs(User::factory()->create())
        ->postJson(route('faktur-barang-jadi.import.preview'), [
            'file' => $file,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});
