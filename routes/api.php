<?php

use App\Http\Controllers\Api\Mobile\V1\ActivityController as MobileActivityController;
use App\Http\Controllers\Api\Mobile\V1\AreviaController as MobileAreviaController;
use App\Http\Controllers\Api\Mobile\V1\AuthController as MobileAuthController;
use App\Http\Controllers\Api\Mobile\V1\CommercialLeadController as MobileCommercialLeadController;
use App\Http\Controllers\Api\Mobile\V1\CommercialRouteController as MobileCommercialRouteController;
use App\Http\Controllers\Api\Mobile\V1\CustomerController as MobileCustomerController;
use App\Http\Controllers\Api\Mobile\V1\DeviceController as MobileDeviceController;
use App\Http\Controllers\Api\Mobile\V1\ExpenseClaimController as MobileExpenseClaimController;
use App\Http\Controllers\Api\Mobile\V1\HumanResourcesController as MobileHumanResourcesController;
use App\Http\Controllers\Api\Mobile\V1\InstallationController as MobileInstallationController;
use App\Http\Controllers\Api\Mobile\V1\InstallationRecordController as MobileInstallationRecordController;
use App\Http\Controllers\Api\Mobile\V1\MaterialRequestController as MobileMaterialRequestController;
use App\Http\Controllers\Api\Mobile\V1\NotificationController as MobileNotificationController;
use App\Http\Controllers\Api\Mobile\V1\PasskeyController as MobilePasskeyController;
use App\Http\Controllers\Api\Mobile\V1\PurchaseReceiptController as MobilePurchaseReceiptController;
use App\Http\Controllers\Api\Mobile\V1\QuoteController as MobileQuoteController;
use App\Http\Controllers\Api\Mobile\V1\StockController as MobileStockController;
use App\Http\Controllers\Api\Mobile\V1\StockCountController as MobileStockCountController;
use App\Http\Controllers\Api\Mobile\V1\StockLossController as MobileStockLossController;
use App\Http\Controllers\Api\Mobile\V1\StoreWebOrderController as MobileStoreWebOrderController;
use App\Http\Controllers\Api\Mobile\V1\TodayController as MobileTodayController;
use App\Http\Controllers\Api\Mobile\V1\VehicleController as MobileVehicleController;
use App\Http\Controllers\Api\Mobile\V1\WarehouseController as MobileWarehouseController;
use App\Http\Controllers\Api\Mobile\V1\WorkOrderController as MobileWorkOrderController;
use App\Http\Controllers\CommercialFieldController;
use App\Http\Controllers\LocationController;
use App\Http\Middleware\EnsureMobileAccess;
use App\Http\Middleware\EnsureMobileIdempotency;
use Illuminate\Support\Facades\Route;

Route::prefix('locations')->middleware('throttle:120,1')->group(function () {
    Route::get('countries', [LocationController::class, 'countries']);
    Route::get('provinces', [LocationController::class, 'provinces']);
    Route::get('municipalities', [LocationController::class, 'municipalities']);
    Route::get('localities', [LocationController::class, 'localities']);
    Route::get('postal-codes/{code}', [LocationController::class, 'postalCode']);
});

