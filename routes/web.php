<?php

use App\Http\Controllers\CoranController;
use App\Http\Controllers\CraftsmanPerformanceDashboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiamondCrtMatrixController;
use App\Http\Controllers\DiamondDossierController;
use App\Http\Controllers\DiamondDossierTransactionController;
use App\Http\Controllers\DiamondMountingController;
use App\Http\Controllers\FakturBarangJadiController;
use App\Http\Controllers\FinishingController;
use App\Http\Controllers\FinishingShrinkAllowanceController;
use App\Http\Controllers\GoldMaterialTransactionController;
use App\Http\Controllers\InventoryBarangJadiController;
use App\Http\Controllers\JewelCadRequestController;
use App\Http\Controllers\MaterialGoldController;
use App\Http\Controllers\MaterialYieldDashboardController;
use App\Http\Controllers\MicroStoneController;
use App\Http\Controllers\MsChainController;
use App\Http\Controllers\MsComponentController;
use App\Http\Controllers\MsCraftsmanController;
use App\Http\Controllers\MsItemController;
use App\Http\Controllers\MsItemVarianceController;
use App\Http\Controllers\MsItemVarianceStoneController;
use App\Http\Controllers\PolishFinishedGoodController;
use App\Http\Controllers\PolishFrameController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\ResinController;
use App\Http\Controllers\ShopFloorDashboardController;
use App\Http\Controllers\SkuMasterController;
use App\Http\Controllers\SkuOutputDashboardController;
use App\Http\Controllers\SpkChainStockController;
use App\Http\Controllers\SpkComponentStockController;
use App\Http\Controllers\SpkDiamondController;
use App\Http\Controllers\SpkProcessSlaController;
use App\Http\Controllers\SpkStonePurchaseController;
use App\Http\Controllers\SpkStoneStockController;
use App\Http\Controllers\StokRangkaController;
use App\Http\Controllers\StoneTransactionController;
use App\Http\Controllers\TrxChainController;
use App\Http\Controllers\TrxComponentController;
use App\Http\Controllers\YearlyKpiDashboardController;
use App\Models\SerahTerimaFakturBarangJadi;
use App\Models\SpkComponent;
use App\Models\SpkDiamond;
use Illuminate\Support\Facades\Route;

Route::bind('spkComponent', function (string $value): SpkComponent {
    return SpkComponent::query()
        ->where('line_id', (int) $value)
        ->firstOrFail();
});

Route::bind('serahTerimaFakturBarangJadi', function (string $value): SerahTerimaFakturBarangJadi {
    return SerahTerimaFakturBarangJadi::query()->findOrFail((int) $value);
});

Route::bind('spkDiamond', function (string $value): SpkDiamond {
    return SpkDiamond::query()
        ->where('row_id', (int) $value)
        ->where('is_deleted', 0)
        ->firstOrFail();
});

Route::get('share/spk/{token}', [ProductionController::class, 'publicShare'])
    ->where('token', '[0-9]+(?:\.[0-9]+)?\.[a-f0-9]{16}')
    ->name('spk.public.share');

