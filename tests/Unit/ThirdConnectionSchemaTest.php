<?php

use App\Repositories\ThirdConnectionSchema;
use App\Support\LegacyConnectionSchemaManifest;
use Tests\TestCase;

uses(TestCase::class);
use Illuminate\Support\Facades\DB;

test('third connection schema uses manifest without information_schema queries', function () {
    $path = sys_get_temp_dir().'/third-schema-test-'.uniqid('', true).'.php';

    config([
        'database.connections.third.database' => 'test_third_db',
        'database.legacy_schema_manifests.third' => $path,
    ]);

    LegacyConnectionSchemaManifest::writeManifestFile($path, [
        'connection' => 'third',
        'database' => 'test_third_db',
        'generated_at' => now()->toIso8601String(),
        'columns' => [
            'spk' => ['row_id', 'spk_no', 'status'],
        ],
    ]);

    $schemaChecks = 0;

    DB::listen(function ($query) use (&$schemaChecks): void {
        if (
            str_contains($query->sql, 'information_schema.tables')
            || str_contains($query->sql, 'information_schema.columns')
        ) {
            $schemaChecks++;
        }
    });

    $schema = new ThirdConnectionSchema;

    expect($schema->hasTable('spk'))->toBeTrue()
        ->and($schema->hasColumn('spk', 'spk_no'))->toBeTrue()
        ->and($schema->hasColumn('spk', 'missing_column'))->toBeFalse()
        ->and($schema->hasTable('missing_table'))->toBeFalse()
        ->and($schemaChecks)->toBe(0);

    @unlink($path);
});

test('third connection schema memoizes hasTable per request', function () {
    config(['database.legacy_schema_manifests.third' => storage_path('framework/missing-third.manifest.php')]);
    $schemaChecks = 0;

    DB::listen(function ($query) use (&$schemaChecks): void {
        if (str_contains($query->sql, 'information_schema.tables')) {
            $schemaChecks++;
        }
    });

    $schema = new ThirdConnectionSchema;

    $schema->hasTable('spk');
    $schema->hasTable('spk');

    expect($schemaChecks)->toBe(1);
});

test('third connection schema loads column listing once per table', function () {
    config(['database.legacy_schema_manifests.third' => storage_path('framework/missing-third.manifest.php')]);

    $columnChecks = 0;

    DB::listen(function ($query) use (&$columnChecks): void {
        if (str_contains($query->sql, 'information_schema.columns')) {
            $columnChecks++;
        }
    });

    $schema = new ThirdConnectionSchema;

    $schema->hasColumn('spk', 'spk_no');
    $schema->hasColumn('spk', 'status');
    $schema->hasColumn('spk', 'gold_weight');

    expect($columnChecks)->toBe(1);
});
