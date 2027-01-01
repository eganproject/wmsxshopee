<?php

use App\Http\Controllers\Api\Admin\ActivityLogController as ApiActivityLogController;
use App\Http\Controllers\Api\Admin\BackupController as ApiBackupController;
use App\Http\Controllers\Api\Admin\MobileAppController as ApiMobileAppController;
use App\Http\Controllers\Api\Admin\PerformanceController as ApiPerformanceController;
use App\Http\Controllers\Api\Admin\RoleController as ApiRoleController;
use App\Http\Controllers\Api\Admin\UserController as ApiUserController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\Integration\ProductController as IntegrationProductController;
use App\Http\Controllers\Api\Integration\ShopController as IntegrationShopController;
use App\Http\Controllers\Api\Integration\StockController as IntegrationStockController;
use App\Http\Controllers\Api\Inventory\AreaController as ApiAreaController;
use App\Http\Controllers\Api\Inventory\CartonController as ApiCartonController;
use App\Http\Controllers\Api\Inventory\DamagedDocumentController as ApiDamagedDocumentController;
use App\Http\Controllers\Api\Inventory\DamagedStockController as ApiDamagedStockController;
use App\Http\Controllers\Api\Inventory\GoodsReceiptController as ApiGoodsReceiptController;
use App\Http\Controllers\Api\Inventory\SkuSettingController as ApiSkuSettingController;
use App\Http\Controllers\Api\Inventory\StockAdjustmentController as ApiStockAdjustmentController;
use App\Http\Controllers\Api\Inventory\StockCardController;
use App\Http\Controllers\Api\Inventory\StockController;
use App\Http\Controllers\Api\Inventory\StockCountController as ApiStockCountController;
use App\Http\Controllers\Api\Inventory\StockMovementController;
use App\Http\Controllers\Api\Inventory\StockRequestController as ApiStockRequestController;
use App\Http\Controllers\Api\Inventory\WarehouseTransferController as ApiWarehouseTransferController;
use App\Http\Controllers\Api\Marketplace\ChannelProductController as ApiMarketplaceChannelProductController;
use App\Http\Controllers\Api\Marketplace\ProductCopyController as ApiMarketplaceProductCopyController;
use App\Http\Controllers\Api\Marketplace\ProductStatusController as ApiMarketplaceProductStatusController;
use App\Http\Controllers\Api\Marketplace\SettingController as ApiMarketplaceSettingController;
use App\Http\Controllers\Api\Marketplace\ShopController as ApiMarketplaceShopController;
use App\Http\Controllers\Api\Marketplace\SkuMappingController as ApiMarketplaceSkuMappingController;
use App\Http\Controllers\Api\Marketplace\SyncLogController as ApiMarketplaceSyncLogController;
use App\Http\Controllers\Api\Master\BarcodeController as MasterBarcodeController;
use App\Http\Controllers\Api\Master\BundleController as MasterBundleController;
use App\Http\Controllers\Api\Master\CourierController as MasterCourierController;
use App\Http\Controllers\Api\Master\LocationController as MasterLocationController;
use App\Http\Controllers\Api\Master\ProductController as MasterProductController;
use App\Http\Controllers\Api\Master\RackController as MasterRackController;
use App\Http\Controllers\Api\Master\SupplierController as MasterSupplierController;
use App\Http\Controllers\Api\Master\UnitController as MasterUnitController;
use App\Http\Controllers\Api\Master\WarehouseController as MasterWarehouseController;
use App\Http\Controllers\Api\Master\ZoneController as MasterZoneController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\NotificationController as ApiNotificationController;
use App\Http\Controllers\Api\ProfileController as ApiProfileController;
use App\Http\Controllers\Api\ReportController as ApiReportController;
use App\Http\Controllers\Api\Sales\HandoverController as ApiHandoverController;
use App\Http\Controllers\Api\Sales\OrderController;
use App\Http\Controllers\Api\Sales\QcController;
use App\Http\Controllers\Api\Sales\QcLogController;
use App\Http\Controllers\Api\Sales\ReturnController as ApiReturnController;
use App\Http\Controllers\Api\Sales\SavedFilterController;
use App\Http\Controllers\Api\Sales\ShipmentController as ApiShipmentController;
use App\Http\Controllers\Api\SettingsController as ApiSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API untuk frontend Next.js (frontend/)
|--------------------------------------------------------------------------
|
| Dipanggil dari domain yang sama memakai cookie sesi login (Sanctum mode SPA,
| lihat statefulApi di bootstrap/app.php), jadi tidak ada token yang disimpan
| di browser. Setiap route tetap dijaga permission lewat middleware can:,
| sama seperti route web; PermissionCoverageTest ikut memeriksa route di sini.
|
*/