Route::middleware(['auth'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::redirect('dashboard', '/')->name('dashboard');
    Route::get('dashboard/cards', [DashboardController::class, 'cards'])
        ->name('dashboard.cards');
    Route::get('dashboard/spk-list', [DashboardController::class, 'spkList'])
        ->name('dashboard.spk-list');
    Route::redirect('dashboard/work-order', '/analytics/work-order');
    Route::redirect('dashboard/material-yield', '/analytics/material-yield');
    Route::get('analytics/work-order', [DashboardController::class, 'workOrder'])
        ->name('analytics.work-order');
    Route::get('analytics/shop-floor', [ShopFloorDashboardController::class, 'index'])
        ->name('analytics.shop-floor');
    Route::get('analytics/material-yield', [MaterialYieldDashboardController::class, 'index'])
        ->name('analytics.material-yield');
    Route::get('analytics/craftsman-performance', [CraftsmanPerformanceDashboardController::class, 'index'])
        ->name('analytics.craftsman-performance');
    Route::get('analytics/craftsman-performance/jobs', [CraftsmanPerformanceDashboardController::class, 'jobs'])
        ->name('analytics.craftsman-performance.jobs');
    Route::get('analytics/sku-output', [SkuOutputDashboardController::class, 'index'])
        ->name('analytics.sku-output');
    Route::get('analytics/yearly-kpi', [YearlyKpiDashboardController::class, 'index'])
        ->name('analytics.yearly-kpi');
    Route::get('reparasi', [ProductionController::class, 'reparasiIndex'])->name('reparasi.index');
    Route::get('faktur-barang-jadi', [FakturBarangJadiController::class, 'index'])
        ->name('faktur-barang-jadi.index');
    Route::get('faktur-barang-jadi/{serahTerimaFakturBarangJadi}', [FakturBarangJadiController::class, 'show'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->name('faktur-barang-jadi.show');
    Route::post('faktur-barang-jadi/{serahTerimaFakturBarangJadi}/spk', [FakturBarangJadiController::class, 'attachSpk'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->name('faktur-barang-jadi.spk.attach');
    Route::delete('faktur-barang-jadi/{serahTerimaFakturBarangJadi}/spk/{spk_row_id}', [FakturBarangJadiController::class, 'detachSpk'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->whereNumber('spk_row_id')
        ->name('faktur-barang-jadi.spk.detach');
    Route::get('faktur-barang-jadi/create', [FakturBarangJadiController::class, 'create'])
        ->name('faktur-barang-jadi.create');
    Route::get('faktur-barang-jadi/select/spks', [FakturBarangJadiController::class, 'searchSpks'])
        ->name('faktur-barang-jadi.select.spks');
    Route::get('faktur-barang-jadi/import/template', [FakturBarangJadiController::class, 'importTemplate'])
        ->name('faktur-barang-jadi.import-template');
    Route::post('faktur-barang-jadi/import/preview', [FakturBarangJadiController::class, 'importPreview'])
        ->name('faktur-barang-jadi.import.preview');
    Route::post('faktur-barang-jadi/import/confirm', [FakturBarangJadiController::class, 'importConfirm'])
        ->name('faktur-barang-jadi.import.confirm');
    Route::post('faktur-barang-jadi/import', [FakturBarangJadiController::class, 'import'])
        ->name('faktur-barang-jadi.import');
    Route::get('faktur-barang-jadi/print/receipt', [FakturBarangJadiController::class, 'receiptHistory'])
        ->name('faktur-barang-jadi.print.receipt.index');
    Route::post('faktur-barang-jadi/print/receipt', [FakturBarangJadiController::class, 'storeReceipt'])
        ->name('faktur-barang-jadi.print.receipt.store');
    Route::get('faktur-barang-jadi/print/receipt/{serahTerimaFakturBarangJadi}', [FakturBarangJadiController::class, 'printReceipt'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->name('faktur-barang-jadi.print.receipt');
    Route::delete('faktur-barang-jadi/print/receipt/{serahTerimaFakturBarangJadi}', [FakturBarangJadiController::class, 'destroyReceipt'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->name('faktur-barang-jadi.print.receipt.destroy');
    Route::post('faktur-barang-jadi/print/receipt/{serahTerimaFakturBarangJadi}/send', [FakturBarangJadiController::class, 'sendReceipt'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->name('faktur-barang-jadi.print.receipt.send');
    Route::post('faktur-barang-jadi/print/receipt/{serahTerimaFakturBarangJadi}/receive', [FakturBarangJadiController::class, 'receiveReceipt'])
        ->whereNumber('serahTerimaFakturBarangJadi')
        ->name('faktur-barang-jadi.print.receipt.receive');
    Route::post('faktur-barang-jadi/spk/{production:row_id}/foto-brj', [FakturBarangJadiController::class, 'updateFotoBrj'])
        ->name('faktur-barang-jadi.spk.foto-brj.update');
    Route::get('spk-diamond', [SpkDiamondController::class, 'index'])->name('spk-diamond.index');
    Route::get('spk-diamond/{spkDiamond}', [SpkDiamondController::class, 'show'])
        ->whereNumber('spkDiamond')
        ->name('spk-diamond.show');
    Route::get('spk-diamond/{spkDiamond}/print', [SpkDiamondController::class, 'printDocument'])
        ->whereNumber('spkDiamond')
        ->name('spk-diamond.print');
    Route::get('spk-diamond/print/receipt', [SpkDiamondController::class, 'receiptHistory'])
        ->name('spk-diamond.print.receipt.index');
    Route::post('spk-diamond/print/receipt', [SpkDiamondController::class, 'storeReceipt'])
        ->name('spk-diamond.print.receipt.store');
    Route::get('spk-diamond/print/receipt/{serahTerimaSpkDiamond}', [SpkDiamondController::class, 'printReceipt'])
        ->whereNumber('serahTerimaSpkDiamond')
        ->name('spk-diamond.print.receipt');
    Route::delete('spk-diamond/print/receipt/{serahTerimaSpkDiamond}', [SpkDiamondController::class, 'destroyReceipt'])
        ->whereNumber('serahTerimaSpkDiamond')
        ->name('spk-diamond.print.receipt.destroy');
    Route::post('spk-diamond/print/receipt/{serahTerimaSpkDiamond}/receive', [SpkDiamondController::class, 'receiveReceiptDocuments'])
        ->whereNumber('serahTerimaSpkDiamond')
        ->name('spk-diamond.print.receipt.receive');
    Route::get('spk', [ProductionController::class, 'index'])->name('spk.index');
    Route::get('spk/create-guide', [ProductionController::class, 'createGuide'])
        ->name('spk.create.guide');
    Route::redirect('spk/create/guide', '/spk/create-guide');
    Route::get('spk/create', [ProductionController::class, 'create'])->name('spk.create');
    Route::post('spk', [ProductionController::class, 'store'])->name('spk.store');
    Route::match(['get', 'post'], 'spk/print', [ProductionController::class, 'printPreview'])
        ->name('spk.print');
    Route::get('spk/print/template', [ProductionController::class, 'printTemplate'])
        ->name('spk.print.template');
    Route::get('spk/assign-sku/options', [ProductionController::class, 'assignSkuOptions'])
        ->name('spk.assign-sku.options');
    Route::post('spk/{rowId}/assign-sku', [ProductionController::class, 'assignSku'])
        ->whereNumber('rowId')
        ->name('spk.assign-sku');
    Route::post('spk/{rowId}/production-type', [ProductionController::class, 'updateProductionType'])
        ->whereNumber('rowId')
        ->name('spk.production-type.update');
    Route::get('spk/store-stock-requests', [ProductionController::class, 'storeStockRequests'])
        ->name('spk.store-stock-requests');
    Route::post('spk/store-stock-requests', [ProductionController::class, 'assignStoreStockSpk'])
        ->name('spk.store-stock-requests.assign');
    Route::get('spk/store-order-requests', [ProductionController::class, 'storeOrderRequests'])
        ->name('spk.store-order-requests');
    Route::get('spk/print/receipt', [ProductionController::class, 'receiptHistory'])
        ->name('spk.print.receipt.index');
    Route::post('spk/print/receipt', [ProductionController::class, 'storeReceipt'])
        ->name('spk.print.receipt.store');
    Route::get('spk/print/receipt/{serahTerimaSpk}', [ProductionController::class, 'printReceipt'])
        ->whereNumber('serahTerimaSpk')
        ->name('spk.print.receipt');
    Route::delete('spk/print/receipt/{serahTerimaSpk}', [ProductionController::class, 'destroyReceipt'])
        ->whereNumber('serahTerimaSpk')
        ->name('spk.print.receipt.destroy');
    Route::post('spk/spk-diamond', [ProductionController::class, 'storeSpkDiamond'])
        ->name('spk.spk-diamond.store');
    Route::post('spk/print/chain-receipt', [ProductionController::class, 'storeChainReceipt'])
        ->name('spk.print.chain-receipt.store');
    Route::post('spk/print/chain-receipt/apply-send', [ProductionController::class, 'applyChainReceiptSend'])
        ->name('spk.print.chain-receipt.apply-send');
    Route::get('spk/print/chain-receipt/{serahTerimaChain}', [ProductionController::class, 'printChainReceipt'])
        ->whereNumber('serahTerimaChain')
        ->name('spk.print.chain-receipt');
    Route::post('spk/print/component-receipt', [ProductionController::class, 'storeComponentReceipt'])
        ->name('spk.print.component-receipt.store');
    Route::post('spk/print/component-receipt/apply-send', [ProductionController::class, 'applyComponentReceiptSend'])
        ->name('spk.print.component-receipt.apply-send');
    Route::get('spk/print/component-receipt/{serahTerimaComponent}', [ProductionController::class, 'printComponentReceipt'])
        ->whereNumber('serahTerimaComponent')
        ->name('spk.print.component-receipt');
    Route::get('spk/form/{rowId}', [ProductionController::class, 'form'])
        ->whereNumber('rowId')
        ->name('spk.form');
    Route::get('spk/form/{rowId}/print', [ProductionController::class, 'print'])
        ->whereNumber('rowId')
        ->name('spk.print.show');
    Route::post('spk/form/{rowId}', [ProductionController::class, 'update'])
        ->whereNumber('rowId')
        ->name('spk.update');
    Route::post('spk/form/{rowId}/submit', [ProductionController::class, 'submit'])
        ->whereNumber('rowId')
        ->name('spk.submit');
    Route::post('spk/form/{rowId}/approve', [ProductionController::class, 'approve'])
        ->whereNumber('rowId')
        ->name('spk.approve');
    Route::post('spk/form/{rowId}/manager-approve', [ProductionController::class, 'managerApprove'])
        ->whereNumber('rowId')
        ->name('spk.manager-approve');
    Route::post('spk/form/{rowId}/reject', [ProductionController::class, 'reject'])
        ->whereNumber('rowId')
        ->name('spk.reject');
    Route::delete('spk/form/{rowId}', [ProductionController::class, 'destroy'])
        ->whereNumber('rowId')
        ->name('spk.destroy');
    Route::get('spk/select/request-orders', [ProductionController::class, 'searchRequestOrders'])
        ->name('spk.select.request-orders');
    Route::get('spk/select/reference-spks', [ProductionController::class, 'searchReferenceSpks'])
        ->name('spk.select.reference-spks');
    Route::get('spk/select/frames', [ProductionController::class, 'searchFrames'])
        ->name('spk.select.frames');
    Route::get('spk/select/suggestions', [ProductionController::class, 'searchSuggestions'])
        ->name('spk.select.suggestions');
    Route::get('spk/select/list', [ProductionController::class, 'selectList'])
        ->name('spk.select.list');
    Route::post('spk/bulk-status', [ProductionController::class, 'bulkUpdateStatus'])
        ->name('spk.bulk-status');
    Route::get('spk/status/{statusKey}', [ProductionController::class, 'showByStatus'])
        ->name('spk.show-status');
    Route::get('spk/status-list/{statusKey}', [ProductionController::class, 'statusList'])
        ->name('spk.status-list');
    Route::get('spk/open-by-sku', [ProductionController::class, 'openSkuList'])
        ->name('spk.open-by-sku');
    Route::get('spk/process-queue/{module}/{queue}', [ProductionController::class, 'processQueueList'])
        ->whereIn('module', ['jewelcad', 'resin', 'coran', 'finishing', 'poles-rangka', 'pasang-batu', 'poles-chrome'])
        ->whereIn('queue', ['pending', 'inProgress', 'completed'])
        ->name('spk.process-queue');
    Route::post('spk/stones/check-stock', [SpkStoneStockController::class, 'check'])
        ->name('spk.stones.check-stock');
    Route::get('spk/stones/{spkStone}/stock', [SpkStoneStockController::class, 'show'])
        ->whereNumber('spkStone')
        ->name('spk.stones.stock');
    Route::post('spk/stones/{spkStone}/fulfillment', [SpkStoneStockController::class, 'advanceFulfillment'])
        ->whereNumber('spkStone')
        ->name('spk.stones.fulfillment');
    Route::post('spk/stones/{spkStone}/allocations/dossier', [SpkStoneStockController::class, 'storeDossierAllocation'])
        ->whereNumber('spkStone')
        ->name('spk.stones.allocations.dossier');
    Route::post('spk/stones/{spkStone}/allocations/micro', [SpkStoneStockController::class, 'storeMicroAllocation'])
        ->whereNumber('spkStone')
        ->name('spk.stones.allocations.micro');
    Route::post('spk/stones/{spkStone}/allocations/revoke', [SpkStoneStockController::class, 'revokeAllocations'])
        ->whereNumber('spkStone')
        ->name('spk.stones.allocations.revoke');
    Route::post('spk/stones/{spkStone}/allocations/{allocationRowId}/revoke', [SpkStoneStockController::class, 'revokeAllocationItem'])
        ->whereNumber(['spkStone', 'allocationRowId'])
        ->name('spk.stones.allocations.items.revoke');
    Route::get('spk/chains/{spkChain}/allocation-units', [SpkChainStockController::class, 'allocationUnits'])
        ->whereNumber('spkChain')
        ->name('spk.chains.allocation-units');
    Route::post('spk/chains/{spkChain}/fulfillment', [SpkChainStockController::class, 'advanceFulfillment'])
        ->whereNumber('spkChain')
        ->name('spk.chains.fulfillment');
    Route::post('spk/chains/{spkChain}/revoke-allocation', [SpkChainStockController::class, 'revokeAllocation'])
        ->whereNumber('spkChain')
        ->name('spk.chains.revoke-allocation');
    Route::get('spk/components/{spkComponent}/allocation-units', [SpkComponentStockController::class, 'allocationUnits'])
        ->whereNumber('spkComponent')
        ->name('spk.components.allocation-units');
    Route::post('spk/components/{spkComponent}/fulfillment', [SpkComponentStockController::class, 'advanceFulfillment'])
        ->whereNumber('spkComponent')
        ->name('spk.components.fulfillment');
    Route::post('spk/components/{spkComponent}/revoke-allocation', [SpkComponentStockController::class, 'revokeAllocation'])
        ->whereNumber('spkComponent')
        ->name('spk.components.revoke-allocation');
    Route::get('spk/{production}', [ProductionController::class, 'show'])
        ->where('production', '.*')
        ->name('spk.show');
    Route::get('jewelcad/select/spks', [JewelCadRequestController::class, 'searchSpks'])
        ->name('jewelcad.select.spks');
    Route::get('jewelcad/spk/{rowId}', [JewelCadRequestController::class, 'spkDetail'])
        ->whereNumber('rowId')
        ->name('jewelcad.spk.detail');
    Route::put('jewelcad/spk/{rowId}', [JewelCadRequestController::class, 'syncSpk'])
        ->whereNumber('rowId')
        ->name('jewelcad.spk.sync');
    Route::post('jewelcad/{jewelcad}/submit', [JewelCadRequestController::class, 'submit'])
        ->name('jewelcad.submit');
    Route::post('jewelcad/{jewelcad}/manager-approve', [JewelCadRequestController::class, 'managerApprove'])
        ->name('jewelcad.manager-approve');
    Route::post('jewelcad/{jewelcad}/complete', [JewelCadRequestController::class, 'complete'])
        ->name('jewelcad.complete');
    Route::post('jewelcad/bulk-status', [JewelCadRequestController::class, 'bulkUpdateStatus'])
        ->name('jewelcad.bulk-status');
    Route::resource('jewelcad', JewelCadRequestController::class)
        ->parameters(['jewelcad' => 'jewelcad']);

    Route::get('resin/select/spks', [ResinController::class, 'searchSpks'])
        ->name('resin.select.spks');
    Route::post('resin/{resin}/submit', [ResinController::class, 'submit'])
        ->name('resin.submit');
    Route::post('resin/{resin}/manager-approve', [ResinController::class, 'managerApprove'])
        ->name('resin.manager-approve');
    Route::post('resin/{resin}/complete', [ResinController::class, 'complete'])
        ->name('resin.complete');
    Route::put('resin/{resin}/progress', [ResinController::class, 'updateProgress'])
        ->name('resin.update-progress');
    Route::post('resin/bulk-status', [ResinController::class, 'bulkUpdateStatus'])
        ->name('resin.bulk-status');
    Route::resource('resin', ResinController::class)
        ->parameters(['resin' => 'resin']);

    Route::get('coran/select/spks', [CoranController::class, 'searchSpks'])
        ->name('coran.select.spks');
    Route::get('coran/create', [CoranController::class, 'create'])->name('coran.create');
    Route::post('coran', [CoranController::class, 'store'])->name('coran.store');
    Route::get('coran/{coran}/edit', [CoranController::class, 'edit'])
        ->whereNumber('coran')
        ->name('coran.edit');
    Route::put('coran/{coran}', [CoranController::class, 'update'])
        ->whereNumber('coran')
        ->name('coran.update');
    Route::delete('coran/{coran}', [CoranController::class, 'destroy'])
        ->whereNumber('coran')
        ->name('coran.destroy');
    Route::post('coran/{coran}/submit', [CoranController::class, 'submit'])
        ->whereNumber('coran')
        ->name('coran.submit');
    Route::post('coran/{coran}/manager-approve', [CoranController::class, 'managerApprove'])
        ->whereNumber('coran')
        ->name('coran.manager-approve');
    Route::post('coran/{coran}/complete', [CoranController::class, 'complete'])
        ->whereNumber('coran')
        ->name('coran.complete');
    Route::get('coran/{coran}/spks', [CoranController::class, 'documentSpks'])
        ->whereNumber('coran')
        ->name('coran.spks');
    Route::post('coran/bulk-status', [CoranController::class, 'bulkUpdateStatus'])
        ->name('coran.bulk-status');
    Route::get('coran/report', [CoranController::class, 'report'])->name('coran.report');
    Route::get('coran', [CoranController::class, 'index'])->name('coran.index');
    Route::get('coran/{coran}', [CoranController::class, 'show'])
        ->whereNumber('coran')
        ->name('coran.show');

    Route::get('finishing/select/spks', [FinishingController::class, 'searchSpks'])
        ->name('finishing.select.spks');
    Route::get('finishing/export', [FinishingController::class, 'export'])->name('finishing.export');
    Route::get('finishing/report', [FinishingController::class, 'report'])->name('finishing.report');
    Route::get('finishing/create', [FinishingController::class, 'create'])->name('finishing.create');
    Route::post('finishing', [FinishingController::class, 'store'])->name('finishing.store');
    Route::get('finishing/{finishing}/edit', [FinishingController::class, 'edit'])
        ->whereNumber('finishing')
        ->name('finishing.edit');
    Route::put('finishing/{finishing}', [FinishingController::class, 'update'])
        ->whereNumber('finishing')
        ->name('finishing.update');
    Route::post('finishing/{finishing}/submit', [FinishingController::class, 'submit'])
        ->whereNumber('finishing')
        ->name('finishing.submit');
    Route::post('finishing/{finishing}/manager-approve', [FinishingController::class, 'managerApprove'])
        ->whereNumber('finishing')
        ->name('finishing.manager-approve');
    Route::post('finishing/{finishing}/complete', [FinishingController::class, 'complete'])
        ->whereNumber('finishing')
        ->name('finishing.complete');
    Route::post('finishing/bulk-status', [FinishingController::class, 'bulkUpdateStatus'])
        ->name('finishing.bulk-status');
    Route::get('finishing', [FinishingController::class, 'index'])->name('finishing.index');
    Route::get('finishing/{finishing}', [FinishingController::class, 'show'])
        ->whereNumber('finishing')
        ->name('finishing.show');

    Route::get('poles-rangka/select/spks', [PolishFrameController::class, 'searchSpks'])
        ->name('poles-rangka.select.spks');
    Route::get('poles-rangka/export', [PolishFrameController::class, 'export'])->name('poles-rangka.export');
    Route::get('poles-rangka/report', [PolishFrameController::class, 'report'])->name('poles-rangka.report');
    Route::get('poles-rangka/create', [PolishFrameController::class, 'create'])->name('poles-rangka.create');
    Route::post('poles-rangka', [PolishFrameController::class, 'store'])->name('poles-rangka.store');
    Route::post('poles-rangka/bulk-status', [PolishFrameController::class, 'bulkUpdateStatus'])
        ->name('poles-rangka.bulk-status');
    Route::get('poles-rangka/{polesRangka}/edit', [PolishFrameController::class, 'edit'])
        ->whereNumber('polesRangka')
        ->name('poles-rangka.edit');
    Route::put('poles-rangka/{polesRangka}', [PolishFrameController::class, 'update'])
        ->whereNumber('polesRangka')
        ->name('poles-rangka.update');
    Route::post('poles-rangka/{polesRangka}/submit', [PolishFrameController::class, 'submit'])
        ->whereNumber('polesRangka')
        ->name('poles-rangka.submit');
    Route::post('poles-rangka/{polesRangka}/manager-approve', [PolishFrameController::class, 'managerApprove'])
        ->whereNumber('polesRangka')
        ->name('poles-rangka.manager-approve');
    Route::post('poles-rangka/{polesRangka}/complete', [PolishFrameController::class, 'complete'])
        ->whereNumber('polesRangka')
        ->name('poles-rangka.complete');
    Route::get('poles-rangka', [PolishFrameController::class, 'index'])->name('poles-rangka.index');
    Route::get('poles-rangka/{polesRangka}', [PolishFrameController::class, 'show'])
        ->whereNumber('polesRangka')
        ->name('poles-rangka.show');

    Route::get('pasang-batu/spk-diamond-requests', [DiamondMountingController::class, 'spkDiamondRequests'])
        ->name('pasang-batu.spk-diamond-requests');
    Route::get('pasang-batu/select/spks', [DiamondMountingController::class, 'searchSpks'])
        ->name('pasang-batu.select.spks');
    Route::get('pasang-batu/select/spk-diamonds', [DiamondMountingController::class, 'searchSpkDiamonds'])
        ->name('pasang-batu.select.spk-diamonds');
    Route::get('pasang-batu/select/spk-diamonds/{spkDiamond}', [DiamondMountingController::class, 'importSpkDiamond'])
        ->whereNumber('spkDiamond')
        ->name('pasang-batu.select.spk-diamonds.import');
    Route::get('pasang-batu/create', [DiamondMountingController::class, 'create'])->name('pasang-batu.create');
    Route::post('pasang-batu', [DiamondMountingController::class, 'store'])->name('pasang-batu.store');
    Route::post('pasang-batu/bulk-status', [DiamondMountingController::class, 'bulkUpdateStatus'])
        ->name('pasang-batu.bulk-status');
    Route::get('pasang-batu/{pasangBatu}/edit', [DiamondMountingController::class, 'edit'])
        ->whereNumber('pasangBatu')
        ->name('pasang-batu.edit');
    Route::put('pasang-batu/{pasangBatu}', [DiamondMountingController::class, 'update'])
        ->whereNumber('pasangBatu')
        ->name('pasang-batu.update');
    Route::post('pasang-batu/{pasangBatu}/submit', [DiamondMountingController::class, 'submit'])
        ->whereNumber('pasangBatu')
        ->name('pasang-batu.submit');
    Route::post('pasang-batu/{pasangBatu}/manager-approve', [DiamondMountingController::class, 'managerApprove'])
        ->whereNumber('pasangBatu')
        ->name('pasang-batu.manager-approve');
    Route::post('pasang-batu/{pasangBatu}/complete', [DiamondMountingController::class, 'complete'])
        ->whereNumber('pasangBatu')
        ->name('pasang-batu.complete');
    Route::get('pasang-batu', [DiamondMountingController::class, 'index'])->name('pasang-batu.index');
    Route::get('pasang-batu/{pasangBatu}', [DiamondMountingController::class, 'show'])
        ->whereNumber('pasangBatu')
        ->name('pasang-batu.show');

    Route::get('poles-chrome/select/spks', [PolishFinishedGoodController::class, 'searchSpks'])
        ->name('poles-chrome.select.spks');
    Route::get('poles-chrome/export', [PolishFinishedGoodController::class, 'export'])->name('poles-chrome.export');
    Route::get('poles-chrome/report', [PolishFinishedGoodController::class, 'report'])->name('poles-chrome.report');
    Route::get('poles-chrome/create', [PolishFinishedGoodController::class, 'create'])->name('poles-chrome.create');
    Route::post('poles-chrome', [PolishFinishedGoodController::class, 'store'])->name('poles-chrome.store');
    Route::post('poles-chrome/bulk-status', [PolishFinishedGoodController::class, 'bulkUpdateStatus'])
        ->name('poles-chrome.bulk-status');
    Route::get('poles-chrome/{polesChrome}/edit', [PolishFinishedGoodController::class, 'edit'])
        ->whereNumber('polesChrome')
        ->name('poles-chrome.edit');
    Route::put('poles-chrome/{polesChrome}', [PolishFinishedGoodController::class, 'update'])
        ->whereNumber('polesChrome')
        ->name('poles-chrome.update');
    Route::post('poles-chrome/{polesChrome}/submit', [PolishFinishedGoodController::class, 'submit'])
        ->whereNumber('polesChrome')
        ->name('poles-chrome.submit');
    Route::post('poles-chrome/{polesChrome}/manager-approve', [PolishFinishedGoodController::class, 'managerApprove'])
        ->whereNumber('polesChrome')
        ->name('poles-chrome.manager-approve');
    Route::post('poles-chrome/{polesChrome}/complete', [PolishFinishedGoodController::class, 'complete'])
        ->whereNumber('polesChrome')
        ->name('poles-chrome.complete');
    Route::get('poles-chrome', [PolishFinishedGoodController::class, 'index'])->name('poles-chrome.index');
    Route::get('poles-chrome/{polesChrome}', [PolishFinishedGoodController::class, 'show'])
        ->whereNumber('polesChrome')
        ->name('poles-chrome.show');

    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::resource('bahan-emas', MaterialGoldController::class)
            ->parameters(['bahan-emas' => 'materialGold'])
            ->names('gold-materials');

        Route::get('permintaan-rantai', [MsChainController::class, 'chainRequests'])
            ->name('chains.requests');

        Route::get('chain/{msChain}/stok/tambah', [MsChainController::class, 'createStock'])
            ->name('chains.stock.create');
        Route::post('chain/{msChain}/stok', [MsChainController::class, 'storeStock'])
            ->name('chains.stock.store');
        Route::post('chain-stok/{trxChain}/keluar', [MsChainController::class, 'issueStock'])
            ->whereNumber('trxChain')
            ->name('chains.stock.issue');

        Route::resource('chain', MsChainController::class)
            ->parameters(['chain' => 'msChain'])
            ->except(['create'])
            ->names('chains');

        Route::get('transaksi-chain', [TrxChainController::class, 'index'])
            ->name('chain-transactions.index');

        Route::get('permintaan-komponen', [MsComponentController::class, 'componentRequests'])
            ->name('components.requests');

        Route::get('component/{msComponent}/stok/tambah', [MsComponentController::class, 'createStock'])
            ->name('components.stock.create');
        Route::post('component/{msComponent}/stok', [MsComponentController::class, 'storeStock'])
            ->name('components.stock.store');
        Route::post('component-stok/{trxComponent}/keluar', [MsComponentController::class, 'issueStock'])
            ->whereNumber('trxComponent')
            ->name('components.stock.issue');

        Route::resource('component', MsComponentController::class)
            ->parameters(['component' => 'msComponent'])
            ->except(['create'])
            ->names('components');

        Route::get('transaksi-komponen', [TrxComponentController::class, 'index'])
            ->name('component-transactions.index');

        Route::get('transaksi-bahan-emas', [GoldMaterialTransactionController::class, 'index'])
            ->name('gold-material-transactions.index');
        Route::get('transaksi-bahan-emas/export', [GoldMaterialTransactionController::class, 'export'])
            ->name('gold-material-transactions.export');
        Route::post('transaksi-bahan-emas', [GoldMaterialTransactionController::class, 'store'])
            ->name('gold-material-transactions.store');

        Route::get('batu-dossier', [DiamondDossierController::class, 'index'])
            ->name('diamond-dossiers.index');
        Route::get('batu-dossier/laporan-stok', [DiamondDossierController::class, 'stockReport'])
            ->name('diamond-dossiers.stock-report');
        Route::get('batu-dossier/laporan-stok/export', [DiamondDossierController::class, 'stockReportExport'])
            ->name('diamond-dossiers.stock-report-export');
        Route::get('batu-dossier/laporan-stok/diamonds', [DiamondDossierController::class, 'stockReportDiamonds'])
            ->name('diamond-dossiers.stock-report-diamonds');
        Route::post('batu-dossier', [DiamondDossierController::class, 'store'])
            ->name('diamond-dossiers.store');
        Route::get('batu-dossier/export', [DiamondDossierController::class, 'indexExport'])
            ->name('diamond-dossiers.export');
        Route::get('batu-dossier/import/template', [DiamondDossierController::class, 'importTemplate'])
            ->name('diamond-dossiers.import-template');
        Route::post('batu-dossier/import', [DiamondDossierController::class, 'import'])
            ->name('diamond-dossiers.import');
        Route::put('batu-dossier/{diamond}', [DiamondDossierController::class, 'update'])
            ->name('diamond-dossiers.update')
            ->whereNumber('diamond');
        Route::post('batu-dossier/{diamond}/revoke-allocation', [DiamondDossierController::class, 'revokeAllocation'])
            ->name('diamond-dossiers.revoke-allocation')
            ->whereNumber('diamond');
        Route::post('batu-dossier/bulk-destroy', [DiamondDossierController::class, 'destroyMany'])
            ->name('diamond-dossiers.bulk-destroy');
        Route::delete('batu-dossier/{diamond}', [DiamondDossierController::class, 'destroy'])
            ->name('diamond-dossiers.destroy')
            ->whereNumber('diamond');
        Route::get('batu-dossier/{diamond}', [DiamondDossierController::class, 'show'])
            ->name('diamond-dossiers.show')
            ->whereNumber('diamond');
        Route::get('transaksi-batu-dossier', [DiamondDossierTransactionController::class, 'index'])
            ->name('diamond-dossier-transactions.index');
        Route::get('transaksi-batu-dossier/export', [DiamondDossierTransactionController::class, 'export'])
            ->name('diamond-dossier-transactions.export');

        Route::get('batu-mikro', [MicroStoneController::class, 'index'])
            ->name('micro-stones.index');

        Route::get('pembelian-batu', [SpkStonePurchaseController::class, 'index'])
            ->name('stone-purchases.index');
        Route::patch('pembelian-batu/stones/{spkStone}', [SpkStonePurchaseController::class, 'updateStatus'])
            ->name('stone-purchases.update-status');
        Route::delete('pembelian-batu/stones/{spkStone}', [SpkStonePurchaseController::class, 'destroy'])
            ->name('stone-purchases.destroy');
        Route::post('pembelian-batu/stones/{spkStone}/restock', [SpkStonePurchaseController::class, 'restock'])
            ->name('stone-purchases.restock');

        Route::get('transaksi-batu', [StoneTransactionController::class, 'index'])
            ->name('stone-transactions.index');
        Route::get('transaksi-batu/export', [StoneTransactionController::class, 'export'])
            ->name('stone-transactions.export');
        Route::post('transaksi-batu', [StoneTransactionController::class, 'store'])
            ->name('stone-transactions.store');

        Route::get('stok-rangka', [StokRangkaController::class, 'index'])
            ->name('frame-stocks.index');
        Route::get('stok-rangka/{stokRangka}', [StokRangkaController::class, 'show'])
            ->whereNumber('stokRangka')
            ->name('frame-stocks.show');

        Route::get('barang-jadi', [InventoryBarangJadiController::class, 'index'])
            ->name('barang-jadi.index');
        Route::get('barang-jadi/plu-sync/preview', [InventoryBarangJadiController::class, 'previewPluSync'])
            ->name('barang-jadi.plu-sync.preview');
        Route::post('barang-jadi/plu-sync', [InventoryBarangJadiController::class, 'applyPluSync'])
            ->name('barang-jadi.plu-sync.apply');
    });

    Route::prefix('master-data')->name('master-data.')->group(function () {
        Route::resource('tipe-item', MsItemController::class)
            ->except(['show'])
            ->parameters(['tipe-item' => 'msItem']);

        Route::resource('varian-item', MsItemVarianceController::class)
            ->except(['show'])
            ->parameters(['varian-item' => 'msItemVariance']);

        Route::get('varian-item/{msItemVariance}/batu', [MsItemVarianceController::class, 'batu'])
            ->name('varian-item.batu');

        Route::resource('varian-item.stones', MsItemVarianceStoneController::class)
            ->except(['show', 'create', 'edit'])
            ->parameters([
                'varian-item' => 'msItemVariance',
                'stones' => 'msItemVarianceStone',
            ]);

        Route::resource('pengrajin', MsCraftsmanController::class)
            ->except(['show'])
            ->parameters(['pengrajin' => 'msCraftsman']);

        Route::get('master-sku', [SkuMasterController::class, 'index'])
            ->name('master-sku.index');

        Route::get('spk-process-sla', [SpkProcessSlaController::class, 'edit'])
            ->name('spk-process-sla.edit');
        Route::put('spk-process-sla', [SpkProcessSlaController::class, 'update'])
            ->name('spk-process-sla.update');

        Route::get('jatah-susut-finishing', [FinishingShrinkAllowanceController::class, 'edit'])
            ->name('finishing-shrink-allowance.edit');
        Route::put('jatah-susut-finishing', [FinishingShrinkAllowanceController::class, 'update'])
            ->name('finishing-shrink-allowance.update');

        Route::get('matrix-crt-dossier', [DiamondCrtMatrixController::class, 'edit'])
            ->name('diamond-crt-matrix.edit');
        Route::put('matrix-crt-dossier', [DiamondCrtMatrixController::class, 'update'])
            ->name('diamond-crt-matrix.update');
    });
});

require __DIR__.'/settings.php';
