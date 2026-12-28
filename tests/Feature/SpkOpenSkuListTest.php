<?php

use App\Models\Production;
use App\Models\SkuMaster;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('spk open by sku list validates sku_id', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('spk.open-by-sku'))
        ->assertUnprocessable();
});

test('spk open by sku list returns open spk with the same sku', function () {
    $sku = SkuMaster::factory()->create();
    $user = User::factory()->create();

    $open = Production::factory()->create([
        'sku_id' => $sku->id,
        'status' => 'SPK010',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    Production::factory()->create([
        'sku_id' => $sku->id,
        'status' => 'SPK010',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('spk.open-by-sku', ['sku_id' => $sku->id]))
        ->assertOk()
        ->assertJsonPath('label', 'SPK OPEN dengan SKU sama');

    expect($response->json('meta.total'))->toBe(2);
    expect(collect($response->json('data'))->pluck('produksiNo')->all())
        ->toContain($open->spk_no);
});

test('spk open by sku list excludes current spk row', function () {
    $sku = SkuMaster::factory()->create();
    $user = User::factory()->create();

    $current = Production::factory()->create([
        'sku_id' => $sku->id,
        'status' => 'SPK010',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    $other = Production::factory()->create([
        'sku_id' => $sku->id,
        'status' => 'SPK010',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('spk.open-by-sku', [
            'sku_id' => $sku->id,
            'except_row_id' => $current->row_id,
        ]))
        ->assertOk();

    expect($response->json('meta.total'))->toBe(1);
    expect($response->json('data.0.produksiNo'))->toBe($other->spk_no);
});

test('spk open by sku list excludes spk that is done barang jadi', function () {
    $sku = SkuMaster::factory()->create();
    $user = User::factory()->create();

    $doneBarangJadi = Production::factory()->create([
        'sku_id' => $sku->id,
        'spk_type' => 'Stock',
        'status' => 'SPK010',
        'last_process' => 'Poles Chrome',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    if (DB::connection('third')->getSchemaBuilder()->hasTable('polishfinishedgood')) {
        DB::connection('third')->table('polishfinishedgood')->insert([
            'doc_no' => 'TEST-OPEN-SKU-'.$doneBarangJadi->row_id,
            'process_name' => 'Poles Chrome',
            'spk_id' => $doneBarangJadi->row_id,
            'status' => 'PFGDONE',
            'is_deleted' => 0,
            'created_date' => now(),
            'created_by' => 'system',
        ]);
    }

    $open = Production::factory()->create([
        'sku_id' => $sku->id,
        'status' => 'SPK010',
        'is_inprocess' => 1,
        'is_deleted' => 0,
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('spk.open-by-sku', ['sku_id' => $sku->id]))
        ->assertOk();

    expect($response->json('meta.total'))->toBe(1);
    expect($response->json('data.0.produksiNo'))->toBe($open->spk_no);
});
