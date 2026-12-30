<?php

use Tests\TestCase;

uses(TestCase::class);

test('shell header active menu uses thick brand underline', function () {
    $shell = file_get_contents(resource_path('css/fiori-shell.css'));

    expect($shell)->not->toBeFalse()
        ->and($shell)->toContain('.appNavItem.is-active {')
        ->and($shell)->toContain('box-shadow: inset 0 -4px 0 var(--sap-fiori-brand, #0070f2);');
});

test('shell header profile slot shows logout confirmation without settings button', function () {
    $header = file_get_contents(resource_path('js/components/fiori/app-shell-header.tsx'));

    expect($header)->not->toBeFalse()
        ->and($header)->not->toContain('shellSettingsBtn')
        ->and($header)->not->toContain('action-settings')
        ->and($header)->toContain('icon={journeyDepartIcon}')
        ->and($header)->toContain('journey-depart.js')
        ->and($header)->toContain('isLogoutDialogOpen')
        ->and($header)->toContain('setIsLogoutDialogOpen(true)')
        ->and($header)->toContain('confirmLogout')
        ->and($header)->toContain('Keluar dari aplikasi?')
        ->and($header)->toContain('logout.url()')
        ->and($header)->not->toContain('isProfileMenuOpen');
});

test('module navigation is rendered inside the shell header', function () {
    $header = file_get_contents(resource_path('js/components/fiori/app-shell-header.tsx'));

    expect($header)->not->toBeFalse()
        ->and($header)->toContain('appNav--header')
        ->and($header)->toContain('shellHeaderMain')
        ->and($header)->not->toContain('<nav className="appNav" aria-label="Menu modul">');
});

test('shell header brand text is black', function () {
    $shell = file_get_contents(resource_path('css/fiori-shell.css'));
    $header = file_get_contents(resource_path('js/components/fiori/app-shell-header.tsx'));

    expect($shell)->not->toBeFalse()
        ->and($header)->not->toBeFalse()
        ->and($header)->toContain('shellBrandText')
        ->and($shell)->toContain(".shellBrandText {\n    font-size: 0.7rem;\n    font-weight: 600;\n    letter-spacing: 0.02em;\n    color: #000;\n    white-space: nowrap;\n}");
});

test('shell header has no brand blue bottom border', function () {
    $shell = file_get_contents(resource_path('css/fiori-shell.css'));

    expect($shell)->not->toBeFalse()
        ->and($shell)->toContain('--shell-header-bottom-border-width: 0.125rem;')
        ->and($shell)->toContain('--shell-header-bottom-border-color: var(--sapPageHeader_BorderColor, #d9d9d9);')
        ->and($shell)->toContain('border-bottom: var(--shell-header-bottom-border-width) solid')
        ->and($shell)->toContain('var(--shell-header-bottom-border-color);')
        ->and($shell)->not->toContain('0 4px 14px rgba(15, 23, 42, 0.14)')
        ->and($shell)->not->toContain('border-bottom: 5px solid var(--sap-fiori-brand, #0070f2);')
        ->and($shell)->toContain('height: calc(100% - 4.25rem);');
});

