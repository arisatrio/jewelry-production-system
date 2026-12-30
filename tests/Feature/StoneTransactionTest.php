<?php

use App\Support\StoneLedger;
use App\Support\StoneTransactionLogExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    foreach (['msperiod', 'msstone', 'mstranstype', 'trstone'] as $table) {
        if (! Schema::connection('third')->hasTable($table)) {
            $this->markTestSkipped("Table {$table} is not available.");
        }
    }

    DB::connection('third')->beginTransaction();
});

afterEach(function () {
    $connection = DB::connection('third');

    if ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }
});

function createStoneForTransactionTest(): int
{
    return (int) DB::connection('third')
        ->table('msstone')
        ->insertGetId([
            'name' => 'Stone Transaction Test '.Str::uuid(),
            'is_deleted' => 0,
        ]);
}

function activeStonePeriodIdForTransactionTest(): int
{
    return (int) DB::connection('third')
        ->table('msperiod')
        ->where('is_active', 'YES')
        ->where('is_deleted', 0)
        ->value('row_id');
}

/**
 * @param  array<string, mixed>  $overrides
 */
function createStoneTransactionForTest(int $stoneId, array $overrides = []): int
{
    return (int) DB::connection('third')
        ->table('trstone')
        ->insertGetId([
            'period_id' => activeStonePeriodIdForTransactionTest(),
            'transtype_id' => StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
            'ref_row_id' => 0,
            'stone_id' => $stoneId,
            'spk_id' => 0,
            'pcs' => 10,
            'crt' => '0.1000',
            'txt' => null,
            'notes' => null,
            'is_used' => 0,
            'is_deleted' => 0,
            'created_date' => '2026-09-09 10:00:00',
            'created_by' => 'tester',
            'modified_date' => '2026-09-09 10:00:00',
            'modified_by' => 'tester',
            'deleted_date' => null,
            'deleted_by' => null,
            ...$overrides,
        ]);
}