Route::prefix('mobile/v1')->name('api.mobile.v1.')->group(function () {
    Route::post('auth/login', [MobileAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.login');

    Route::post('auth/passkeys/options', [MobilePasskeyController::class, 'loginOptions'])->middleware('throttle:20,1')->name('auth.passkeys.options');
    Route::post('auth/passkeys/login', [MobilePasskeyController::class, 'login'])->middleware('throttle:10,1')->name('auth.passkeys.login');

    Route::middleware(['auth:sanctum', EnsureMobileAccess::class])->group(function () {
        Route::get('passkeys', [MobilePasskeyController::class, 'index'])->name('passkeys.index');
        Route::post('passkeys/options', [MobilePasskeyController::class, 'registrationOptions'])->middleware('throttle:10,1')->name('passkeys.options');
        Route::post('passkeys', [MobilePasskeyController::class, 'store'])->middleware('throttle:10,1')->name('passkeys.store');
        Route::delete('passkeys/{passkey}', [MobilePasskeyController::class, 'destroy'])->whereNumber('passkey')->name('passkeys.destroy');
        Route::get('me', [MobileAuthController::class, 'me'])->name('me');
        Route::delete('auth/token', [MobileAuthController::class, 'logout'])->name('auth.logout');
        Route::put('devices/{deviceId}', [MobileDeviceController::class, 'update'])->whereUuid('deviceId')->name('devices.update');
        Route::delete('devices/{deviceId}', [MobileDeviceController::class, 'destroy'])->whereUuid('deviceId')->name('devices.destroy');
        Route::post('commercial/field/routes', [CommercialFieldController::class, 'assignRoute'])->middleware(['can:supervise-commercial-field', EnsureMobileIdempotency::class])->name('commercial.field.routes.assign');
        Route::get('commercial/field', [CommercialFieldController::class, 'index'])->middleware('can:access-commercial-field')->name('commercial.field.index');
        Route::middleware(['can:record-commercial-field', EnsureMobileIdempotency::class])->prefix('commercial/field')->name('commercial.field.')->group(function () {
            Route::post('visits', [CommercialFieldController::class, 'store'])->name('visits.store');
            Route::post('sessions', [CommercialFieldController::class, 'start'])->name('sessions.start');
            Route::patch('sessions/{session}/stop', [CommercialFieldController::class, 'stop'])->name('sessions.stop');
            Route::post('visits/{visit}/convert', [CommercialFieldController::class, 'convert'])->middleware('can:manage-customers')->name('visits.convert');
        });
        Route::get('commercial/dashboard', [MobileCommercialLeadController::class, 'index'])
            ->middleware('can:manage-customers')
            ->name('commercial.dashboard');
        Route::get('commercial/location/reverse', [MobileCommercialLeadController::class, 'reverseGeocode'])
            ->middleware(['can:manage-customers', 'throttle:30,1'])
            ->name('commercial.location.reverse');
        Route::post('commercial/leads', [MobileCommercialLeadController::class, 'store'])
            ->middleware(['can:manage-customers', EnsureMobileIdempotency::class])
            ->name('commercial.leads.store');
        Route::get('commercial/routes/current', [MobileCommercialRouteController::class, 'show'])
            ->middleware('can:manage-customers')
            ->name('commercial.routes.current');
        Route::post('commercial/routes', [MobileCommercialRouteController::class, 'store'])
            ->middleware(['can:manage-customers', EnsureMobileIdempotency::class])
            ->name('commercial.routes.store');
        Route::patch('commercial/routes/{routePlan}/stops/{routeStop}/arrive', [MobileCommercialRouteController::class, 'arrive'])
            ->middleware(['can:manage-customers', EnsureMobileIdempotency::class])
            ->name('commercial.routes.stops.arrive');
        Route::patch('commercial/routes/{routePlan}/stops/{routeStop}/complete', [MobileCommercialRouteController::class, 'complete'])
            ->middleware(['can:manage-customers', EnsureMobileIdempotency::class])
            ->name('commercial.routes.stops.complete');
        Route::get('activities', [MobileActivityController::class, 'index'])->name('activities.index');
        Route::get('activities/{activity}', [MobileActivityController::class, 'show'])->name('activities.show');
        Route::patch('activities/{activity}/status', [MobileActivityController::class, 'changeStatus'])->middleware(EnsureMobileIdempotency::class)->name('activities.status.update');
        Route::get('installations/{installation}', [MobileInstallationController::class, 'show'])->whereNumber('installation')->name('installations.show');
        Route::post('installations/{installation}/briefing', [MobileInstallationController::class, 'requestBriefing'])->whereNumber('installation')->middleware(['can:use-ai', 'throttle:arevia-briefings'])->name('installations.briefing.store');
        Route::get('installations/{installation}/briefing/{aiGeneration:uuid}', [MobileInstallationController::class, 'briefingStatus'])->whereNumber('installation')->middleware('can:use-ai')->name('installations.briefing.show');
        Route::post('installations/{installation}/monitoring/refresh', [MobileInstallationController::class, 'refreshMonitoring'])->whereNumber('installation')->middleware(['can:sync-installations', 'throttle:mobile-monitoring-refresh'])->name('installations.monitoring.refresh');
        Route::post('installations/{installation}/assets', [MobileInstallationRecordController::class, 'storeAsset'])->whereNumber('installation')->middleware(['can:manage-installation-assets', EnsureMobileIdempotency::class])->name('installations.assets.store');
        Route::post('installations/{installation}/assets/{asset}/replace', [MobileInstallationRecordController::class, 'replaceAsset'])->whereNumber(['installation', 'asset'])->middleware(['can:manage-installation-assets', EnsureMobileIdempotency::class])->name('installations.assets.replace');
        Route::post('installations/{installation}/assets/{asset}/rma', [MobileInstallationRecordController::class, 'storeRma'])->whereNumber(['installation', 'asset'])->middleware(['can:manage-installation-assets', EnsureMobileIdempotency::class])->name('installations.assets.rma.store');
        Route::post('installations/{installation}/service-tickets', [MobileInstallationRecordController::class, 'storeServiceTicket'])->whereNumber('installation')->middleware(['can:manage-operations', EnsureMobileIdempotency::class])->name('installations.service-tickets.store');
        Route::get('today', [MobileTodayController::class, 'show'])->name('today');
        Route::get('notifications', [MobileNotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [MobileNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [MobileNotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
        Route::get('customers', [MobileCustomerController::class, 'index'])->middleware(['can:manage-customers', 'throttle:60,1'])->name('customers.index');
        Route::get('customers/{person}', [MobileCustomerController::class, 'show'])->whereNumber('person')->middleware('can:manage-customers')->name('customers.show');
        Route::get('quotes/{quote}', [MobileQuoteController::class, 'show'])->whereNumber('quote')->middleware('can:manage-quotes')->name('quotes.show');
        Route::get('quotes/{quote}/pdf', [MobileQuoteController::class, 'pdf'])->whereNumber('quote')->middleware(['can:manage-quotes', 'throttle:30,1'])->name('quotes.pdf');
        Route::post('quotes/{quote}/acceptance', [MobileQuoteController::class, 'accept'])->whereNumber('quote')->middleware(['can:manage-quotes', EnsureMobileIdempotency::class])->name('quotes.acceptance');
        Route::prefix('arevia')->name('arevia.')->middleware('can:use-ai')->group(function () {
            Route::get('/', [MobileAreviaController::class, 'index'])->name('index');
            Route::post('messages', [MobileAreviaController::class, 'store'])->middleware(['throttle:arevia-messages', EnsureMobileIdempotency::class])->name('messages.store');
            Route::get('messages/{message}', [MobileAreviaController::class, 'show'])->whereNumber('message')->name('messages.show');
            Route::post('messages/{message}/feedback', [MobileAreviaController::class, 'feedback'])->whereNumber('message')->middleware(EnsureMobileIdempotency::class)->name('messages.feedback');
            Route::get('sources/{document}/versions/{version}', [MobileAreviaController::class, 'source'])->whereNumber(['document', 'version'])->name('sources.show');
        });
        Route::get('expense-claims', [MobileExpenseClaimController::class, 'index'])->name('expense-claims.index');
        Route::post('expense-claims', [MobileExpenseClaimController::class, 'store'])->middleware(EnsureMobileIdempotency::class)->name('expense-claims.store');
        Route::get('expense-claims/{claim}', [MobileExpenseClaimController::class, 'show'])->whereNumber('claim')->name('expense-claims.show');
        Route::post('expense-claims/{claim}/cancel', [MobileExpenseClaimController::class, 'cancel'])->whereNumber('claim')->middleware(EnsureMobileIdempotency::class)->name('expense-claims.cancel');
        Route::prefix('hr')->name('hr.')->group(function () {
            Route::get('me', [MobileHumanResourcesController::class, 'show'])->name('me');
            Route::get('calendar', [MobileHumanResourcesController::class, 'calendar'])->name('calendar');
            Route::post('leave', [MobileHumanResourcesController::class, 'storeLeave'])->middleware(EnsureMobileIdempotency::class)->name('leave.store');
            Route::post('leave/{leave}/cancel', [MobileHumanResourcesController::class, 'cancelLeave'])->whereNumber('leave')->middleware(EnsureMobileIdempotency::class)->name('leave.cancel');
            Route::post('tasks/{task}/complete', [MobileHumanResourcesController::class, 'completeTask'])->whereNumber('task')->middleware(EnsureMobileIdempotency::class)->name('tasks.complete');
            Route::get('documents/{document}/download', [MobileHumanResourcesController::class, 'downloadDocument'])->whereNumber('document')->middleware('throttle:30,1')->name('documents.download');
        });
        Route::get('stock/available', [MobileStockController::class, 'available'])->name('stock.available');
        Route::get('stock/products', [MobileStockController::class, 'products'])->name('stock.products');
        Route::prefix('material-requests')->name('material-requests.')->middleware('can:manage-operations')->group(function () {
            Route::get('/', [MobileMaterialRequestController::class, 'index'])->name('index');
            Route::post('/', [MobileMaterialRequestController::class, 'store'])->middleware(EnsureMobileIdempotency::class)->name('store');
            Route::get('{materialRequest}', [MobileMaterialRequestController::class, 'show'])->whereNumber('materialRequest')->name('show');
            Route::post('{materialRequest}/cancel', [MobileMaterialRequestController::class, 'cancel'])->whereNumber('materialRequest')->middleware(EnsureMobileIdempotency::class)->name('cancel');
            Route::post('{materialRequest}/lines/{line}/cancel', [MobileMaterialRequestController::class, 'cancelLine'])->whereNumber(['materialRequest', 'line'])->middleware(EnsureMobileIdempotency::class)->name('lines.cancel');
            Route::post('{materialRequest}/approve', [MobileMaterialRequestController::class, 'approve'])->whereNumber('materialRequest')->middleware(['can:review-material-requests', EnsureMobileIdempotency::class])->name('approve');
            Route::post('{materialRequest}/reject', [MobileMaterialRequestController::class, 'reject'])->whereNumber('materialRequest')->middleware(['can:review-material-requests', EnsureMobileIdempotency::class])->name('reject');
        });
        Route::middleware('can:receive-purchases')->group(function () {
            Route::get('purchase-receipts/expected', [MobilePurchaseReceiptController::class, 'expected'])->name('purchase-receipts.expected');
            Route::get('purchase-receipts/unexpected', [MobilePurchaseReceiptController::class, 'unexpectedIndex'])->name('purchase-receipts.unexpected.index');
            Route::post('purchase-receipts/unexpected', [MobilePurchaseReceiptController::class, 'unexpectedStore'])->middleware(EnsureMobileIdempotency::class)->name('purchase-receipts.unexpected.store');
            Route::get('purchase-orders/{purchaseDocument}', [MobilePurchaseReceiptController::class, 'show'])->whereNumber('purchaseDocument')->name('purchase-orders.show');
            Route::post('purchase-orders/{purchaseDocument}/receipts', [MobilePurchaseReceiptController::class, 'receive'])->whereNumber('purchaseDocument')->middleware(EnsureMobileIdempotency::class)->name('purchase-orders.receive');
        });
        Route::middleware('can:manage-operations')->group(function () {
            Route::get('warehouses', [MobileWarehouseController::class, 'index'])->name('warehouses.index');
            Route::get('warehouses/{warehouse}/stock', [MobileWarehouseController::class, 'stock'])->whereNumber('warehouse')->name('warehouses.stock');
            Route::get('stock/scan', [MobileStockController::class, 'scan'])->name('stock.scan');
            Route::get('stock/transfers', [MobileWarehouseController::class, 'transfers'])->name('stock.transfers.index');
            Route::post('stock/transfers', [MobileWarehouseController::class, 'transfer'])->middleware(EnsureMobileIdempotency::class)->name('stock.transfers.store');
        });
        Route::prefix('stock/counts')->name('stock.counts.')->middleware('can:manage-operations')->group(function () {
            Route::get('/', [MobileStockCountController::class, 'index'])->name('index');
            Route::post('/', [MobileStockCountController::class, 'store'])->middleware(EnsureMobileIdempotency::class)->name('store');
            Route::get('{count}', [MobileStockCountController::class, 'show'])->whereNumber('count')->name('show');
            Route::post('{count}/submit', [MobileStockCountController::class, 'submit'])->whereNumber('count')->middleware(EnsureMobileIdempotency::class)->name('submit');
            Route::post('{count}/approve', [MobileStockCountController::class, 'approve'])->whereNumber('count')->middleware(['can:manage-catalog', EnsureMobileIdempotency::class])->name('approve');
            Route::post('{count}/recount', [MobileStockCountController::class, 'recount'])->whereNumber('count')->middleware(['can:manage-catalog', EnsureMobileIdempotency::class])->name('recount');
        });
        Route::post('products/{product}/barcodes', [MobileStockController::class, 'linkBarcode'])->whereNumber('product')->middleware(['can:manage-catalog', EnsureMobileIdempotency::class])->name('products.barcodes.store');
        Route::prefix('store/web-orders')->name('store.web-orders.')->middleware('can:manage-store-orders')->group(function () {
            Route::get('/', [MobileStoreWebOrderController::class, 'index'])->name('index');
            Route::get('{order}', [MobileStoreWebOrderController::class, 'show'])->whereNumber('order')->name('show');
        });
        Route::get('stock/losses', [MobileStockLossController::class, 'index'])->name('stock-losses.index');
        Route::post('stock/losses', [MobileStockLossController::class, 'store'])->middleware(EnsureMobileIdempotency::class)->name('stock-losses.store');
        Route::get('stock/losses/{loss}', [MobileStockLossController::class, 'show'])->whereNumber('loss')->name('stock-losses.show');
        Route::post('stock/losses/{loss}/cancel', [MobileStockLossController::class, 'cancel'])->whereNumber('loss')->middleware(EnsureMobileIdempotency::class)->name('stock-losses.cancel');
        Route::get('vehicles', [MobileVehicleController::class, 'index'])->name('vehicles.index');
        Route::get('vehicle-reservations', [MobileVehicleController::class, 'reservations'])->name('vehicle-reservations.index');
        Route::post('vehicle-reservations', [MobileVehicleController::class, 'reserve'])->middleware(EnsureMobileIdempotency::class)->name('vehicle-reservations.store');
        Route::post('vehicle-reservations/{reservation}/cancel', [MobileVehicleController::class, 'cancel'])->whereNumber('reservation')->middleware(EnsureMobileIdempotency::class)->name('vehicle-reservations.cancel');
        Route::get('work-orders', [MobileWorkOrderController::class, 'index'])->name('work-orders.index');
        Route::get('work-orders/{workOrder}', [MobileWorkOrderController::class, 'show'])->name('work-orders.show');
        Route::patch('work-orders/{workOrder}/status', [MobileWorkOrderController::class, 'changeStatus'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.status.update');
        Route::patch('work-orders/{workOrder}/complete', [MobileWorkOrderController::class, 'complete'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.complete');
        Route::post('work-orders/{workOrder}/materials/unplanned', [MobileWorkOrderController::class, 'consumeUnplannedMaterial'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.materials.unplanned');
        Route::post('work-orders/{workOrder}/materials/{reservation}/consume', [MobileWorkOrderController::class, 'consumeMaterial'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.materials.consume');
        Route::post('work-orders/{workOrder}/materials/{reservation}/release', [MobileWorkOrderController::class, 'releaseMaterial'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.materials.release');
        Route::post('work-orders/{workOrder}/materials/{reservation}/return', [MobileWorkOrderController::class, 'returnMaterial'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.materials.return');
        Route::post('work-orders/{workOrder}/timer', [MobileWorkOrderController::class, 'startTimer'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.timer.start');
        Route::patch('time-entries/{timeEntry}/stop', [MobileWorkOrderController::class, 'stopTimer'])->whereNumber('timeEntry')->middleware(EnsureMobileIdempotency::class)->name('time-entries.stop');
        Route::patch('time-entries/client/{clientUuid}/stop', [MobileWorkOrderController::class, 'stopTimerByClient'])->whereUuid('clientUuid')->middleware(EnsureMobileIdempotency::class)->name('time-entries.stop-by-client');
        Route::patch('work-orders/{workOrder}/checklist/{item}', [MobileWorkOrderController::class, 'updateChecklist'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.checklist.update');
        Route::post('work-orders/{workOrder}/attachments', [MobileWorkOrderController::class, 'uploadAttachment'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.attachments.store');
        Route::post('work-orders/{workOrder}/signature', [MobileWorkOrderController::class, 'uploadSignature'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.signature.store');
        Route::post('work-orders/{workOrder}/arrivals', [MobileWorkOrderController::class, 'recordArrival'])->middleware(EnsureMobileIdempotency::class)->name('work-orders.arrivals.store');
    });
});
