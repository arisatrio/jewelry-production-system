<?php

use App\Repositories\SpkProcessDateRepository;
use App\Repositories\ThirdConnectionSchema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

test('process date repository memoizes repeated table and spk lookups', function () {
    $schema = new ThirdConnectionSchema;

    if (! $schema->hasTable('diamondmounting') || ! $schema->hasColumn('diamondmounting', 'spk_id')) {
        expect(true)->toBeTrue();

        return;
    }

    $queries = 0;

    DB::connection('third')->listen(function () use (&$queries): void {
        $queries++;
    });

    $repository = app(SpkProcessDateRepository::class);

    $repository->latestDatesForSpks('diamondmounting', [6522]);
    $afterFirst = $queries;

    $repository->latestDatesForSpks('diamondmounting', [6522]);

    expect($queries)->toBe($afterFirst);
});