test('stone transaction index lists transaction types and calculates signed total', function () {
    $stoneId = createStoneForTransactionTest();
    createStoneTransactionForTest($stoneId, [
        'transtype_id' => 7,
        'pcs' => 10,
    ]);
    createStoneTransactionForTest($stoneId, [
        'transtype_id' => StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
        'pcs' => 3,
    ]);

    $stoneName = DB::connection('third')
        ->table('msstone')
        ->where('row_id', $stoneId)
        ->value('name');

    $this->get(route('inventory.stone-transactions.index', [
        'search' => $stoneName,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('inventory/transaksi-batu/index')
            ->where('filters.per_page', 50)
            ->where('filters.sort', 'created_date')
            ->where('filters.direction', 'desc')
            ->has('filterOptions.sort')
            ->has('transactions.data', 2)
            ->where('total', '-7')
            ->has('stoneOptions')
            ->where(
                'activePeriod.id',
                activeStonePeriodIdForTransactionTest(),
            )
        );
});

test('stone transaction index filters by event type', function () {
    $stoneId = createStoneForTransactionTest();
    createStoneTransactionForTest($stoneId, [
        'transtype_id' => StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
        'pcs' => 5,
    ]);
    createStoneTransactionForTest($stoneId, [
        'transtype_id' => 7,
        'pcs' => 2,
    ]);

    $stoneName = DB::connection('third')
        ->table('msstone')
        ->where('row_id', $stoneId)
        ->value('name');

    $this->get(route('inventory.stone-transactions.index', [
        'search' => $stoneName,
        'event_type' => StoneLedger::TRANSACTION_EVENT_OUT,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('transactions.data', 1)
            ->where('filters.event_type', StoneLedger::TRANSACTION_EVENT_OUT)
        );
});

test('stone transaction index sorts by stone name ascending', function () {
    $stoneA = createStoneForTransactionTest();
    $stoneB = createStoneForTransactionTest();
    createStoneTransactionForTest($stoneA, [
        'created_date' => '2026-09-09 12:00:00',
    ]);
    createStoneTransactionForTest($stoneB, [
        'created_date' => '2026-09-09 11:00:00',
    ]);

    $nameA = DB::connection('third')
        ->table('msstone')
        ->where('row_id', $stoneA)
        ->value('name');
    $nameB = DB::connection('third')
        ->table('msstone')
        ->where('row_id', $stoneB)
        ->value('name');

    $names = collect([$nameA, $nameB])->sort()->values();

    $this->get(route('inventory.stone-transactions.index', [
        'search' => 'Stone Transaction Test',
        'sort' => 'stone',
        'direction' => 'asc',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.sort', 'stone')
            ->where('filters.direction', 'asc')
            ->where('transactions.data.0.stone', $names[0])
        );
});

test('stone transaction index filters by created date', function () {
    $stoneId = createStoneForTransactionTest();
    createStoneTransactionForTest($stoneId, [
        'created_date' => '2026-08-31 23:59:59',
    ]);
    createStoneTransactionForTest($stoneId, [
        'created_date' => '2026-09-09 10:00:00',
    ]);

    $stoneName = DB::connection('third')
        ->table('msstone')
        ->where('row_id', $stoneId)
        ->value('name');

    $this->get(route('inventory.stone-transactions.index', [
        'search' => $stoneName,
        'date_from' => '2026-09-01',
        'date_to' => '2026-09-30',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('transactions.data', 1)
            ->where('total', '10')
        );
});

test('stone addition and deduction append the correct legacy transaction types', function (
    string $kind,
    int $transactionTypeId,
) {
    $stoneId = createStoneForTransactionTest();

    if ($kind === 'deduction') {
        createStoneTransactionForTest($stoneId, [
            'transtype_id' => StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
            'pcs' => 20,
            'crt' => '0.2000',
        ]);
    }

    $this->post(route('inventory.stone-transactions.store'), [
        'transaction_kind' => $kind,
        'stone_id' => $stoneId,
        'pcs' => '12',
        'crt' => '0.0500',
        'notes' => 'Adjustment test',
    ])->assertRedirect();

    $transaction = DB::connection('third')
        ->table('trstone')
        ->where('stone_id', $stoneId)
        ->where('transtype_id', $transactionTypeId)
        ->orderByDesc('row_id')
        ->first();

    expect($transaction)->not->toBeNull()
        ->and((int) $transaction->transtype_id)->toBe($transactionTypeId)
        ->and((int) $transaction->period_id)->toBe(activeStonePeriodIdForTransactionTest())
        ->and((int) $transaction->ref_row_id)->toBe(0)
        ->and((int) $transaction->spk_id)->toBe(0)
        ->and((int) $transaction->pcs)->toBe(12)
        ->and((float) $transaction->crt)->toBe(0.05)
        ->and($transaction->notes)->toBe('Adjustment test');
})->with([
    'addition' => [
        'addition',
        StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
    ],
    'deduction' => [
        'deduction',
        StoneLedger::DEDUCTION_TRANSACTION_TYPE_ID,
    ],
]);

test('stone deduction rejects pcs above available stock', function () {
    $stoneId = createStoneForTransactionTest();
    createStoneTransactionForTest($stoneId, [
        'transtype_id' => StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
        'pcs' => 5,
        'crt' => '0.0500',
    ]);

    $this->post(route('inventory.stone-transactions.store'), [
        'transaction_kind' => 'deduction',
        'stone_id' => $stoneId,
        'pcs' => '6',
        'crt' => '0.0100',
    ])->assertSessionHasErrors(['pcs']);
});

test('stone transaction store validates stone pcs and note length', function () {
    $this->post(route('inventory.stone-transactions.store'), [
        'transaction_kind' => 'addition',
        'stone_id' => 999999999,
        'pcs' => '0',
        'notes' => str_repeat('a', 101),
    ])
        ->assertSessionHasErrors([
            'stone_id',
            'pcs',
            'crt',
            'notes',
        ]);
});

test('stone transaction export downloads filtered rows', function () {
    $stoneId = createStoneForTransactionTest();
    createStoneTransactionForTest($stoneId, [
        'transtype_id' => StoneLedger::ADDITION_TRANSACTION_TYPE_ID,
        'pcs' => 3,
    ]);

    $stoneName = DB::connection('third')
        ->table('msstone')
        ->where('row_id', $stoneId)
        ->value('name');

    Excel::fake();

    $this->get(route('inventory.stone-transactions.export', [
        'search' => $stoneName,
        'event_type' => StoneLedger::TRANSACTION_EVENT_ENTRY,
    ]))->assertOk();

    $expectedFileName = 'log-transaksi-batu-mikro-penambahan-'
        .Str::slug(Str::limit((string) $stoneName, 40, ''))
        .'.xlsx';

    Excel::assertDownloaded(
        $expectedFileName,
        function (StoneTransactionLogExport $export): bool {
            expect($export->headings())->toContain('Tanggal', 'Jenis', 'Batu')
                ->and($export->array())->toHaveCount(1)
                ->and($export->array()[0][0])->toBe('2026-09-09');

            return true;
        },
    );
});

test('stone transaction export rejects invalid date range', function () {
    $this->get(route('inventory.stone-transactions.export', [
        'date_from' => '2026-10-10',
        'date_to' => '2026-10-01',
    ]))->assertSessionHasErrors('date_to');
});