Route::middleware(['auth:sanctum', 'active'])->name('api.')->group(function () {
    Route::get('me', MeController::class)->name('me');

    // Dipanggil browser dari halaman Next.js supaya masa berlaku cookie sesi ikut diperpanjang
    // (respons /api/* yang dipanggil server Next.js tidak sampai ke browser).
    Route::get('session', fn () => response()->json(['ok' => true]))->name('session');

    // Dashboard terbuka untuk semua user login; tiap panel dicek dashboard.view + hak modulnya di DashboardData.
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('settings', ApiSettingsController::class)->name('settings');
    Route::get('profile', [ApiProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [ApiProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ApiProfileController::class, 'updatePassword'])->name('profile.password');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('activity', ApiActivityLogController::class)->middleware('can:activity.view')->name('activity');
        Route::get('performance', ApiPerformanceController::class)->middleware('can:performance.view')->name('performance');
        Route::get('backups', [ApiBackupController::class, 'index'])->middleware('can:backups.view')->name('backups.index');
        Route::post('backups', [ApiBackupController::class, 'store'])->middleware('can:backups.create')->name('backups.store');
        Route::delete('backups/{name}', [ApiBackupController::class, 'destroy'])->middleware('can:backups.delete')->name('backups.destroy');

        Route::get('users', [ApiUserController::class, 'index'])->middleware('can:users.view')->name('users.index');
        Route::get('users/form', [ApiUserController::class, 'form'])->middleware('can:users.create')->name('users.create');
        Route::post('users', [ApiUserController::class, 'store'])->middleware('can:users.create')->name('users.store');
        Route::get('users/{user}/form', [ApiUserController::class, 'form'])->middleware('can:users.edit')->name('users.edit');
        Route::put('users/{user}', [ApiUserController::class, 'update'])->middleware('can:users.edit')->name('users.update');
        Route::patch('users/{user}/status', [ApiUserController::class, 'status'])->middleware('can:users.edit')->name('users.status');
        Route::delete('users/{user}', [ApiUserController::class, 'destroy'])->middleware('can:users.delete')->name('users.destroy');

        Route::get('roles', [ApiRoleController::class, 'index'])->middleware('can:roles.view')->name('roles.index');
        Route::get('roles/form', [ApiRoleController::class, 'form'])->middleware('can:roles.create')->name('roles.create');
        Route::post('roles', [ApiRoleController::class, 'store'])->middleware('can:roles.create')->name('roles.store');
        Route::get('roles/{role}/form', [ApiRoleController::class, 'form'])->middleware('can:roles.edit')->name('roles.edit');
        Route::put('roles/{role}', [ApiRoleController::class, 'update'])->middleware('can:roles.edit')->name('roles.update');
        Route::delete('roles/{role}', [ApiRoleController::class, 'destroy'])->middleware('can:roles.delete')->name('roles.destroy');

        Route::get('mobile-app', [ApiMobileAppController::class, 'page'])->middleware('can:mobile.access')->name('mobile-app');
        Route::prefix('mobile-app/releases')->name('mobile-app.releases.')->middleware('can:mobile.releases')->group(function () {
            Route::get('form', [ApiMobileAppController::class, 'form'])->name('create');
            Route::post('/', [ApiMobileAppController::class, 'store'])->name('store');
            Route::get('{release}/form', [ApiMobileAppController::class, 'form'])->name('edit');
            Route::put('{release}', [ApiMobileAppController::class, 'update'])->name('update');
            Route::delete('{release}', [ApiMobileAppController::class, 'destroy'])->name('destroy');
        });
    });

    // Notifikasi: lonceng (ringkasan) dan halaman lengkap; isinya sudah dibatasi hak akses per grup.
    Route::get('notifications', [ApiNotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/summary', [ApiNotificationController::class, 'summary'])->name('notifications.summary');
    Route::post('notifications/read', [ApiNotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');

    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->middleware('can:sales.view')->name('orders.index');
        Route::get('orders/buyer-notes', [OrderController::class, 'buyerNotes'])->middleware('can:sales.view')->name('orders.buyer-notes');
        Route::get('orders/pending-tracking', [OrderController::class, 'pendingTracking'])->middleware('can:sales.view')->name('orders.pending-tracking');
        Route::get('orders/form', [OrderController::class, 'form'])->middleware('can:sales.create')->name('orders.form');
        Route::post('orders', [OrderController::class, 'store'])->middleware('can:sales.create')->name('orders.store');
        Route::post('orders/pick', [OrderController::class, 'bulkPick'])->middleware('can:sales.fulfill')->name('orders.pick.bulk');
        Route::post('orders/shipment', [OrderController::class, 'bulkShipment'])->middleware('can:sales.fulfill')->name('orders.shipment.bulk');
        Route::post('orders/qc-skip-check', [OrderController::class, 'bulkQcSkipCheck'])->middleware('can:sales.skip_scan')->name('orders.qc-skip-check.bulk');
        Route::post('orders/saved-filters', [SavedFilterController::class, 'store'])->middleware('can:sales.view')->name('orders.saved-filters.store');
        Route::delete('orders/saved-filters/{savedFilter}', [SavedFilterController::class, 'destroy'])->middleware('can:sales.view')->name('orders.saved-filters.destroy');
        Route::get('orders/{order}', [OrderController::class, 'show'])->middleware('can:sales.view')->name('orders.show');
        Route::delete('orders/{order}', [OrderController::class, 'destroy'])->middleware('can:sales.delete')->name('orders.destroy');
        Route::get('orders/{order}/form', [OrderController::class, 'form'])->middleware('can:sales.create')->name('orders.form.edit');
        Route::put('orders/{order}', [OrderController::class, 'update'])->middleware('can:sales.create')->name('orders.update');
        Route::get('orders/{order}/picking', [OrderController::class, 'picking'])->middleware('can:sales.fulfill')->name('orders.picking');
        Route::post('orders/{order}/pick', [OrderController::class, 'pick'])->middleware('can:sales.fulfill')->name('orders.pick');
        Route::get('orders/{order}/shipment', [ApiShipmentController::class, 'show'])->middleware('can:sales.fulfill')->name('orders.shipment');
        Route::post('orders/{order}/shipment', [ApiShipmentController::class, 'store'])->middleware('can:sales.fulfill')->name('orders.shipment.store');
        Route::get('orders/{order}/history', [OrderController::class, 'history'])->middleware('can:sales.view')->name('orders.history');
        Route::get('orders/{order}/sku-targets', [OrderController::class, 'skuTargets'])->middleware('can:sales.view')->name('orders.sku-targets');
        Route::post('orders/{order}/resync', [OrderController::class, 'resync'])->middleware('can:sales.confirm')->name('orders.resync');
        Route::post('orders/{order}/confirm', [OrderController::class, 'confirm'])->middleware('can:sales.confirm')->name('orders.confirm');
        Route::post('orders/{order}/reopen', [OrderController::class, 'reopen'])->middleware('can:sales.confirm')->name('orders.reopen');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('can:sales.cancel')->name('orders.cancel');
        Route::post('orders/{order}/hand-to-customer', [OrderController::class, 'handToCustomer'])->middleware('can:sales.fulfill')->name('orders.hand-to-customer');
        Route::post('orders/{order}/ship', [OrderController::class, 'ship'])->middleware('can:sales.skip_scan')->name('orders.ship');
        Route::post('orders/{order}/qc-skip-check', [OrderController::class, 'qcSkipCheck'])->middleware('can:sales.skip_scan')->name('orders.qc-skip-check');
        Route::post('orders/{order}/map-sku', [OrderController::class, 'mapSku'])->middleware('can:sales.view')->name('orders.map-sku');

        // QC kemas: permission sama dengan route web sales.qc.*.
        Route::get('qc', [QcController::class, 'index'])->middleware('can:sales.fulfill')->name('qc.index');
        Route::post('qc/lookup', [QcController::class, 'lookup'])->middleware('can:sales.fulfill')->name('qc.lookup');
        Route::get('qc-log/substitutions', [QcLogController::class, 'substitutions'])->middleware('can:sales.fulfill')->name('qc.substitutions');
        Route::get('qc-log/manual', [QcLogController::class, 'manual'])->middleware('can:sales.fulfill')->name('qc.manual');
        Route::get('qc-log/duplicates', [QcLogController::class, 'duplicates'])->middleware('can:sales.fulfill')->name('qc.duplicates');
        Route::get('qc-exempt', [QcLogController::class, 'exempt'])->middleware('can:sales.fulfill')->name('qc.exempt');
        Route::get('qc-exempt/variants', [QcLogController::class, 'variants'])->middleware('can:sales.qc_settings')->name('qc.exempt.variants');
        Route::post('qc-exempt', [QcLogController::class, 'storeExempt'])->middleware('can:sales.qc_settings')->name('qc.exempt.store');
        Route::delete('qc-exempt/{exempt}', [QcLogController::class, 'destroyExempt'])->middleware('can:sales.qc_settings')->name('qc.exempt.destroy');
        Route::get('qc/{order}', [QcController::class, 'show'])->middleware('can:sales.fulfill')->name('qc.show');
        Route::post('qc/{order}', [QcController::class, 'store'])->middleware('can:sales.fulfill')->name('qc.store');
        Route::post('qc/{order}/hold', [QcController::class, 'hold'])->middleware('can:sales.fulfill')->name('qc.hold');
        Route::post('qc/{order}/release', [QcController::class, 'release'])->middleware('can:sales.fulfill')->name('qc.release');
        Route::post('qc/{order}/substitute', [QcController::class, 'substitute'])->middleware('can:sales.qc_substitute')->name('qc.substitute');

        // Serah Terima kurir & Retur Penjualan: permission sama dengan route web.
        Route::get('handovers', [ApiHandoverController::class, 'index'])->middleware('can:sales.fulfill')->name('handovers.index');
        Route::post('handovers/scan', [ApiHandoverController::class, 'scan'])->middleware('can:sales.fulfill')->name('handovers.scan');
        Route::get('handovers/{handover}', [ApiHandoverController::class, 'show'])->middleware('can:sales.fulfill')->name('handovers.show');
        Route::get('returns', [ApiReturnController::class, 'index'])->middleware('can:returns.view')->name('returns.index');
        Route::get('returns/lookup', [ApiReturnController::class, 'lookup'])->middleware('can:returns.create')->name('returns.lookup');
        Route::get('returns/form', [ApiReturnController::class, 'form'])->middleware('can:returns.create')->name('returns.create');
        Route::post('returns', [ApiReturnController::class, 'store'])->middleware('can:returns.create')->name('returns.store');
        Route::get('returns/{return}', [ApiReturnController::class, 'show'])->middleware('can:returns.view')->name('returns.show');
        Route::get('returns/{return}/form', [ApiReturnController::class, 'form'])->middleware('can:returns.create')->name('returns.edit');
        Route::put('returns/{return}', [ApiReturnController::class, 'update'])->middleware('can:returns.create')->name('returns.update');
        Route::post('returns/finalize', [ApiReturnController::class, 'finalizeMany'])->middleware('can:returns.finalize')->name('returns.finalize.bulk');
        Route::put('returns/{return}/inspect', [ApiReturnController::class, 'inspect'])->middleware('can:returns.receive')->name('returns.inspect');
        Route::post('returns/{return}/finalize', [ApiReturnController::class, 'finalize'])->middleware('can:returns.finalize')->name('returns.finalize');
        Route::post('returns/{return}/receive', [ApiReturnController::class, 'finalize'])->middleware('can:returns.finalize')->name('returns.receive');
        Route::delete('returns/{return}', [ApiReturnController::class, 'destroy'])->middleware('can:returns.delete')->name('returns.destroy');
    });

    // Inventori: permission sama dengan route web inventory.*.
    Route::prefix('marketplace')->name('marketplace.')->middleware('can:marketplace.view')->group(function () {
        Route::get('shops', [ApiMarketplaceShopController::class, 'index'])->name('shops');
        Route::post('sync-products', [ApiMarketplaceShopController::class, 'syncProducts'])->name('sync-products');
        Route::prefix('shops/{platform}/{shop}')->whereIn('platform', ['shopee', 'tiktok'])->whereNumber('shop')->group(function () {
            Route::put('/', [ApiMarketplaceShopController::class, 'update'])->name('shops.update');
            Route::post('refresh', [ApiMarketplaceShopController::class, 'refresh'])->name('shops.refresh');
            Route::post('sync', [ApiMarketplaceShopController::class, 'sync'])->name('shops.sync');
            Route::delete('/', [ApiMarketplaceShopController::class, 'destroy'])->name('shops.destroy');
            Route::put('order-processing', [ApiMarketplaceShopController::class, 'orderProcessing'])->name('shops.order-processing');
        });
        Route::get('mapping-targets', [ApiMarketplaceSkuMappingController::class, 'lookup'])->name('mapping-targets');
        Route::prefix('shops/{platform}/{shop}/mappings')->whereIn('platform', ['shopee', 'tiktok'])->whereNumber('shop')->name('mappings.')->group(function () {
            Route::get('/', [ApiMarketplaceSkuMappingController::class, 'index'])->name('index');
            Route::post('/', [ApiMarketplaceSkuMappingController::class, 'store'])->name('store');
            Route::post('auto-match', [ApiMarketplaceSkuMappingController::class, 'autoMatch'])->name('auto-match');
            Route::post('pull', [ApiMarketplaceSkuMappingController::class, 'pull'])->name('pull');
            Route::post('fix', [ApiMarketplaceSkuMappingController::class, 'fix'])->name('fix');
            Route::post('retry-stock', [ApiMarketplaceSkuMappingController::class, 'retryStock'])->name('retry-stock');
            Route::post('{mapping}/not-bundle', [ApiMarketplaceSkuMappingController::class, 'notBundle'])->whereNumber('mapping')->name('not-bundle');
            Route::put('{mapping}', [ApiMarketplaceSkuMappingController::class, 'update'])->whereNumber('mapping')->name('update');
            Route::delete('{mapping}', [ApiMarketplaceSkuMappingController::class, 'destroy'])->whereNumber('mapping')->name('destroy');
        });
        Route::get('products', ApiMarketplaceProductStatusController::class)->name('products');
        Route::get('channel-products', [ApiMarketplaceChannelProductController::class, 'index'])->name('channel-products');
        Route::post('channel-products/auto-match', [ApiMarketplaceChannelProductController::class, 'autoMatch'])->name('channel-products.auto-match');
        Route::get('sync-logs', [ApiMarketplaceSyncLogController::class, 'index'])->name('sync-logs');
        Route::post('sync-logs/retry-stock', [ApiMarketplaceSyncLogController::class, 'retryStock'])->name('sync-logs.retry-stock');
        Route::post('sync-logs/retry-push', [ApiMarketplaceSyncLogController::class, 'retryPush'])->name('sync-logs.retry-push');
        Route::post('sync-logs/failed-jobs/retry/{job?}', [ApiMarketplaceSyncLogController::class, 'retryJob'])->name('sync-logs.retry-job');
        Route::delete('sync-logs/failed-jobs/{job?}', [ApiMarketplaceSyncLogController::class, 'forgetJob'])->name('sync-logs.forget-job');
    });

    Route::prefix('marketplace/copy-products')->name('marketplace.copy-products.')->middleware('can:shopee.copy')->group(function () {
        Route::get('/', [ApiMarketplaceProductCopyController::class, 'index'])->name('index');
        Route::post('/', [ApiMarketplaceProductCopyController::class, 'store'])->name('store');
        Route::get('{copy}', [ApiMarketplaceProductCopyController::class, 'show'])->whereNumber('copy')->name('show');
        Route::post('{copy}/retry', [ApiMarketplaceProductCopyController::class, 'retry'])->whereNumber('copy')->name('retry');
    });

    Route::prefix('marketplace/settings')->name('marketplace.settings.')->group(function () {
        Route::get('/', [ApiMarketplaceSettingController::class, 'index'])->middleware('can:marketplace.settings')->name('index');
        Route::put('shopee', [ApiMarketplaceSettingController::class, 'updateShopee'])->middleware('can:shopee.settings')->name('shopee');
        Route::put('tiktok', [ApiMarketplaceSettingController::class, 'updateTiktok'])->middleware('can:tiktok.settings')->name('tiktok');
    });

    Route::prefix('reports')->name('reports.')->middleware('can:reports.view')->group(function () {
        Route::get('/', [ApiReportController::class, 'index'])->name('index');
        Route::get('{report}', [ApiReportController::class, 'show'])->name('show');
    });

    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('stocks', [StockController::class, 'index'])->middleware('can:inventory.view')->name('stocks.index');
        Route::get('stock-card', [StockCardController::class, 'index'])->middleware('can:inventory.view')->name('stock-card.index');
        Route::get('movements', [StockMovementController::class, 'index'])->middleware('can:inventory.view')->name('movements.index');
        Route::get('movements/form', [StockMovementController::class, 'form'])->middleware('can:inventory.create')->name('movements.create');
        Route::post('movements', [StockMovementController::class, 'store'])->middleware('can:inventory.create')->name('movements.store');
        Route::get('movements/{movement}', [StockMovementController::class, 'show'])->middleware('can:inventory.view')->name('movements.show');
        Route::get('sku-settings', [ApiSkuSettingController::class, 'index'])->middleware('can:inventory.view')->name('sku-settings.index');
        Route::put('sku-settings', [ApiSkuSettingController::class, 'update'])->middleware('can:inventory.create')->name('sku-settings.update');

        // Penerimaan Barang & Transfer Antar Gudang (fase 3c-1): permission sama dengan rute web.
        Route::get('receipts', [ApiGoodsReceiptController::class, 'index'])->middleware('can:receipts.view')->name('receipts.index');
        Route::get('receipts/form', [ApiGoodsReceiptController::class, 'form'])->middleware('can:receipts.create')->name('receipts.create');
        Route::post('receipts', [ApiGoodsReceiptController::class, 'store'])->middleware('can:receipts.create')->name('receipts.store');
        Route::get('receipts/{receipt}', [ApiGoodsReceiptController::class, 'show'])->middleware('can:receipts.view')->name('receipts.show');
        Route::get('receipts/{receipt}/form', [ApiGoodsReceiptController::class, 'form'])->middleware('can:receipts.create')->name('receipts.edit');
        Route::put('receipts/{receipt}', [ApiGoodsReceiptController::class, 'update'])->middleware('can:receipts.create')->name('receipts.update');
        Route::post('receipts/{receipt}/receive', [ApiGoodsReceiptController::class, 'receive'])->middleware('can:receipts.receive')->name('receipts.receive');
        Route::post('receipts/{receipt}/approve', [ApiGoodsReceiptController::class, 'approve'])->middleware('can:receipts.approve')->name('receipts.approve');
        Route::post('receipts/{receipt}/reject', [ApiGoodsReceiptController::class, 'reject'])->middleware('can:receipts.approve')->name('receipts.reject');
        Route::post('receipts/{receipt}/putaway', [ApiGoodsReceiptController::class, 'putaway'])->middleware('can:receipts.putaway')->name('receipts.putaway');
        Route::delete('receipts/{receipt}', [ApiGoodsReceiptController::class, 'destroy'])->middleware('can:receipts.delete')->name('receipts.destroy');

        // Koli berlabel (halaman Koli & tujuan QR /k/KODE).
        Route::get('cartons', [ApiCartonController::class, 'index'])->middleware('can:cartons.view')->name('cartons.index');
        Route::get('cartons/{code}', [ApiCartonController::class, 'show'])->middleware('can:cartons.view')->where('code', '.+')->name('cartons.show');
        Route::post('cartons/{carton}/take', [ApiCartonController::class, 'take'])->middleware('can:cartons.manage')->name('cartons.take');
        Route::post('cartons/{carton}/move', [ApiCartonController::class, 'move'])->middleware('can:cartons.manage')->name('cartons.move');

        Route::get('transfers', [ApiWarehouseTransferController::class, 'index'])->middleware('can:inventory.view')->name('transfers.index');
        Route::get('transfers/form', [ApiWarehouseTransferController::class, 'form'])->middleware('can:inventory.create')->name('transfers.create');
        Route::get('transfers/loose', [ApiWarehouseTransferController::class, 'loose'])->middleware('can:inventory.create')->name('transfers.loose');
        Route::post('transfers', [ApiWarehouseTransferController::class, 'store'])->middleware('can:inventory.create')->name('transfers.store');
        Route::get('transfers/{transfer}', [ApiWarehouseTransferController::class, 'show'])->middleware('can:inventory.view')->name('transfers.show');
        Route::post('transfers/{transfer}/receive', [ApiWarehouseTransferController::class, 'receive'])->middleware('can:inventory.create')->name('transfers.receive');
        Route::post('transfers/{transfer}/putaway', [ApiWarehouseTransferController::class, 'putaway'])->middleware('can:receipts.putaway')->name('transfers.putaway');
        Route::post('transfers/{transfer}/cancel', [ApiWarehouseTransferController::class, 'cancel'])->middleware('can:inventory.create')->name('transfers.cancel');

        // Permintaan Barang antar gudang: permission sama dengan rute web.
        Route::get('requests', [ApiStockRequestController::class, 'index'])->middleware('can:requests.view')->name('requests.index');
        Route::get('requests/form', [ApiStockRequestController::class, 'form'])->middleware('can:requests.create')->name('requests.create');
        Route::get('requests/sku', [ApiStockRequestController::class, 'sku'])->middleware('can:requests.view')->name('requests.sku');
        Route::get('requests/stock', [ApiStockRequestController::class, 'stock'])->middleware('can:requests.create')->name('requests.stock');
        Route::get('requests/suggest', [ApiStockRequestController::class, 'suggest'])->middleware('can:requests.create')->name('requests.suggest');
        Route::post('requests', [ApiStockRequestController::class, 'store'])->middleware('can:requests.create')->name('requests.store');
        Route::get('requests/{stockRequest}', [ApiStockRequestController::class, 'show'])->middleware('can:requests.view')->name('requests.show');
        Route::get('requests/{stockRequest}/form', [ApiStockRequestController::class, 'form'])->middleware('can:requests.create')->name('requests.edit');
        Route::put('requests/{stockRequest}', [ApiStockRequestController::class, 'update'])->middleware('can:requests.create')->name('requests.update');
        Route::post('requests/{stockRequest}/close', [ApiStockRequestController::class, 'close'])->middleware('can:requests.create')->name('requests.close');
        Route::post('requests/{stockRequest}/reopen', [ApiStockRequestController::class, 'reopen'])->middleware('can:requests.create')->name('requests.reopen');

        Route::get('adjustments', [ApiStockAdjustmentController::class, 'index'])->middleware('can:adjustments.view')->name('adjustments.index');
        Route::get('adjustments/form', [ApiStockAdjustmentController::class, 'form'])->middleware('can:adjustments.create')->name('adjustments.create');
        Route::post('adjustments', [ApiStockAdjustmentController::class, 'store'])->middleware('can:adjustments.create')->name('adjustments.store');
        Route::get('adjustments/{adjustment}', [ApiStockAdjustmentController::class, 'show'])->middleware('can:adjustments.view')->name('adjustments.show');
        Route::get('adjustments/{adjustment}/form', [ApiStockAdjustmentController::class, 'form'])->middleware('can:adjustments.create')->name('adjustments.edit');
        Route::put('adjustments/{adjustment}', [ApiStockAdjustmentController::class, 'update'])->middleware('can:adjustments.create')->name('adjustments.update');
        Route::delete('adjustments/{adjustment}', [ApiStockAdjustmentController::class, 'destroy'])->middleware('can:adjustments.create')->name('adjustments.destroy');
        Route::post('adjustments/{adjustment}/submit', [ApiStockAdjustmentController::class, 'submit'])->middleware('can:adjustments.create')->name('adjustments.submit');
        Route::post('adjustments/{adjustment}/recall', [ApiStockAdjustmentController::class, 'recall'])->middleware('can:adjustments.create')->name('adjustments.recall');
        Route::post('adjustments/{adjustment}/approve', [ApiStockAdjustmentController::class, 'approve'])->middleware('can:adjustments.approve')->name('adjustments.approve');
        Route::post('adjustments/{adjustment}/reject', [ApiStockAdjustmentController::class, 'reject'])->middleware('can:adjustments.approve')->name('adjustments.reject');

        Route::get('counts', [ApiStockCountController::class, 'index'])->middleware('can:opname.view')->name('counts.index');
        Route::get('counts/form', [ApiStockCountController::class, 'form'])->middleware('can:opname.create')->name('counts.create');
        Route::post('counts', [ApiStockCountController::class, 'store'])->middleware('can:opname.create')->name('counts.store');
        Route::get('counts/{count}', [ApiStockCountController::class, 'show'])->middleware('can:opname.view')->name('counts.show');
        Route::put('counts/{count}', [ApiStockCountController::class, 'update'])->middleware('can:opname.create')->name('counts.update');
        Route::delete('counts/{count}', [ApiStockCountController::class, 'destroy'])->middleware('can:opname.delete')->name('counts.destroy');

        Route::middleware('can:damaged.view')->group(function () {
            Route::get('damaged', [ApiDamagedStockController::class, 'index'])->name('damaged.index');
            Route::get('damaged/ledger', [ApiDamagedStockController::class, 'ledger'])->name('damaged.ledger');
            Route::get('damaged/documents', [ApiDamagedDocumentController::class, 'index'])->name('damaged.documents.index');
            Route::get('damaged/documents/form', [ApiDamagedDocumentController::class, 'form'])->name('damaged.documents.create');
            Route::post('damaged/documents', [ApiDamagedDocumentController::class, 'store'])->name('damaged.documents.store');
            Route::get('damaged/documents/{document}', [ApiDamagedDocumentController::class, 'show'])->name('damaged.documents.show');
            Route::get('damaged/documents/{document}/form', [ApiDamagedDocumentController::class, 'form'])->name('damaged.documents.edit');
            Route::put('damaged/documents/{document}', [ApiDamagedDocumentController::class, 'update'])->name('damaged.documents.update');
            Route::delete('damaged/documents/{document}', [ApiDamagedDocumentController::class, 'destroy'])->name('damaged.documents.destroy');
            Route::post('damaged/documents/{document}/approve', [ApiDamagedDocumentController::class, 'approve'])->middleware('can:damaged.approve')->name('damaged.documents.approve');
        });
    });
    // Master Data: daftar + form + simpan + hapus, permission sama dengan route web
    // (zona/rak/lokasi memakai permission gudang; satuan & paket memakai permission produk).
    Route::prefix('master')->name('master.')->group(function () {
        Route::delete('zones', [MasterZoneController::class, 'destroyMany'])->middleware('can:warehouses.delete')->name('zones.destroy.bulk');

        $resources = [
            'warehouses' => [MasterWarehouseController::class, 'warehouses', 'warehouse'],
            'zones' => [MasterZoneController::class, 'warehouses', 'zone'],
            'racks' => [MasterRackController::class, 'warehouses', 'rack'],
            'locations' => [MasterLocationController::class, 'warehouses', 'location'],
            'couriers' => [MasterCourierController::class, 'couriers', 'courier'],
            'suppliers' => [MasterSupplierController::class, 'suppliers', 'supplier'],
            'products' => [MasterProductController::class, 'products', 'product'],
            'units' => [MasterUnitController::class, 'products', 'unit'],
            'bundles' => [MasterBundleController::class, 'products', 'bundle'],
        ];

        foreach ($resources as $uri => [$controller, $permission, $param]) {
            Route::get($uri, [$controller, 'index'])->middleware("can:{$permission}.view")->name("{$uri}.index");
            Route::get("{$uri}/form", [$controller, 'form'])->middleware("can:{$permission}.create")->name("{$uri}.form");
            Route::post($uri, [$controller, 'store'])->middleware("can:{$permission}.create")->name("{$uri}.store");
            Route::get("{$uri}/{{$param}}/form", [$controller, 'form'])->middleware("can:{$permission}.edit")->name("{$uri}.edit");
            Route::put("{$uri}/{{$param}}", [$controller, 'update'])->middleware("can:{$permission}.edit")->name("{$uri}.update");
            Route::delete("{$uri}/{{$param}}", [$controller, 'destroy'])->middleware("can:{$permission}.delete")->name("{$uri}.destroy");
        }
    });

    // Barcode alias & barcode tidak dikenali (permission sama dengan route web master.barcodes.*).
    Route::prefix('master/barcodes')->name('master.barcodes.')->group(function () {
        Route::middleware('can:products.view')->group(function () {
            Route::get('/', [MasterBarcodeController::class, 'index'])->name('index');
            Route::get('lookup', [MasterBarcodeController::class, 'lookup'])->name('lookup');
            Route::get('misses', [MasterBarcodeController::class, 'misses'])->name('misses');
        });
        Route::middleware('can:products.edit')->group(function () {
            Route::post('/', [MasterBarcodeController::class, 'store'])->name('store');
            Route::delete('{barcode}', [MasterBarcodeController::class, 'destroy'])->name('destroy');
            Route::post('misses/{miss}/resolve', [MasterBarcodeController::class, 'resolve'])->name('misses.resolve');
        });
    });

    // Isi zona / rak / bin (tujuan QR label); areas.view = lihat stok atau lihat gudang.
    Route::prefix('inventory/areas')->name('inventory.areas.')->middleware('can:areas.view')->group(function () {
        Route::get('zones/{zone}', [ApiAreaController::class, 'zone'])->name('zone');
        Route::get('racks/{rack}', [ApiAreaController::class, 'rack'])->name('rack');
        Route::get('bins/{code}', [ApiAreaController::class, 'bin'])->where('code', '[^/]+')->name('bin');
    });
});

/*
|--------------------------------------------------------------------------
| API antarsistem (docs/INTEGRASI-API.md)
|--------------------------------------------------------------------------
|
| Dipanggil server lain (cth. sistem otomasi) dengan kunci dari
| `php artisan integration:key`, bukan login pengguna. Toko & gudangnya dibatasi
| per kunci. Hanya membaca, kecuali membuat SKU bila kuncinya diizinkan.
|
*/
Route::prefix('integration/v1')->name('api.integration.')->middleware(['throttle:120,1', 'integration'])->group(function () {
    Route::get('shops', [IntegrationShopController::class, 'index'])->name('shops');
    Route::post('shops/{platform}/{shop}/token', [IntegrationShopController::class, 'token'])
        ->whereIn('platform', ['shopee', 'tiktok'])->whereNumber('shop')->middleware('throttle:30,1,integration-token')->name('shops.token');
    Route::get('stock', IntegrationStockController::class)->name('stock');
    Route::post('products', IntegrationProductController::class)->middleware('throttle:30,1,integration-product')->name('products');
});
