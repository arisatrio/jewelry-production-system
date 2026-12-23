<?php

use App\Support\SpkDashboardAnalytics;
use Illuminate\Support\Facades\DB;

test('dashboard spk list returns rows for a valid key', function () {
    $this->getJson(route('dashboard.spk-list', [
        'key' => 'draft',
        'month' => now()->format('Y-m'),
    ]))
        ->assertOk()
        ->assertJsonPath('key', 'draft')
        ->assertJsonStructure(['key', 'rows']);
});

test('dashboard spk list rejects unknown keys', function () {
    $this->getJson(route('dashboard.spk-list', [
        'key' => 'not-a-real-bucket',
        'month' => now()->format('Y-m'),
    ]))
        ->assertUnprocessable();
});

test('dashboard spk list accepts every configured bucket key', function () {
    foreach (SpkDashboardAnalytics::DASHBOARD_LIST_KEYS as $key) {
        $this->getJson(route('dashboard.spk-list', [
            'key' => $key,
            'month' => now()->format('Y-m'),
        ]))
            ->assertOk()
            ->assertJsonPath('key', $key);
    }
});

test('single dashboard spk list request stays within query budget', function () {
    $count = 0;

    DB::listen(function () use (&$count): void {
        $count++;
    });

    $this->getJson(route('dashboard.spk-list', [
        'key' => 'inProgress',
        'month' => now()->format('Y-m'),
    ]))->assertOk();

    expect($count)->toBeLessThan(80);
});
