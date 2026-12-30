<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\PerformanceController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inventory\AreaController;
use App\Http\Controllers\Inventory\CartonController;
use App\Http\Controllers\Inventory\DamagedDocumentController;
use App\Http\Controllers\Inventory\DamagedStockController;
use App\Http\Controllers\Inventory\GoodsReceiptController;
use App\Http\Controllers\Inventory\OpeningStockImportController;
use App\Http\Controllers\Inventory\SkuSettingImportController;
use App\Http\Controllers\Inventory\StockAdjustmentController;
use App\Http\Controllers\Inventory\StockCardController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\StockCountController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Inventory\StockRequestController;
use App\Http\Controllers\Inventory\VariantLookupController;
use App\Http\Controllers\Inventory\WarehouseTransferController;
use App\Http\Controllers\Inventory\WarehouseVariantSettingController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\Marketplace\MarketplaceChannelProductController;
use App\Http\Controllers\Marketplace\MarketplaceController;
use App\Http\Controllers\Marketplace\MarketplaceProductStatusController;
use App\Http\Controllers\Marketplace\MarketplaceSyncLogController;
use App\Http\Controllers\Marketplace\ShopeeProductCopyController;
use App\Http\Controllers\Master\BarcodeController;
use App\Http\Controllers\Master\BundleController;
use App\Http\Controllers\Master\BundleImportController;
use App\Http\Controllers\Master\CourierController;
use App\Http\Controllers\Master\LocationController;
use App\Http\Controllers\Master\LocationImportController;
use App\Http\Controllers\Master\ProductBulkUpdateController;
use App\Http\Controllers\Master\ProductController;
use App\Http\Controllers\Master\ProductImportController;
use App\Http\Controllers\Master\RackController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\UnitController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\Master\ZoneController;
use App\Http\Controllers\Mobile\AppController as MobileAppController;
use App\Http\Controllers\Mobile\CartonController as MobileCartonController;
use App\Http\Controllers\Mobile\CatalogController as MobileCatalogController;
use App\Http\Controllers\Mobile\HandoverController as MobileHandoverController;
use App\Http\Controllers\Mobile\HomeController as MobileHomeController;
use App\Http\Controllers\Mobile\LocationController as MobileLocationController;
use App\Http\Controllers\Mobile\OpnameController as MobileOpnameController;
use App\Http\Controllers\Mobile\PickController as MobilePickController;
use App\Http\Controllers\Mobile\PrintController as MobilePrintController;
use App\Http\Controllers\Mobile\PutawayController as MobilePutawayController;
use App\Http\Controllers\Mobile\QcController as MobileQcController;
use App\Http\Controllers\Mobile\ReceiptController as MobileReceiptController;
use App\Http\Controllers\Mobile\TransferController as MobileTransferController;
use App\Http\Controllers\Mobile\ReleaseController as MobileReleaseController;
use App\Http\Controllers\Mobile\ReportController as MobileReportController;
use App\Http\Controllers\Mobile\ReturnController as MobileReturnController;
use App\Http\Controllers\Mobile\ScanController as MobileScanController;
use App\Http\Controllers\Mobile\SkuLocationController as MobileSkuLocationController;
use App\Http\Controllers\Mobile\StockCheckController as MobileStockCheckController;
use App\Http\Controllers\Mobile\StockController as MobileStockController;
use App\Http\Controllers\Mobile\TidyController as MobileTidyController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportsIndexController;
use App\Http\Controllers\Sales\HandoverController;
use App\Http\Controllers\Sales\OrderSavedFilterController;
use App\Http\Controllers\Sales\OrderSkuMappingController;
use App\Http\Controllers\Sales\QcController;
use App\Http\Controllers\Sales\QcLogController;
use App\Http\Controllers\Sales\SalesOrderController;
use App\Http\Controllers\Sales\SalesOrderImportController;
use App\Http\Controllers\Sales\SalesReturnController;
use App\Http\Controllers\Sales\ShipmentController;
use App\Http\Controllers\ScanMissController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\Shopee\ShopeeSettingController;
use App\Http\Controllers\Shopee\ShopeeShopController;
use App\Http\Controllers\Shopee\ShopeeSkuMappingController;
use App\Http\Controllers\Shopee\ShopeeWebhookController;
use App\Http\Controllers\Tiktok\TiktokSettingController;
use App\Http\Controllers\Tiktok\TiktokShopController;
use App\Http\Controllers\Tiktok\TiktokSkuMappingController;
use App\Http\Controllers\Tiktok\TiktokWebhookController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// Push Mechanism Shopee (tanpa login; diverifikasi lewat tanda tangan partner key).
Route::post('shopee/webhook', ShopeeWebhookController::class)->name('shopee.webhook');
// Webhook TikTok Shop (tanpa login; diverifikasi lewat tanda tangan app secret).
Route::post('tiktok/webhook', TiktokWebhookController::class)->name('tiktok.webhook');

// Unduh APK aplikasi Android lewat link bertanda tangan (dibuat di halaman/cek versi
// untuk user yang login), supaya browser HP & aplikasi versi lama bisa mengunduhnya.
Route::get('aplikasi-android/download/{release}/optima-gudang.apk', [MobileAppController::class, 'download'])
    ->middleware(['signed', 'throttle:30,1'])->name('mobile.download');

