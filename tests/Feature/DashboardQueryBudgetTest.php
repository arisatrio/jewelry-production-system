<?php

use Illuminate\Support\Facades\DB;

test('home dashboard stays within query budget on first paint', function () {
    $count = 0;

    DB::listen(function () use (&$count): void {
        $count++;
    });

    $this->get(route('home'))->assertOk();

    expect($count)->toBeLessThan(75);
});

test('home dashboard defers shrink by process detail on first paint', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('analytics.shrink.totalShrink')
            ->has('analytics.shrink.okCount')
            ->has('analytics.shrink.nokCount')
            ->where('analytics.shrink.byProcess', [])
        );
});

test('home dashboard initial paint does not register deferred list props', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->missing('analytics.statusLists')
            ->missing('analytics.todayLists')
            ->missing('analytics.chartLists')
        );
});