test('shell header account area uses brand blue background', function () {
    $shell = file_get_contents(resource_path('css/fiori-shell.css'));
    $assets = file_get_contents(resource_path('js/lib/ui5-shell-assets.ts'));

    expect($shell)->not->toBeFalse()
        ->and($assets)->not->toBeFalse()
        ->and($shell)->toContain('.shellHeaderWrap::after')
        ->and($shell)->toContain('--sapPageHeader_BorderColor: transparent;')
        ->and($shell)->toContain(".shellHeaderWrap ui5-shellbar {\n    position: relative;\n    z-index: 1;\n    width: 100%;\n    max-height: var(--shell-header-height);\n    background: transparent;\n    box-shadow: none;\n    --sapShellColor: transparent;\n    --sapPageHeader_BorderColor: transparent;\n}")
        ->and($shell)->toContain('background: var(--sap-fiori-brand, #0070f2);')
        ->and($shell)->toContain('.shellHeaderEnd::after')
        ->and($shell)->toContain('--shell-header-actions-blue-width')
        ->and($shell)->toContain(".shellUserMeta {\n    position: relative;\n    z-index: 1;\n    display: flex;\n    flex-direction: column;\n    align-items: flex-end;\n    justify-content: center;\n    align-self: stretch;\n    gap: 0.1rem;\n    padding-inline: 0.85rem 0.75rem;\n    line-height: 1.2;\n    white-space: nowrap;\n    flex-shrink: 0;\n    background: transparent;\n}")
        ->and($shell)->toContain('.shellGreeting {'."\n".'    font-size: 0.8125rem;'."\n".'    font-weight: 600;'."\n".'    color: #fff;')
        ->and($assets)->toContain('--sapShellColor: transparent;')
        ->and($assets)->toContain('--sapPageHeader_BorderColor: transparent;')
        ->and($assets)->toContain('--sapContent_IconColor: #fff;')
        ->and($assets)->toContain('.ui5-shellbar-action-button')
        ->and($shell)->toContain('.shellHeaderWrap ui5-shellbar ui5-button')
        ->and($shell)->toContain('--sapContent_IconColor: #fff;')
        ->and($shell)->not->toContain('.shellSettingsBtn')
        ->and($shell)->not->toContain('--shell-header-logout-icon-color')
        ->and($shell)->toContain('.shellLogoutDialogUser');
});

test('spk index toolbar links to reparasi list beside tanda terima', function () {
    $index = file_get_contents(resource_path('js/pages/spk/index.tsx'));

    expect($index)->not->toBeFalse()
        ->and($index)->toContain('SPK Reparasi')
        ->and($index)->toContain('reparasiIndex.url()')
        ->and($index)->toContain('spkReceiptPrintBtn');
});

test('production process modules are grouped under produksi dropdown', function () {
    $config = file_get_contents(resource_path('js/components/fiori/nav-config.ts'));

    expect($config)->not->toBeFalse();

    preg_match(
        '/export const defaultModuleNavItems: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $moduleNav,
    );
    preg_match(
        '/export const defaultProduksiSubmenus: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $produksi,
    );
    preg_match(
        '/export const defaultPostSpkDropdowns: ShellNavDropdown\[\] = \[(.*?)\];/s',
        (string) $config,
        $postSpk,
    );

    $moduleBlock = $moduleNav[1] ?? '';
    $produksiBlock = $produksi[1] ?? '';

    expect($moduleBlock)->not->toContain('JewelCAD')
        ->and($moduleBlock)->not->toContain('Poles Chrome')
        ->and($moduleBlock)->toContain("'SPK Diamond'")
        ->and($moduleBlock)->toContain('spkDiamondIndex.url()')
        ->and($postSpk[1] ?? '')->toContain("'produksi'")
        ->and($postSpk[1] ?? '')->toContain("'Produksi'")
        ->and($postSpk[1] ?? '')->toContain('defaultProduksiSubmenus')
        ->and($produksiBlock)->toContain('jewelCadIndex.url()')
        ->and($produksiBlock)->toContain('polesChromeIndex.url()');
});

test('modifikasi barang jadi is nested under pengerjaan lanjutan submenu', function () {
    $config = file_get_contents(resource_path('js/components/fiori/nav-config.ts'));

    expect($config)->not->toBeFalse();

    preg_match(
        '/export const defaultModuleNavItems: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $moduleNav,
    );
    preg_match(
        '/export const defaultPengerjaanLanjutanSubmenus: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $pengerjaanLanjutan,
    );
    preg_match(
        '/export const defaultTrailingDropdowns: ShellNavDropdown\[\] = \[(.*?)\];/s',
        (string) $config,
        $trailing,
    );

    expect($moduleNav[1] ?? '')->not->toContain('Modifikasi Barang Jadi')
        ->and($moduleNav[1] ?? '')->toContain("'SPK'")
        ->and($moduleNav[1] ?? '')->not->toContain('SPK Reparasi')
        ->and($moduleNav[1] ?? '')->not->toContain('reparasiIndex.url()')
        ->and($pengerjaanLanjutan[1] ?? '')->toContain('Modifikasi Barang Jadi')
        ->and($pengerjaanLanjutan[1] ?? '')->not->toContain('Reparasi')
        ->and($pengerjaanLanjutan[1] ?? '')->toContain('Penambahan Chain')
        ->and($trailing[1] ?? '')->not->toContain('pengerjaan-lanjutan')
        ->and($trailing[1] ?? '')->not->toContain('Pengerjaan Lanjutan');
});

