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
