<?php

use Tests\TestCase;

uses(TestCase::class);

test('inertia progress bar uses the brand blue', function () {
    $app = file_get_contents(resource_path('js/app.tsx'));
    $shell = file_get_contents(resource_path('css/fiori-shell.css'));

    expect($app)->not->toBeFalse()
        ->and($shell)->not->toBeFalse();

    preg_match('/--sap-fiori-brand:\s*(#[0-9a-fA-F]{6})/', $shell, $brandMatch);
    preg_match("/progress:\s*\{\s*color:\s*'([^']+)'/", $app, $progressMatch);

    expect($brandMatch[1] ?? null)->toBe('#0070f2')
        ->and($progressMatch[1] ?? null)->toBe($brandMatch[1]);
});