test('inventory submenu lists stock and transaction items in order', function () {
    $config = file_get_contents(resource_path('js/components/fiori/nav-config.ts'));

    expect($config)->not->toBeFalse();

    preg_match(
        '/export const defaultInventorySubmenus: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $inventory,
    );

    $block = $inventory[1] ?? '';

    expect($block)->toContain("'Stok Batu Dossier'")
        ->and($block)->toContain("'Transaksi Batu Dossier'")
        ->and($block)->toContain("'Stok Batu Mikro'")
        ->and($block)->toContain("'Stok Bahan Emas'")
        ->and($block)->toContain("'Stok Rantai'")
        ->and($block)->toContain("'Stok Komponen'")
        ->and($block)->toContain("'Transaksi Batu Mikro'")
        ->and($block)->not->toContain("'SPK Diamond'")
        ->and($block)->toContain("'Transaksi Bahan Emas'")
        ->and($block)->toContain("'Transaksi Rantai'")
        ->and($block)->toContain("'Transaksi Komponen'")
        ->and($block)->not->toContain('Log Transaksi Chain')
        ->and($block)->not->toContain('Log Transaksi Komponen');

    $labels = [];
    preg_match_all("/text: '([^']+)'/", $block, $matches);

    foreach ($matches[1] ?? [] as $label) {
        $labels[] = $label;
    }

    expect($labels)->toContain('Rangka')
        ->and($labels)->toContain('Stok Rangka')
        ->and($labels)->toContain('Batu')
        ->and($labels)->toContain('Emas')
        ->and($labels)->toContain('Rantai & Komponen');

    expect($block)->toContain("text: 'Batu'")
        ->and($block)->toContain("text: 'Emas'")
        ->and($block)->toContain("text: 'Rantai & Komponen'")
        ->and($block)->not->toContain('Pembelian Batu')
        ->and($block)->not->toContain('section:')
        ->and($block)->not->toContain('Faktur Barang Jadi')
        ->and($block)->toContain("text: 'Barang Jadi'");
});

test('faktur barang jadi is grouped under faktur dropdown', function () {
    $config = file_get_contents(resource_path('js/components/fiori/nav-config.ts'));

    expect($config)->not->toBeFalse();

    preg_match(
        '/export const defaultFakturSubmenus: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $faktur,
    );
    preg_match(
        '/export const defaultTrailingDropdowns: ShellNavDropdown\[\] = \[(.*?)\];/s',
        (string) $config,
        $trailing,
    );

    expect($faktur[1] ?? '')->toContain('Faktur Barang Jadi')
        ->and($faktur[1] ?? '')->toContain('fakturBarangJadiIndex.url()')
        ->and($trailing[1] ?? '')->toContain("'faktur'")
        ->and($trailing[1] ?? '')->toContain("'Delivery'")
        ->and($trailing[1] ?? '')->toContain('defaultFakturSubmenus');
});

test('process report pages are listed under analytics submenu', function () {
    $config = file_get_contents(resource_path('js/components/fiori/nav-config.ts'));

    expect($config)->not->toBeFalse();

    preg_match(
        '/export const defaultAnalyticsSubmenus: ShellNavItem\[\] = \[(.*?)\];/s',
        (string) $config,
        $analytics,
    );

    expect($analytics[1] ?? '')->toContain('Yearly KPI')
        ->and($analytics[1] ?? '')->toContain('yearlyKpi.url()')
        ->and($analytics[1] ?? '')->toContain('Laporan Coran')
        ->and($analytics[1] ?? '')->toContain('coranReport.url()')
        ->and($analytics[1] ?? '')->toContain('Laporan Finishing')
        ->and($analytics[1] ?? '')->toContain('finishingReport.url()')
        ->and($analytics[1] ?? '')->toContain('Laporan Poles Rangka')
        ->and($analytics[1] ?? '')->toContain('polesRangkaReport.url()')
        ->and($analytics[1] ?? '')->toContain('Laporan Poles Chrome')
        ->and($analytics[1] ?? '')->toContain('polesChromeReport.url()');
});
