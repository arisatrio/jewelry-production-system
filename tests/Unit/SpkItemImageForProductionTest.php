<?php

use App\Models\Production;
use App\Models\SkuMaster;
use App\Models\SkuPrefixCategory;
use App\Support\SpkItemImageUrl;
use Tests\TestCase;

uses(TestCase::class);

test('spk item image url repairs stale bare file name using sku design url', function () {
    $category = SkuPrefixCategory::query()->active()->orderBy('id')->first()
        ?? SkuPrefixCategory::query()->create([
            'category' => 'TEST '.fake()->unique()->lexify('????'),
            'prefix' => strtoupper(fake()->unique()->lexify('???')),
            'usage_count' => 0,
            'is_active' => 1,
        ]);

    $designUrl = 'https://cdn.example.com/design.png';
    $sku = SkuMaster::factory()->create([
        'category_prefix_id' => $category->id,
        'design_image' => $designUrl,
        'image_filename' => 'stale-basename.jpg',
    ]);

    $production = Production::factory()->create([
        'sku_id' => $sku->id,
        'file_name' => 'stale-basename.jpg',
    ]);

    expect(SpkItemImageUrl::forProduction($production))->toBe($designUrl);

    $production->delete();
    $sku->delete();
});

test('spk item image url prefers sku when spk file name resolves to different url', function () {
    $category = SkuPrefixCategory::query()->active()->orderBy('id')->first()
        ?? SkuPrefixCategory::query()->create([
            'category' => 'TEST '.fake()->unique()->lexify('????'),
            'prefix' => strtoupper(fake()->unique()->lexify('???')),
            'usage_count' => 0,
            'is_active' => 1,
        ]);

    $skuUrl = 'https://cdn.example.com/design.png';
    $sku = SkuMaster::factory()->create([
        'category_prefix_id' => $category->id,
        'design_image' => $skuUrl,
    ]);

    $production = Production::factory()->create([
        'sku_id' => $sku->id,
        'file_name' => 'wrong-basename.jpg',
    ]);

    expect(SpkItemImageUrl::forProduction($production))->toBe($skuUrl);

    $production->delete();
    $sku->delete();
});

test('spk item image url keeps uploaded production file over sku', function () {
    config(['spk.production_image_base_url' => 'https://storage.googleapis.com/system-mahakarya/produksi/']);

    $category = SkuPrefixCategory::query()->active()->orderBy('id')->first()
        ?? SkuPrefixCategory::query()->create([
            'category' => 'TEST '.fake()->unique()->lexify('????'),
            'prefix' => strtoupper(fake()->unique()->lexify('???')),
            'usage_count' => 0,
            'is_active' => 1,
        ]);

    $sku = SkuMaster::factory()->create([
        'category_prefix_id' => $category->id,
        'design_image' => 'https://cdn.example.com/design.png',
    ]);

    $production = Production::factory()->create([
        'sku_id' => $sku->id,
        'file_name' => '1735123456.jpg',
    ]);

    expect(SpkItemImageUrl::forProduction($production))
        ->toBe('https://storage.googleapis.com/system-mahakarya/produksi/1735123456.jpg');

    $production->delete();
    $sku->delete();
});