// Tidak ada route register: akun hanya dibuat lewat admin panel.
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
    Route::get('settings', SettingsController::class)->name('settings');

    // Pencarian global (Ctrl+K). Tiap grup dicek hak lihatnya di App\Support\GlobalSearch.
    Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');
    // Halaman scan (web & aplikasi) melaporkan kode yang tidak dikenali.
    Route::post('scan-misses', ScanMissController::class)->middleware('throttle:240,1')->name('scan-misses.store');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::prefix('master')->name('master.')->group(function () {
        // Impor massal produk dari Excel/CSV.
        Route::get('products/import', [ProductImportController::class, 'create'])->middleware('can:products.create')->name('products.import');
        Route::post('products/import', [ProductImportController::class, 'store'])->middleware('can:products.create')->name('products.import.store');
        Route::get('products/import/template.{format}', [ProductImportController::class, 'template'])->middleware('can:products.create')->name('products.import.template');

        // Update massal produk per kolom: pilih kolom → template → unggah → pratinjau → terapkan.
        Route::middleware('can:products.edit')->prefix('products/bulk-update')->name('products.bulk-update')->controller(ProductBulkUpdateController::class)->group(function () {
            Route::get('/', 'create');
            Route::get('template', 'template')->name('.template');
            Route::post('/', 'store')->name('.store');
            Route::get('preview', 'preview')->name('.preview');
            Route::post('apply', 'apply')->name('.apply');
            Route::delete('preview', 'destroy')->name('.destroy');
        });

        // Barcode alias per varian & barcode yang di-scan tapi tidak dikenali.
        Route::middleware('can:products.view')->group(function () {
            Route::get('barcodes', [BarcodeController::class, 'index'])->name('barcodes.index');
            Route::get('barcodes/lookup', [BarcodeController::class, 'lookup'])->name('barcodes.lookup');
            Route::get('barcodes/misses', [BarcodeController::class, 'misses'])->name('barcodes.misses');
        });
        Route::middleware('can:products.edit')->group(function () {
            Route::post('barcodes', [BarcodeController::class, 'store'])->name('barcodes.store');
            Route::get('barcodes/import', [BarcodeController::class, 'importCreate'])->name('barcodes.import');
            Route::post('barcodes/import', [BarcodeController::class, 'importStore'])->name('barcodes.import.store');
            Route::get('barcodes/import/template.{format}', [BarcodeController::class, 'template'])->name('barcodes.import.template');
            Route::delete('barcodes/{barcode}', [BarcodeController::class, 'destroy'])->name('barcodes.destroy');
            Route::post('barcodes/misses/{miss}/resolve', [BarcodeController::class, 'resolve'])->name('barcodes.misses.resolve');
        });

        // Impor massal zona, rak & lokasi bin dari Excel/CSV.
        Route::get('bundles/import', [BundleImportController::class, 'create'])->middleware('can:products.create')->name('bundles.import');
        Route::post('bundles/import', [BundleImportController::class, 'store'])->middleware('can:products.create')->name('bundles.import.store');
        Route::get('bundles/import/template.{format}', [BundleImportController::class, 'template'])->middleware('can:products.create')->name('bundles.import.template');
        Route::get('locations/import', [LocationImportController::class, 'create'])->middleware('can:warehouses.create')->name('locations.import');
        Route::post('locations/import', [LocationImportController::class, 'store'])->middleware('can:warehouses.create')->name('locations.import.store');
        Route::get('locations/import/template.{format}', [LocationImportController::class, 'template'])->middleware('can:warehouses.create')->name('locations.import.template');

        // Hapus massal zona dari daftar Zona (centang beberapa baris).
        Route::delete('zones', [ZoneController::class, 'destroyMany'])->middleware('can:warehouses.delete')->name('zones.destroy.bulk');

        // Zona, rak & lokasi bin memakai permission yang sama dengan gudang;
        // satuan & produk paket memakai permission produk.
        $resources = [
            'warehouses' => [WarehouseController::class, 'warehouses', 'warehouse'],
            'zones' => [ZoneController::class, 'warehouses', 'zone'],
            'racks' => [RackController::class, 'warehouses', 'rack'],
            'locations' => [LocationController::class, 'warehouses', 'location'],
            'couriers' => [CourierController::class, 'couriers', 'courier'],
            'suppliers' => [SupplierController::class, 'suppliers', 'supplier'],
            'products' => [ProductController::class, 'products', 'product'],
            'units' => [UnitController::class, 'products', 'unit'],
            'bundles' => [BundleController::class, 'products', 'bundle'],
        ];

        foreach ($resources as $uri => [$controller, $permission, $param]) {
            Route::get($uri, [$controller, 'index'])->middleware("can:{$permission}.view")->name("{$uri}.index");
            Route::get("{$uri}/create", [$controller, 'create'])->middleware("can:{$permission}.create")->name("{$uri}.create");
            Route::post($uri, [$controller, 'store'])->middleware("can:{$permission}.create")->name("{$uri}.store");
            Route::get("{$uri}/{{$param}}/edit", [$controller, 'edit'])->middleware("can:{$permission}.edit")->name("{$uri}.edit");
            Route::put("{$uri}/{{$param}}", [$controller, 'update'])->middleware("can:{$permission}.edit")->name("{$uri}.update");
            Route::delete("{$uri}/{{$param}}", [$controller, 'destroy'])->middleware("can:{$permission}.delete")->name("{$uri}.destroy");
        }
    });

    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('stocks', [StockController::class, 'index'])->middleware('can:inventory.view')->name('stocks.index');
        Route::get('opening-stock', [OpeningStockImportController::class, 'create'])->middleware('can:inventory.create')->name('opening-stock.create');
        Route::post('opening-stock', [OpeningStockImportController::class, 'store'])->middleware('can:inventory.create')->name('opening-stock.store');
        Route::get('opening-stock/template.{format}', [OpeningStockImportController::class, 'template'])->middleware('can:inventory.create')->name('opening-stock.template');
        Route::get('stock-card', [StockCardController::class, 'index'])->middleware('can:inventory.view')->name('stock-card.index');
        Route::get('lookup/variants', VariantLookupController::class)->middleware('can:inventory.view')->name('lookup.variants');

        // Mutasi manual hanya transfer lokasi (inventory.create); penyesuaian lewat
        // dokumen Penyesuaian Stok. Mutasi tidak bisa diubah/dihapus.
        Route::get('movements', [StockMovementController::class, 'index'])->middleware('can:inventory.view')->name('movements.index');
        Route::get('movements/create', [StockMovementController::class, 'create'])->name('movements.create');
        Route::post('movements', [StockMovementController::class, 'store'])->name('movements.store');
        Route::get('movements/{movement}', [StockMovementController::class, 'show'])->middleware('can:inventory.view')->name('movements.show');

        // Penyesuaian stok dengan approval: draft -> diajukan -> disetujui / ditolak.
        // Stok baru berubah saat disetujui (mutasi Penyesuaian).
        Route::get('adjustments', [StockAdjustmentController::class, 'index'])->middleware('can:adjustments.view')->name('adjustments.index');
        Route::get('adjustments/create', [StockAdjustmentController::class, 'create'])->middleware('can:adjustments.create')->name('adjustments.create');
        Route::post('adjustments', [StockAdjustmentController::class, 'store'])->middleware('can:adjustments.create')->name('adjustments.store');
        Route::get('adjustments/{adjustment}', [StockAdjustmentController::class, 'show'])->middleware('can:adjustments.view')->name('adjustments.show');
        Route::get('adjustments/{adjustment}/edit', [StockAdjustmentController::class, 'edit'])->middleware('can:adjustments.create')->name('adjustments.edit');
        Route::put('adjustments/{adjustment}', [StockAdjustmentController::class, 'update'])->middleware('can:adjustments.create')->name('adjustments.update');
        Route::delete('adjustments/{adjustment}', [StockAdjustmentController::class, 'destroy'])->middleware('can:adjustments.create')->name('adjustments.destroy');
        Route::post('adjustments/{adjustment}/submit', [StockAdjustmentController::class, 'submit'])->middleware('can:adjustments.create')->name('adjustments.submit');
        Route::post('adjustments/{adjustment}/recall', [StockAdjustmentController::class, 'recall'])->middleware('can:adjustments.create')->name('adjustments.recall');
        Route::post('adjustments/{adjustment}/approve', [StockAdjustmentController::class, 'approve'])->middleware('can:adjustments.approve')->name('adjustments.approve');
        Route::post('adjustments/{adjustment}/reject', [StockAdjustmentController::class, 'reject'])->middleware('can:adjustments.approve')->name('adjustments.reject');

        // Transfer antar gudang (gudang besar -> gudang kecil): kirim, terima, batal.
        Route::get('transfers', [WarehouseTransferController::class, 'index'])->middleware('can:inventory.view')->name('transfers.index');
        Route::get('transfers/create', [WarehouseTransferController::class, 'create'])->middleware('can:inventory.create')->name('transfers.create');
        Route::post('transfers', [WarehouseTransferController::class, 'store'])->middleware('can:inventory.create')->name('transfers.store');
        Route::get('transfers/{transfer}', [WarehouseTransferController::class, 'show'])->middleware('can:inventory.view')->name('transfers.show');
        Route::get('transfers/{transfer}/delivery-note', [WarehouseTransferController::class, 'deliveryNote'])->middleware('can:inventory.view')->name('transfers.delivery-note');
        Route::post('transfers/{transfer}/receive', [WarehouseTransferController::class, 'receive'])->middleware('can:inventory.create')->name('transfers.receive');
        Route::post('transfers/{transfer}/putaway', [WarehouseTransferController::class, 'putaway'])->middleware('can:receipts.putaway')->name('transfers.putaway');
        Route::post('transfers/{transfer}/cancel', [WarehouseTransferController::class, 'cancel'])->middleware('can:inventory.create')->name('transfers.cancel');

        // Permintaan Barang antar gudang (PB): gudang peminta mencatat kebutuhan, gudang pemasok
        // mengirimnya (bisa sebagian / digabung) lewat form Transfer yang sudah ada.
        Route::get('requests', [StockRequestController::class, 'index'])->middleware('can:requests.view')->name('requests.index');
        Route::get('requests/create', [StockRequestController::class, 'create'])->middleware('can:requests.create')->name('requests.create');
        Route::post('requests', [StockRequestController::class, 'store'])->middleware('can:requests.create')->name('requests.store');
        Route::get('requests/{stockRequest}', [StockRequestController::class, 'show'])->middleware('can:requests.view')->name('requests.show');
        Route::get('requests/{stockRequest}/edit', [StockRequestController::class, 'edit'])->middleware('can:requests.create')->name('requests.edit');
        Route::put('requests/{stockRequest}', [StockRequestController::class, 'update'])->middleware('can:requests.create')->name('requests.update');
        Route::post('requests/{stockRequest}/close', [StockRequestController::class, 'close'])->middleware('can:requests.create')->name('requests.close');

        // Lokasi tetap SKU & stok min/maks per gudang.
        Route::get('sku-settings', [WarehouseVariantSettingController::class, 'index'])->middleware('can:inventory.view')->name('sku-settings.index');
        Route::put('sku-settings', [WarehouseVariantSettingController::class, 'update'])->middleware('can:inventory.create')->name('sku-settings.update');
        // Import update SKU per Gudang: pilih kolom → template → unggah → pratinjau → terapkan.
        Route::middleware('can:inventory.create')->prefix('sku-settings/import')->name('sku-settings.import')->controller(SkuSettingImportController::class)->group(function () {
            Route::get('/', 'create');
            Route::get('template', 'template')->name('.template');
            Route::post('/', 'store')->name('.store');
            Route::get('preview', 'preview')->name('.preview');
            Route::post('apply', 'apply')->name('.apply');
            Route::delete('preview', 'destroy')->name('.destroy');
        });

        // Penerimaan barang: draft bisa diubah/dihapus; setelah dikonfirmasi diterima,
        // stok masuk lewat mutasi Barang Masuk dan dokumen terkunci.
        Route::get('receipts', [GoodsReceiptController::class, 'index'])->middleware('can:receipts.view')->name('receipts.index');
        Route::get('receipts/create', [GoodsReceiptController::class, 'create'])->middleware('can:receipts.create')->name('receipts.create');
        Route::post('receipts', [GoodsReceiptController::class, 'store'])->middleware('can:receipts.create')->name('receipts.store');
        Route::get('receipts/{receipt}', [GoodsReceiptController::class, 'show'])->middleware('can:receipts.view')->name('receipts.show');
        Route::get('receipts/{receipt}/edit', [GoodsReceiptController::class, 'edit'])->middleware('can:receipts.create')->name('receipts.edit');
        Route::put('receipts/{receipt}', [GoodsReceiptController::class, 'update'])->middleware('can:receipts.create')->name('receipts.update');
        Route::post('receipts/{receipt}/receive', [GoodsReceiptController::class, 'receive'])->middleware('can:receipts.receive')->name('receipts.receive');
        Route::post('receipts/{receipt}/approve', [GoodsReceiptController::class, 'approve'])->middleware('can:receipts.approve')->name('receipts.approve');
        Route::post('receipts/{receipt}/reject', [GoodsReceiptController::class, 'reject'])->middleware('can:receipts.approve')->name('receipts.reject');
        Route::post('receipts/{receipt}/putaway', [GoodsReceiptController::class, 'putaway'])->middleware('can:receipts.putaway')->name('receipts.putaway');
        Route::delete('receipts/{receipt}', [GoodsReceiptController::class, 'destroy'])->middleware('can:receipts.delete')->name('receipts.destroy');

        // Koli berlabel: daftar, detail (ambil sebagian / pindah rak), impor koli dari sistem lama.
        Route::get('cartons', [CartonController::class, 'index'])->middleware('can:cartons.view')->name('cartons.index');
        Route::middleware('can:cartons.manage')->group(function () {
            Route::get('cartons/import', [CartonController::class, 'import'])->name('cartons.import');
            Route::post('cartons/import', [CartonController::class, 'storeImport'])->name('cartons.import.store');
            Route::get('cartons/import/template.{format}', [CartonController::class, 'template'])->name('cartons.import.template');
            Route::post('cartons/{carton}/take', [CartonController::class, 'take'])->name('cartons.take');
            Route::post('cartons/{carton}/move', [CartonController::class, 'move'])->name('cartons.move');
        });
        Route::get('cartons/{carton}', [CartonController::class, 'show'])->middleware('can:cartons.view')->name('cartons.show');

        // Stok rusak per gudang, terpisah dari stok jual. Masuk dari penerimaan, retur
        // penjualan atau Pindah ke Rusak; keluar lewat retur ke supplier, pemusnahan,
        // perbaikan (kembali ke stok baik) atau rakit / campur. Hak buat dicek per jenis
        // di controller. Draft bisa diubah/dihapus; stok berubah saat disetujui.
        Route::middleware('can:damaged.view')->group(function () {
            Route::get('damaged', [DamagedStockController::class, 'index'])->name('damaged.index');
            Route::get('damaged/ledger', [DamagedStockController::class, 'ledger'])->name('damaged.ledger');
            Route::get('damaged/documents', [DamagedDocumentController::class, 'index'])->name('damaged.documents.index');
            Route::get('damaged/documents/create', [DamagedDocumentController::class, 'create'])->name('damaged.documents.create');
            Route::post('damaged/documents', [DamagedDocumentController::class, 'store'])->name('damaged.documents.store');
            Route::get('damaged/documents/{document}', [DamagedDocumentController::class, 'show'])->name('damaged.documents.show');
            Route::get('damaged/documents/{document}/edit', [DamagedDocumentController::class, 'edit'])->name('damaged.documents.edit');
            Route::put('damaged/documents/{document}', [DamagedDocumentController::class, 'update'])->name('damaged.documents.update');
            Route::delete('damaged/documents/{document}', [DamagedDocumentController::class, 'destroy'])->name('damaged.documents.destroy');
            Route::post('damaged/documents/{document}/approve', [DamagedDocumentController::class, 'approve'])->middleware('can:damaged.approve')->name('damaged.documents.approve');
        });

        // Stock opname: lembar hitung draft diisi hasil hitung, lalu diposting
        // (selisih masuk lewat mutasi Penyesuaian) dan terkunci.
        Route::get('counts', [StockCountController::class, 'index'])->middleware('can:opname.view')->name('counts.index');
        Route::get('counts/create', [StockCountController::class, 'create'])->middleware('can:opname.create')->name('counts.create');
        Route::post('counts', [StockCountController::class, 'store'])->middleware('can:opname.create')->name('counts.store');
        Route::get('counts/{count}', [StockCountController::class, 'show'])->middleware('can:opname.view')->name('counts.show');
        Route::get('counts/{count}/sheet', [StockCountController::class, 'sheet'])->middleware('can:opname.view')->name('counts.sheet');
        Route::put('counts/{count}', [StockCountController::class, 'update'])->middleware('can:opname.create')->name('counts.update');
        Route::delete('counts/{count}', [StockCountController::class, 'destroy'])->middleware('can:opname.delete')->name('counts.destroy');
    });

    // Cetak label barcode: label SKU produk & paket (hak lihat produk) dan label
    // lokasi bin (hak lihat gudang). Halaman cetak dikirim lewat POST supaya
    // daftar label yang panjang tidak terpotong batas panjang URL.
    Route::prefix('labels')->name('labels.')->group(function () {
        Route::middleware('can:products.view')->group(function () {
            Route::get('products', [LabelController::class, 'products'])->name('products');
            Route::get('products/lookup', [LabelController::class, 'productLookup'])->name('products.lookup');
            Route::match(['get', 'post'], 'products/print', [LabelController::class, 'printProducts'])->name('products.print');
        });
        Route::middleware('can:warehouses.view')->group(function () {
            Route::get('locations', [LabelController::class, 'locations'])->name('locations');
            Route::get('locations/lookup', [LabelController::class, 'locationLookup'])->name('locations.lookup');
            Route::match(['get', 'post'], 'locations/print', [LabelController::class, 'printLocations'])->name('locations.print');
            // Label zona & rak ukuran A6 dengan QR menuju halaman isi zona/rak.
            Route::get('areas', [LabelController::class, 'areas'])->name('areas');
            Route::get('areas/lookup', [LabelController::class, 'areaLookup'])->name('areas.lookup');
            Route::match(['get', 'post'], 'areas/print', [LabelController::class, 'printAreas'])->name('areas.print');
        });
        // Label koli (QR menuju halaman koli): per penerimaan atau koli pilihan.
        Route::match(['get', 'post'], 'cartons', [LabelController::class, 'printCartons'])->middleware('can:cartons.manage')->name('cartons');
    });

    // Isi zona & rak (tujuan QR label A6): barang, SKU, stok per bin, dan
    // rekomendasi restock. areas.view = hak lihat stok atau lihat gudang.
    Route::prefix('areas')->name('areas.')->middleware('can:areas.view')->group(function () {
        Route::get('zones/{zone}', [AreaController::class, 'zone'])->name('zone');
        Route::get('racks/{rack}', [AreaController::class, 'rack'])->name('rack');
    });
    // Halaman bin (tujuan QR label bin): stok di bin itu + riwayat mutasinya. Pakai
    // kode (bukan id) dan path pendek supaya QR renggang dan scanner bisa mengembalikan
    // tautan jadi kode bin (App\Support\ScanCode).
    Route::get('b/{code}', [AreaController::class, 'bin'])->middleware('can:areas.view')->where('code', '[^/]+')->name('areas.bin');
    // Halaman koli (tujuan QR label koli): isi, rak, dan riwayat koli itu.
    Route::get('k/{code}', [CartonController::class, 'qr'])->middleware('can:cartons.view')->where('code', '.+')->name('cartons.qr');
    // QR di surat jalan: nomor transfer (atau nomor SJ) → halaman detail transfer.
    Route::get('t/{code}', [WarehouseTransferController::class, 'qr'])->middleware('can:inventory.view')->where('code', '[^/]+')->name('transfers.qr');

    // Laporan stok; tiap laporan bisa diekspor ke Excel lewat ?export=xlsx.
    Route::prefix('reports')->name('reports.')->middleware('can:reports.view')->group(function () {
        Route::get('/', ReportsIndexController::class)->name('index');
        Route::get('stock-locations', [ReportController::class, 'stockLocations'])->name('stock-locations');
        Route::get('min-stock', [ReportController::class, 'minStock'])->name('min-stock');
        Route::get('reorder', [ReportController::class, 'reorder'])->name('reorder');
        Route::get('movements', [ReportController::class, 'movements'])->name('movements');
        Route::get('lost-items', [ReportController::class, 'lostItems'])->name('lost-items');
        Route::get('runout', [ReportController::class, 'runout'])->name('runout');
        Route::get('balance', [ReportController::class, 'balance'])->name('balance');
        Route::get('moving', [ReportController::class, 'moving'])->name('moving');
        // Operasional gudang (fitur per gudang: Permintaan Barang, Area Terima / putaway, koli, rework).
        Route::get('request-fulfillment', [ReportController::class, 'requestFulfillment'])->name('request-fulfillment');
        Route::get('receiving-queue', [ReportController::class, 'receivingQueue'])->name('receiving-queue');
        Route::get('cartons', [ReportController::class, 'cartons'])->name('cartons');
        Route::get('rework', [ReportController::class, 'rework'])->name('rework');
    });

    // Pesanan penjualan manual: draft -> dikonfirmasi (stok dicadangkan) -> diambil ->
    // dikemas -> dikirim (stok keluar lewat mutasi Barang Keluar). Batal melepas cadangan.
    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('orders', [SalesOrderController::class, 'index'])->middleware('can:sales.view')->name('orders.index');
        Route::get('orders/create', [SalesOrderController::class, 'create'])->middleware('can:sales.create')->name('orders.create');
        Route::post('orders', [SalesOrderController::class, 'store'])->middleware('can:sales.create')->name('orders.store');
        Route::get('orders/import', [SalesOrderImportController::class, 'create'])->middleware('can:sales.create')->name('orders.import');
        Route::post('orders/import', [SalesOrderImportController::class, 'store'])->middleware('can:sales.create')->name('orders.import.store');
        Route::get('orders/import/template.{format}', [SalesOrderImportController::class, 'template'])->middleware('can:sales.create')->name('orders.import.template');
        Route::get('qc', [QcController::class, 'index'])->middleware('can:sales.fulfill')->name('qc.index');
        Route::post('qc', [QcController::class, 'lookup'])->middleware('can:sales.fulfill')->name('qc.lookup');
        // Riwayat & pengaturan QC: substitusi SKU, scan resi ganda, SKU tanpa scan QC.
        Route::get('qc-log/substitutions', [QcLogController::class, 'substitutions'])->middleware('can:sales.fulfill')->name('qc.substitutions');
        Route::get('qc-log/duplicates', [QcLogController::class, 'duplicates'])->middleware('can:sales.fulfill')->name('qc.duplicates');
        Route::get('qc-log/manual', [QcLogController::class, 'manual'])->middleware('can:sales.fulfill')->name('qc.manual');
        Route::get('qc-exempt', [QcLogController::class, 'exempt'])->middleware('can:sales.fulfill')->name('qc.exempt');
        Route::get('qc-exempt/variants', [BarcodeController::class, 'lookup'])->middleware('can:sales.qc_settings')->name('qc.exempt.variants');
        Route::post('qc-exempt', [QcLogController::class, 'storeExempt'])->middleware('can:sales.qc_settings')->name('qc.exempt.store');
        Route::delete('qc-exempt/{exempt}', [QcLogController::class, 'destroyExempt'])->middleware('can:sales.qc_settings')->name('qc.exempt.destroy');
        Route::get('qc/{order}', [QcController::class, 'show'])->middleware('can:sales.fulfill')->name('qc.show');
        Route::post('qc/{order}', [QcController::class, 'store'])->middleware('can:sales.fulfill')->name('qc.store');
        Route::post('qc/{order}/hold', [QcController::class, 'hold'])->middleware('can:sales.fulfill')->name('qc.hold');
        Route::post('qc/{order}/release', [QcController::class, 'release'])->middleware('can:sales.fulfill')->name('qc.release');
        Route::post('qc/{order}/substitute', [QcController::class, 'substitute'])->middleware('can:sales.qc_substitute')->name('qc.substitute');
        Route::get('handovers', [HandoverController::class, 'index'])->middleware('can:sales.fulfill')->name('handovers.index');
        Route::post('handovers/scan', [HandoverController::class, 'scan'])->middleware('can:sales.fulfill')->name('handovers.scan');
        Route::get('handovers/{handover}', [HandoverController::class, 'show'])->middleware('can:sales.fulfill')->name('handovers.show');
        Route::get('handovers/{handover}/manifest', [HandoverController::class, 'manifest'])->middleware('can:sales.fulfill')->name('handovers.manifest');
        Route::post('orders/saved-filters', [OrderSavedFilterController::class, 'store'])->middleware('can:sales.view')->name('orders.saved-filters.store');
        Route::delete('orders/saved-filters/{savedFilter}', [OrderSavedFilterController::class, 'destroy'])->middleware('can:sales.view')->name('orders.saved-filters.destroy');
        Route::post('orders/pick', [SalesOrderController::class, 'bulkPick'])->middleware('can:sales.fulfill')->name('orders.pick.bulk');
        Route::post('orders/shipment', [ShipmentController::class, 'bulk'])->middleware('can:sales.fulfill')->name('orders.shipment.bulk');
        // POST juga diterima: daftar ratusan pesanan tidak muat di batas panjang URL.
        Route::match(['get', 'post'], 'orders/shipping-labels', [ShipmentController::class, 'bulkLabel'])->middleware('can:sales.fulfill')->name('orders.shipping-labels');
        Route::get('orders/buyer-notes', [SalesOrderController::class, 'buyerNotes'])->middleware('can:sales.view')->name('orders.buyer-notes');
        Route::get('orders/pick-list', [SalesOrderController::class, 'pickListBulk'])->middleware('can:sales.view')->name('orders.pick-list.bulk');
        Route::get('orders/manual', [SalesOrderController::class, 'manual'])->middleware('can:sales.view')->name('orders.manual');
        Route::get('orders/pending-tracking', [SalesOrderController::class, 'pendingTracking'])->middleware('can:sales.view')->name('orders.pending-tracking');
        Route::get('orders/invoice', [SalesOrderController::class, 'invoice'])->middleware('can:sales.view')->name('orders.invoice');
        Route::get('orders/shipping-labels/part', [ShipmentController::class, 'labelPart'])->middleware('can:sales.fulfill')->name('orders.shipping-labels.part');
        Route::get('orders/{order}', [SalesOrderController::class, 'show'])->middleware('can:sales.view')->name('orders.show');
        Route::get('orders/{order}/edit', [SalesOrderController::class, 'edit'])->middleware('can:sales.create')->name('orders.edit');
        Route::put('orders/{order}', [SalesOrderController::class, 'update'])->middleware('can:sales.create')->name('orders.update');
        Route::delete('orders/{order}', [SalesOrderController::class, 'destroy'])->middleware('can:sales.delete')->name('orders.destroy');
        Route::post('orders/{order}/confirm', [SalesOrderController::class, 'confirm'])->middleware('can:sales.confirm')->name('orders.confirm');
        Route::post('orders/{order}/reopen', [SalesOrderController::class, 'reopen'])->middleware('can:sales.confirm')->name('orders.reopen');
        Route::get('orders/{order}/history', [SalesOrderController::class, 'history'])->middleware('can:sales.view')->name('orders.history');
        Route::post('orders/{order}/resync', [SalesOrderController::class, 'resync'])->middleware('can:sales.confirm')->name('orders.resync');
        Route::post('orders/{order}/map-sku', [OrderSkuMappingController::class, 'store'])->middleware('can:sales.view')->name('orders.map-sku');
        Route::post('orders/{order}/cancel', [SalesOrderController::class, 'cancel'])->middleware('can:sales.cancel')->name('orders.cancel');
        Route::get('orders/{order}/picking', [SalesOrderController::class, 'picking'])->middleware('can:sales.fulfill')->name('orders.picking');
        Route::post('orders/{order}/pick', [SalesOrderController::class, 'pick'])->middleware('can:sales.fulfill')->name('orders.pick');
        Route::get('orders/{order}/pick-list', [SalesOrderController::class, 'pickList'])->middleware('can:sales.view')->name('orders.pick-list');
        Route::post('orders/{order}/ship', [SalesOrderController::class, 'ship'])->middleware('can:sales.skip_scan')->name('orders.ship');
        Route::post('orders/qc-skip-check', [SalesOrderController::class, 'bulkCheckQcSkip'])->middleware('can:sales.skip_scan')->name('orders.qc-skip-check.bulk');
        Route::post('orders/{order}/qc-skip-check', [SalesOrderController::class, 'checkQcSkip'])->middleware('can:sales.skip_scan')->name('orders.qc-skip-check');
        Route::post('orders/{order}/hand-to-customer', [SalesOrderController::class, 'handToCustomer'])->middleware('can:sales.fulfill')->name('orders.hand-to-customer');
        Route::get('orders/{order}/shipment', [ShipmentController::class, 'create'])->middleware('can:sales.fulfill')->name('orders.shipment');
        Route::post('orders/{order}/shipment', [ShipmentController::class, 'store'])->middleware('can:sales.fulfill')->name('orders.shipment.store');
        Route::get('orders/{order}/shipping-label', [ShipmentController::class, 'label'])->middleware('can:sales.fulfill')->name('orders.shipping-label');

        // Retur penjualan: cari pesanan lewat resi / no. SO / no. pesanan, atau tanpa
        // pesanan. Draft bisa diubah/dihapus; saat diterima, barang layak jual masuk
        // stok lewat mutasi Barang Masuk dan dokumen terkunci. Barang rusak dicatat saja.
        Route::get('returns', [SalesReturnController::class, 'index'])->middleware('can:returns.view')->name('returns.index');
        Route::get('returns/create', [SalesReturnController::class, 'create'])->middleware('can:returns.create')->name('returns.create');
        Route::get('returns/lookup', [SalesReturnController::class, 'lookup'])->middleware('can:returns.create')->name('returns.lookup');
        // Daftar retur untuk dicetak (bawaan: retur hari ini) sebagai dokumen pengecekan fisik barang retur.
        Route::get('returns/print', [SalesReturnController::class, 'print'])->middleware('can:returns.view')->name('returns.print');
        Route::post('returns', [SalesReturnController::class, 'store'])->middleware('can:returns.create')->name('returns.store');
        Route::get('returns/{return}', [SalesReturnController::class, 'show'])->middleware('can:returns.view')->name('returns.show');
        Route::get('returns/{return}/edit', [SalesReturnController::class, 'edit'])->middleware('can:returns.create')->name('returns.edit');
        Route::put('returns/{return}', [SalesReturnController::class, 'update'])->middleware('can:returns.create')->name('returns.update');
        Route::post('returns/finalize', [SalesReturnController::class, 'finalizeMany'])->middleware('can:returns.finalize')->name('returns.finalize.bulk');
        Route::put('returns/{return}/inspect', [SalesReturnController::class, 'inspect'])->middleware('can:returns.receive')->name('returns.inspect');
        Route::post('returns/{return}/finalize', [SalesReturnController::class, 'finalize'])->middleware('can:returns.finalize')->name('returns.finalize');
        // Tombol "Terima" lama = finalisasi langsung (Blade / Android).
        Route::post('returns/{return}/receive', [SalesReturnController::class, 'receive'])->middleware('can:returns.finalize')->name('returns.receive');
        Route::delete('returns/{return}', [SalesReturnController::class, 'destroy'])->middleware('can:returns.delete')->name('returns.destroy');
    });

    // Marketplace: satu menu untuk toko, status produk & kredensial Shopee dan TikTok.
    Route::prefix('marketplace')->name('marketplace.')->group(function () {
        Route::get('shops', [MarketplaceController::class, 'shops'])->middleware('can:marketplace.view')->name('shops');
        Route::get('products', MarketplaceProductStatusController::class)->middleware('can:marketplace.view')->name('products');
        // Produk Channel: semua listing toko (Shopee & TikTok) per produk marketplace beserta variasinya.
        Route::get('channel-products', [MarketplaceChannelProductController::class, 'index'])->middleware('can:marketplace.view')->name('channel-products');
        Route::post('channel-products/auto-match', [MarketplaceChannelProductController::class, 'autoMatch'])->middleware('can:marketplace.view')->name('channel-products.auto-match');
        // Salin Produk: buat produk toko Shopee A di toko Shopee B (gambar diunggah ulang, variasi ikut), lewat antrean.
        Route::get('copy-products', [ShopeeProductCopyController::class, 'index'])->middleware('can:shopee.copy')->name('copy-products.index');
        Route::post('copy-products', [ShopeeProductCopyController::class, 'store'])->middleware('can:shopee.copy')->name('copy-products.store');
        Route::get('copy-products/{copy}', [ShopeeProductCopyController::class, 'show'])->middleware('can:shopee.copy')->name('copy-products.show');
        Route::post('copy-products/{copy}/retry', [ShopeeProductCopyController::class, 'retry'])->middleware('can:shopee.copy')->name('copy-products.retry');
        Route::post('sync-products', [MarketplaceController::class, 'syncProducts'])->middleware('can:marketplace.view')->name('sync-products');
        Route::post('sync-all', [MarketplaceController::class, 'syncAll'])->middleware('can:marketplace.view')->name('sync-all');
        Route::get('background-tasks', [MarketplaceController::class, 'backgroundTasks'])->middleware('can:marketplace.view')->name('background-tasks');
        Route::post('shops/{platform}/{shop}/sync-all', [MarketplaceController::class, 'syncShop'])->whereIn('platform', ['shopee', 'tiktok'])->whereNumber('shop')->middleware('can:marketplace.view')->name('shops.sync-all');
        Route::put('shops/{platform}/{shop}/order-processing', [MarketplaceController::class, 'orderProcessing'])->whereIn('platform', ['shopee', 'tiktok'])->whereNumber('shop')->middleware('can:marketplace.view')->name('shops.order-processing');
        Route::get('sync-logs', [MarketplaceSyncLogController::class, 'index'])->middleware('can:marketplace.view')->name('sync-logs');
        Route::post('sync-logs/retry-stock', [MarketplaceSyncLogController::class, 'retryStock'])->middleware('can:marketplace.view')->name('sync-logs.retry-stock');
        Route::post('sync-logs/retry-push', [MarketplaceSyncLogController::class, 'retryPush'])->middleware('can:marketplace.view')->name('sync-logs.retry-push');
        Route::post('sync-logs/failed-jobs/retry/{job?}', [MarketplaceSyncLogController::class, 'retryJob'])->middleware('can:marketplace.view')->name('sync-logs.retry-job');
        Route::delete('sync-logs/failed-jobs/{job?}', [MarketplaceSyncLogController::class, 'forgetJob'])->middleware('can:marketplace.view')->name('sync-logs.forget-job');
        Route::get('settings', [MarketplaceController::class, 'settings'])->middleware('can:marketplace.settings')->name('settings');
    });

    // Integrasi Shopee Open Platform (app Seller In House System). Shopee
    // mengarahkan pemilik toko kembali ke shopee/callback setelah otorisasi.
    Route::prefix('shopee')->name('shopee.')->group(function () {
        // Halaman lama digabung ke menu Marketplace; URL lama tetap diarahkan.
        Route::get('settings', fn () => redirect()->route('marketplace.settings', ['tab' => 'shopee']))->name('settings.edit');
        Route::put('settings', [ShopeeSettingController::class, 'update'])->middleware('can:shopee.settings')->name('settings.update');

        Route::get('shops', fn () => redirect()->route('marketplace.shops', ['platform' => 'shopee']))->name('shops.index');
        Route::post('shops/connect', [ShopeeShopController::class, 'connect'])->middleware('can:shopee.connect')->name('shops.connect');
        Route::get('callback', [ShopeeShopController::class, 'callback'])->middleware('can:shopee.connect')->name('callback');
        Route::put('shops/{shop}', [ShopeeShopController::class, 'update'])->middleware('can:shopee.connect')->name('shops.update');
        Route::post('shops/{shop}/refresh', [ShopeeShopController::class, 'refresh'])->middleware('can:shopee.connect')->name('shops.refresh');
        Route::post('shops/{shop}/sync', [ShopeeShopController::class, 'sync'])->middleware('can:shopee.sync')->name('shops.sync');
        Route::delete('shops/{shop}', [ShopeeShopController::class, 'destroy'])->middleware('can:shopee.connect')->name('shops.destroy');

        Route::get('products', fn () => redirect()->route('marketplace.products', ['platform' => 'shopee']))->name('products.index');
        Route::get('mapping-targets', [ShopeeSkuMappingController::class, 'lookup'])->middleware('can:shopee.mapping')->name('mappings.lookup');
        Route::get('shops/{shop}/mappings', [ShopeeSkuMappingController::class, 'index'])->middleware('can:shopee.view')->name('mappings.index');
        Route::post('shops/{shop}/mappings', [ShopeeSkuMappingController::class, 'store'])->middleware('can:shopee.mapping')->name('mappings.store');
        Route::post('shops/{shop}/mappings/auto-match', [ShopeeSkuMappingController::class, 'autoMatch'])->middleware('can:shopee.mapping')->name('mappings.auto-match');
        Route::post('shops/{shop}/mappings/pull', [ShopeeSkuMappingController::class, 'pull'])->middleware('can:shopee.mapping')->name('mappings.pull');
        Route::post('shops/{shop}/mappings/fix', [ShopeeSkuMappingController::class, 'fix'])->middleware('can:shopee.mapping')->name('mappings.fix');
        Route::post('shops/{shop}/mappings/retry-stock', [ShopeeSkuMappingController::class, 'retryStock'])->middleware('can:shopee.sync')->name('mappings.retry-stock');
        Route::post('shops/{shop}/mappings/{mapping}/not-bundle', [ShopeeSkuMappingController::class, 'notBundle'])->middleware('can:shopee.mapping')->name('mappings.not-bundle');
        Route::put('shops/{shop}/mappings/{mapping}', [ShopeeSkuMappingController::class, 'update'])->middleware('can:shopee.mapping')->name('mappings.update');
        Route::delete('shops/{shop}/mappings/{mapping}', [ShopeeSkuMappingController::class, 'destroy'])->middleware('can:shopee.mapping')->name('mappings.destroy');
    });

    // Integrasi TikTok Shop Partner Center. TikTok mengarahkan pemilik toko
    // kembali ke tiktok/callback setelah otorisasi.
    Route::prefix('tiktok')->name('tiktok.')->group(function () {
        Route::get('settings', fn () => redirect()->route('marketplace.settings', ['tab' => 'tiktok']))->name('settings.edit');
        Route::put('settings', [TiktokSettingController::class, 'update'])->middleware('can:tiktok.settings')->name('settings.update');

        Route::get('shops', fn () => redirect()->route('marketplace.shops', ['platform' => 'tiktok']))->name('shops.index');
        Route::post('shops/connect', [TiktokShopController::class, 'connect'])->middleware('can:tiktok.connect')->name('shops.connect');
        Route::get('callback', [TiktokShopController::class, 'callback'])->middleware('can:tiktok.connect')->name('callback');
        Route::post('callback', [TiktokShopController::class, 'confirm'])->middleware('can:tiktok.connect')->name('callback.confirm');
        Route::put('shops/{shop}', [TiktokShopController::class, 'update'])->middleware('can:tiktok.connect')->name('shops.update');
        Route::post('shops/{shop}/refresh', [TiktokShopController::class, 'refresh'])->middleware('can:tiktok.connect')->name('shops.refresh');
        Route::post('shops/{shop}/sync', [TiktokShopController::class, 'sync'])->middleware('can:tiktok.sync')->name('shops.sync');
        Route::delete('shops/{shop}', [TiktokShopController::class, 'destroy'])->middleware('can:tiktok.connect')->name('shops.destroy');

        Route::get('mapping-targets', [ShopeeSkuMappingController::class, 'lookup'])->middleware('can:tiktok.mapping')->name('mappings.lookup');
        Route::get('shops/{shop}/mappings', [TiktokSkuMappingController::class, 'index'])->middleware('can:tiktok.view')->name('mappings.index');
        Route::post('shops/{shop}/mappings', [TiktokSkuMappingController::class, 'store'])->middleware('can:tiktok.mapping')->name('mappings.store');
        Route::post('shops/{shop}/mappings/auto-match', [TiktokSkuMappingController::class, 'autoMatch'])->middleware('can:tiktok.mapping')->name('mappings.auto-match');
        Route::post('shops/{shop}/mappings/pull', [TiktokSkuMappingController::class, 'pull'])->middleware('can:tiktok.mapping')->name('mappings.pull');
        Route::post('shops/{shop}/mappings/fix', [TiktokSkuMappingController::class, 'fix'])->middleware('can:tiktok.mapping')->name('mappings.fix');
        Route::post('shops/{shop}/mappings/retry-stock', [TiktokSkuMappingController::class, 'retryStock'])->middleware('can:tiktok.sync')->name('mappings.retry-stock');
        Route::post('shops/{shop}/mappings/{mapping}/not-bundle', [TiktokSkuMappingController::class, 'notBundle'])->middleware('can:tiktok.mapping')->name('mappings.not-bundle');
        Route::put('shops/{shop}/mappings/{mapping}', [TiktokSkuMappingController::class, 'update'])->middleware('can:tiktok.mapping')->name('mappings.update');
        Route::delete('shops/{shop}/mappings/{mapping}', [TiktokSkuMappingController::class, 'destroy'])->middleware('can:tiktok.mapping')->name('mappings.destroy');
    });

    // Aplikasi Android Optima Gudang: halaman download di web, dan halaman mobile (/m)
    // yang dimuat aplikasi. Login aplikasi butuh mobile.access; tiap menu di dalamnya
    // tetap dijaga permission fiturnya masing-masing.
    Route::get('aplikasi-android', [MobileAppController::class, 'page'])->middleware('can:mobile.access')->name('mobile.app');
    // Versi APK: upload APK baru, catatan perubahan & tanda wajib update.
    Route::prefix('aplikasi-android/versi')->name('mobile.releases.')->middleware('can:mobile.releases')->group(function () {
        Route::get('create', [MobileReleaseController::class, 'create'])->name('create');
        Route::post('/', [MobileReleaseController::class, 'store'])->name('store');
        Route::get('{release}/edit', [MobileReleaseController::class, 'edit'])->name('edit');
        Route::put('{release}', [MobileReleaseController::class, 'update'])->name('update');
        Route::delete('{release}', [MobileReleaseController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('m')->name('mobile.')->middleware(['can:mobile.access', 'idempotent'])->group(function () {
        Route::get('/', [MobileHomeController::class, 'index'])->name('home');
        Route::post('warehouse', [MobileHomeController::class, 'warehouse'])->name('warehouse');
        Route::get('account', [MobileHomeController::class, 'account'])->name('account');
        Route::get('outbox', [MobileHomeController::class, 'outbox'])->name('outbox');
        Route::get('offline', [MobileHomeController::class, 'offline'])->name('offline');
        Route::get('session', [MobileHomeController::class, 'session'])->name('session');
        Route::get('app-version', [MobileAppController::class, 'version'])->name('version');
        Route::get('catalog', MobileCatalogController::class)->name('catalog');
        Route::get('scan', MobileScanController::class)->name('scan');
        Route::get('print', MobilePrintController::class)->name('print');

        Route::middleware('can:sales.fulfill')->group(function () {
            // Ambil Barang: pesanan Dikonfirmasi diambil urut jalur gudang, scan bin & barang opsional.
            Route::get('pick', [MobilePickController::class, 'index'])->name('pick');
            Route::get('pick/queue', [MobilePickController::class, 'queue'])->name('pick.queue');
            Route::get('pick/lines', [MobilePickController::class, 'lines'])->name('pick.lines');
            Route::post('pick/{order}', [MobilePickController::class, 'store'])->name('pick.store');
            Route::get('qc', [MobileQcController::class, 'index'])->name('qc');
            Route::get('qc/queue', [MobileQcController::class, 'queue'])->name('qc.queue');
            Route::get('qc/find', [MobileQcController::class, 'find'])->name('qc.find');
            Route::post('qc/{order}', [MobileQcController::class, 'store'])->name('qc.store');
            Route::post('qc/{order}/hold', [MobileQcController::class, 'hold'])->name('qc.hold');
            Route::post('qc/{order}/release', [MobileQcController::class, 'release'])->name('qc.release');
            Route::post('qc/{order}/substitute', [MobileQcController::class, 'substitute'])->middleware('can:sales.qc_substitute')->name('qc.substitute');
            Route::get('handover', [MobileHandoverController::class, 'index'])->name('handover');
            Route::post('handover/scan', [MobileHandoverController::class, 'scan'])->name('handover.scan');
            Route::get('handover/{handover}', [MobileHandoverController::class, 'show'])->name('handover.show');
            Route::post('handover/{handover}/sign', [MobileHandoverController::class, 'sign'])->name('handover.sign');
            Route::get('handover/{handover}/manifest', [MobileHandoverController::class, 'manifest'])->name('handover.manifest');
        });

        Route::get('receipts', [MobileReceiptController::class, 'mobileIndex'])->middleware('can:receipts.create')->name('receipts');
        Route::get('receipts/create', [MobileReceiptController::class, 'mobileCreate'])->middleware('can:receipts.create')->name('receipts.create');
        Route::post('receipts', [MobileReceiptController::class, 'mobileStore'])->middleware('can:receipts.create')->name('receipts.store');
        Route::get('receipts/{receipt}', [MobileReceiptController::class, 'mobileShow'])->middleware('can:receipts.view')->name('receipts.show');
        Route::post('receipts/{receipt}/receive', [MobileReceiptController::class, 'mobileReceive'])->middleware('can:receipts.receive')->name('receipts.receive');
        Route::post('receipts/{receipt}/approve', [MobileReceiptController::class, 'mobileApprove'])->middleware('can:receipts.approve')->name('receipts.approve');
        Route::post('receipts/{receipt}/reject', [MobileReceiptController::class, 'mobileReject'])->middleware('can:receipts.approve')->name('receipts.reject');

        // Transfer Masuk: kiriman antar gudang Dalam Perjalanan ke gudang aktif, diterima dari HP (scan QR surat jalan).
        Route::get('transfers', [MobileTransferController::class, 'index'])->middleware('can:inventory.view')->name('transfers');
        Route::get('transfers/{transfer}', [MobileTransferController::class, 'show'])->middleware('can:inventory.view')->name('transfers.show');
        Route::post('transfers/{transfer}/receive', [MobileTransferController::class, 'receive'])->middleware('can:inventory.create')->name('transfers.receive');

        // Putaway terpisah: antrean dokumen Menunggu Putaway, scan koli / SKU lalu scan rak.
        Route::get('putaway', [MobilePutawayController::class, 'index'])->middleware('can:receipts.putaway')->name('putaway');
        // Transfer masuk ke gudang berputaway terpisah ikut antrean yang sama (didaftarkan sebelum {receipt} supaya "t" tidak dianggap id).
        Route::get('putaway/t/{transfer}', [MobilePutawayController::class, 'showTransfer'])->middleware('can:receipts.putaway')->name('putaway.transfer');
        Route::get('putaway/t/{transfer}/find', [MobilePutawayController::class, 'findTransfer'])->middleware('can:receipts.putaway')->name('putaway.transfer.find');
        Route::post('putaway/t/{transfer}', [MobilePutawayController::class, 'storeTransfer'])->middleware('can:receipts.putaway')->name('putaway.transfer.store');
        Route::get('putaway/{receipt}', [MobilePutawayController::class, 'show'])->middleware('can:receipts.putaway')->name('putaway.show');
        Route::get('putaway/{receipt}/find', [MobilePutawayController::class, 'find'])->middleware('can:receipts.putaway')->name('putaway.find');
        Route::post('putaway/{receipt}', [MobilePutawayController::class, 'store'])->middleware('can:receipts.putaway')->name('putaway.store');

        // Koli: scan QR koli → isi & rak, ambil sebagian, pindah rak dengan scan label rak.
        Route::get('cartons', [MobileCartonController::class, 'index'])->middleware('can:cartons.view')->name('cartons');
        Route::get('cartons/find', [MobileCartonController::class, 'find'])->middleware('can:cartons.view')->name('cartons.find');
        Route::post('cartons/{carton}/take', [MobileCartonController::class, 'take'])->middleware('can:cartons.manage')->name('cartons.take');
        Route::post('cartons/{carton}/move', [MobileCartonController::class, 'move'])->middleware('can:cartons.manage')->name('cartons.move');

        Route::get('opname', [MobileOpnameController::class, 'index'])->middleware('can:opname.create')->name('opname');
        Route::get('opname/{count}', [MobileOpnameController::class, 'show'])->middleware('can:opname.create')->name('opname.show');
        Route::get('opname/{count}/lines', [MobileOpnameController::class, 'lines'])->middleware('can:opname.create')->name('opname.lines');
        Route::post('opname/{count}', [MobileOpnameController::class, 'save'])->middleware('can:opname.create')->name('opname.save');

        Route::get('stock-check', [MobileStockCheckController::class, 'mobileIndex'])->middleware('can:adjustments.create')->name('stock-check');
        Route::get('stock-check/bin', [MobileStockCheckController::class, 'bin'])->middleware('can:adjustments.create')->name('stock-check.bin');
        Route::post('stock-check', [MobileStockCheckController::class, 'mobileStore'])->middleware('can:adjustments.create')->name('stock-check.store');

        Route::get('returns', [MobileReturnController::class, 'mobileIndex'])->middleware('can:returns.create')->name('returns');
        Route::post('returns', [MobileReturnController::class, 'mobileStore'])->middleware('can:returns.create')->name('returns.store');

        // Hanya membaca: cek stok per SKU dan laporan yang sama dengan menu Laporan web.
        Route::get('stock', [MobileStockController::class, 'index'])->middleware('can:inventory.view')->name('stock');
        Route::get('stock/search', [MobileStockController::class, 'search'])->middleware('can:inventory.view')->name('stock.search');
        Route::get('stock/{variant}', [MobileStockController::class, 'show'])->middleware('can:inventory.view')->name('stock.show');
        Route::get('reports', [MobileReportController::class, 'index'])->middleware('can:reports.view')->name('reports');
        Route::get('reports/{report}/data', [MobileReportController::class, 'data'])->middleware('can:reports.view')->name('reports.data');
        Route::get('reports/{report}', [MobileReportController::class, 'show'])->middleware('can:reports.view')->name('reports.show');

        // Rapikan Gudang: tugas pindah barang dari posisi stok nyata, pindah lokasi dengan scan
        // (Transfer Lokasi), saran lokasi tetap, dan Cek Rak.
        Route::get('tidy', [MobileTidyController::class, 'index'])->middleware('can:inventory.placement')->name('tidy');
        Route::get('tidy/tasks', [MobileTidyController::class, 'tasks'])->middleware('can:inventory.placement')->name('tidy.tasks');
        Route::get('tidy/suggestions', [MobileTidyController::class, 'suggestions'])->middleware('can:inventory.placement')->name('tidy.suggestions');
        Route::get('tidy/find', [MobileTidyController::class, 'find'])->middleware('can:inventory.placement')->name('tidy.find');
        Route::post('tidy/move', [MobileTidyController::class, 'move'])->middleware('can:inventory.placement')->name('tidy.move');
        Route::post('tidy/fix', [MobileTidyController::class, 'fix'])->middleware('can:inventory.placement')->name('tidy.fix');

        // Kelola Lokasi: zona, rak & bin gudang aktif, permission sama dengan Master Gudang web.
        Route::prefix('locations')->name('locations.')->group(function () {
            Route::middleware('can:warehouses.view')->group(function () {
                Route::get('/', [MobileLocationController::class, 'index'])->name('index');
                Route::get('zones', [MobileLocationController::class, 'zones'])->name('zones');
                Route::get('racks', [MobileLocationController::class, 'racks'])->name('racks');
                Route::get('bins', [MobileLocationController::class, 'bins'])->name('bins');
                Route::get('find', [MobileLocationController::class, 'find'])->name('find');
            });
            Route::middleware('can:warehouses.create')->group(function () {
                Route::post('zones', [MobileLocationController::class, 'storeZone'])->name('zones.store');
                Route::post('racks', [MobileLocationController::class, 'storeRack'])->name('racks.store');
                Route::post('racks/{rack}/generate', [MobileLocationController::class, 'generateBins'])->name('racks.generate');
                Route::post('bins', [MobileLocationController::class, 'storeBin'])->name('bins.store');
            });
            Route::middleware('can:warehouses.edit')->group(function () {
                Route::post('zones/{zone}', [MobileLocationController::class, 'updateZone'])->name('zones.update');
                Route::post('racks/{rack}', [MobileLocationController::class, 'updateRack'])->name('racks.update');
                Route::post('bins/{bin}', [MobileLocationController::class, 'updateBin'])->name('bins.update');
            });
            Route::middleware('can:warehouses.delete')->group(function () {
                Route::post('zones/{zone}/delete', [MobileLocationController::class, 'destroyZone'])->name('zones.destroy');
                Route::post('racks/{rack}/delete', [MobileLocationController::class, 'destroyRack'])->name('racks.destroy');
                Route::post('bins/{bin}/delete', [MobileLocationController::class, 'destroyBin'])->name('bins.destroy');
            });
        });

        // Set lokasi tetap SKU: scan SKU lalu scan rak; hanya mengubah penugasan bin, bukan stok.
        Route::get('sku-location', [MobileSkuLocationController::class, 'index'])->middleware('can:inventory.fixed_location')->name('sku-location');
        Route::get('sku-location/find', [MobileSkuLocationController::class, 'find'])->middleware('can:inventory.fixed_location')->name('sku-location.find');
        Route::post('sku-location/{variant}', [MobileSkuLocationController::class, 'update'])->middleware('can:inventory.fixed_location')->name('sku-location.update');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->middleware('can:users.create')->name('users.create');
        Route::post('users', [UserController::class, 'store'])->middleware('can:users.create')->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->middleware('can:users.edit')->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->middleware('can:users.edit')->name('users.update');
        Route::patch('users/{user}/status', [UserController::class, 'toggleStatus'])->middleware('can:users.edit')->name('users.status');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('can:users.delete')->name('users.destroy');

        Route::get('roles', [RoleController::class, 'index'])->middleware('can:roles.view')->name('roles.index');
        Route::get('roles/create', [RoleController::class, 'create'])->middleware('can:roles.create')->name('roles.create');
        Route::post('roles', [RoleController::class, 'store'])->middleware('can:roles.create')->name('roles.store');
        Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->middleware('can:roles.edit')->name('roles.edit');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.edit')->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.delete')->name('roles.destroy');

        Route::get('activity', [ActivityLogController::class, 'index'])->middleware('can:activity.view')->name('activity.index');

        // Performa halaman: ringkasan waktu respons per route dan daftar request lambat.
        Route::get('performance', [PerformanceController::class, 'index'])->middleware('can:performance.view')->name('performance.index');

        // Backup database: otomatis tiap hari lewat scheduler, atau manual dari sini.
        Route::get('backups', [BackupController::class, 'index'])->middleware('can:backups.view')->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->middleware('can:backups.create')->name('backups.store');
        Route::get('backups/{name}', [BackupController::class, 'download'])->middleware('can:backups.view')->name('backups.download');
        Route::delete('backups/{name}', [BackupController::class, 'destroy'])->middleware('can:backups.delete')->name('backups.destroy');
    });
});
