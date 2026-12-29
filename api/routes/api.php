<?php

use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CheckoutOrderController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ExtraController;
use App\Http\Controllers\Api\V1\ComboController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentVerificationController;
use App\Http\Controllers\Api\V1\RayoflowOrderFeedController;
use App\Http\Controllers\Api\V1\RayoflowOrderStatusController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserRoleController;
use App\Http\Controllers\Api\V1\UserBranchAccessController;
use App\Http\Controllers\Api\V1\LogController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\XetuxCatalogueController;
use App\Http\Controllers\Api\V1\BcvExchangeRateController;
use App\Http\Controllers\Api\V1\DeliveryPriceController;
use App\Http\Controllers\Api\V1\DeliveryRequestController;
use App\Http\Controllers\Api\V1\DeliveryZoneController;
use App\Http\Controllers\Api\V1\HomeSettingsController;
use App\Http\Controllers\Api\V1\ContactMessageController;
use App\Http\Controllers\Api\V1\XetuxProductMappingController;
use App\Http\Controllers\Api\V1\PanelAccessController;
use App\Http\Middleware\PanelAccounts;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Auth
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/panel-login', [PanelAccessController::class, 'login']);
    Route::get('panel-access/status', [PanelAccessController::class, 'status']);
    Route::get('panel-access/session', [PanelAccessController::class, 'session']);
    Route::get('panel-access/requests', [PanelAccessController::class, 'index']);
    Route::post('panel-access/decision', [PanelAccessController::class, 'decide']);

    Route::get('deliveryprice', DeliveryPriceController::class);

    // Zonas y tarifas de delivery: el precio es público, lo demás exige sesión y permiso por sede.
    Route::get('delivery/quote', [DeliveryZoneController::class, 'quote']);
    Route::get('delivery/me', [DeliveryZoneController::class, 'me']);
    // Valoración: el comprador entra con el token de su solicitud.
    Route::post('delivery/requests', [DeliveryRequestController::class, 'store'])->middleware('throttle:20,1');
    Route::get('delivery/requests/{token}', [DeliveryRequestController::class, 'show']);
    Route::post('delivery/requests/{token}/decision', [DeliveryRequestController::class, 'decide']);
    Route::get('delivery/inbox', [DeliveryRequestController::class, 'inbox']);
    Route::prefix('delivery/branches/{branch}')->whereNumber('branch')->group(function () {
        Route::get('config', [DeliveryZoneController::class, 'show']);
        Route::put('config', [DeliveryZoneController::class, 'update']);
        Route::get('simulate', [DeliveryZoneController::class, 'simulate']);
        Route::post('publish', [DeliveryZoneController::class, 'publish']);
        Route::get('versions', [DeliveryZoneController::class, 'versions']);
        Route::post('restore', [DeliveryZoneController::class, 'restore']);
        Route::get('people', [DeliveryZoneController::class, 'people']);
        Route::put('people', [DeliveryZoneController::class, 'allow']);
        Route::get('logs', [DeliveryZoneController::class, 'logs']);
        Route::get('requests', [DeliveryRequestController::class, 'index']);
        Route::post('requests/{id}', [DeliveryRequestController::class, 'attend'])->whereNumber('id');
    });

    // Productos que salen en el inicio de la tienda.
    Route::get('home-settings', [HomeSettingsController::class, 'show']);
    Route::put('home-settings', [HomeSettingsController::class, 'update']);

    Route::get('bcv', BcvExchangeRateController::class);

    Route::get('xetux/catalogue/combo-products', [XetuxCatalogueController::class, 'comboProducts']);
    Route::get('xetux/catalogue/extra-products', [XetuxCatalogueController::class, 'extraProducts']);
    Route::get('xetux/catalogue/included-products', [XetuxCatalogueController::class, 'includedProducts']);
    Route::get('xetux/catalogue/roll-combination-options', [XetuxCatalogueController::class, 'rollCombinationOptions']);

    // Branches
    Route::apiResource('branches', BranchController::class);
    
    // Customers
    Route::apiResource('customers', CustomerController::class);
    
    // Products
    Route::apiResource('products', ProductController::class);
    Route::put('products/{product}/extras', [ProductController::class, 'syncExtras']);
    
    // Extras
    Route::post('extras/sync-drink-families', [ExtraController::class, 'syncDrinkFamilies']);
    Route::put('extras/{extra}/extras', [ExtraController::class, 'syncChildren']);
    Route::put('extras/{extra}/hidden-products', [ExtraController::class, 'syncHiddenProducts']);
    Route::apiResource('extras', ExtraController::class);

    // Contáctanos (la web envía, el admin lee). Límite para que no llenen la tabla con spam.
    Route::post('contact-messages', [ContactMessageController::class, 'store'])->middleware('throttle:5,1');
    Route::apiResource('contact-messages', ContactMessageController::class)->only(['index', 'show']);

    // Configuración Xetux del admin
    Route::apiResource('xetux-product-mappings', XetuxProductMappingController::class);
    
    // Combos
    Route::apiResource('combos', ComboController::class);
    Route::put('combos/{combo}/extras', [ComboController::class, 'syncExtras']);
    Route::put('combos/{combo}/included-products', [ComboController::class, 'syncIncludedProducts']);
    
    // Orders
    Route::post('checkout/xetux-preview', [CheckoutOrderController::class, 'previewXetux']);
    Route::post('checkout', [CheckoutOrderController::class, 'store']);
    Route::apiResource('orders', OrderController::class);
    Route::post('orders/{order}/generate-tracking-link', [OrderController::class, 'generateTrackingLink']);
    
    // Pedidos para la sección Pedidos de RayoFlow (con el secreto compartido, no es público)
    Route::get('rayoflow/orders', RayoflowOrderFeedController::class)->middleware('throttle:120,1');
    Route::get('rayoflow/order-status-options', [RayoflowOrderStatusController::class, 'options'])->middleware('throttle:120,1');
    Route::put('rayoflow/orders/{order}/status', [RayoflowOrderStatusController::class, 'update'])->middleware('throttle:60,1');
    Route::put('rayoflow/orders/{order}/delivery', [RayoflowOrderStatusController::class, 'assignDelivery'])->middleware('throttle:60,1');

    // Public order tracking endpoint (no authentication required)
    Route::get('orders/tracking/{trackingToken}', [OrderController::class, 'showByTrackingToken']);
    
    // Payments
    Route::get('payments/generate-status-link', [PaymentController::class, 'generateStatusLink']);
    Route::get('payments/status-view/{token}', [PaymentController::class, 'showByStatusViewToken']);
    Route::post('payments/status-view/{token}/submit-proof', [PaymentController::class, 'submitProofByStatusViewToken']);
    Route::get('payments/{payment}/xetux-preview', [PaymentController::class, 'previewXetux']);
    Route::put('payments/{payment}/note', [PaymentController::class, 'updateNote']);
    Route::apiResource('payments', PaymentController::class);
    
    // Payment Verifications
    Route::apiResource('payment-verifications', PaymentVerificationController::class);
    
    // Cuentas del panel: exigen una sesión real.
    Route::middleware(PanelAccounts::class)->group(function () {
        Route::apiResource('users', UserController::class);
        Route::apiResource('user-roles', UserRoleController::class);
        Route::put('user-roles/{userRole}/permissions', [UserRoleController::class, 'syncPermissions']);
        Route::apiResource('user-branch-access', UserBranchAccessController::class);
        Route::apiResource('permissions', PermissionController::class);
    });
    
    // Logs (index, show, store for CRUD action tracking)
    Route::apiResource('logs', LogController::class)->only(['index', 'show', 'store']);
});

