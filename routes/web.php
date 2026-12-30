<?php

use App\Http\Controllers\Admin\CourierController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeliveryAvailabilityController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentReconciliationController;
use App\Http\Controllers\Admin\PaymentVerificationController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductUnitController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RouteController;
use App\Http\Controllers\Admin\ServiceZoneController;
use App\Http\Controllers\Admin\StockDispositionController;
use App\Http\Controllers\Admin\StockMovementController;
use App\Http\Controllers\Admin\StockOpnameController;
use App\Http\Controllers\Admin\StockReceiptController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\VehicleController;
use App\Http\Controllers\Courier\DeliveryController;
use App\Http\Controllers\CourierApplicationController;
use App\Http\Controllers\OrderInvoiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\User\AddressController;
use App\Http\Controllers\User\CartController;
use App\Http\Controllers\User\CheckoutController;
use App\Http\Controllers\User\HomeController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\OrderController;
use App\Http\Controllers\User\OrderPaymentController;
use App\Http\Controllers\User\ProductController;
use App\Http\Controllers\User\RecommendationController;
use App\Http\Controllers\User\ReverseGeocodeController;
use Illuminate\Support\Facades\Route;

// ===== BREEZE DEFAULT (profile settings, dashboard bawaan) =====
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/dashboard', function () {
        $user = auth()->user();

        return match (true) {
            $user->isAdmin() => redirect()->route('admin.dashboard'),
            $user->isCourier() => redirect()->route('courier.dashboard'),
            default => redirect()->route('user.home'),
        };
    })->middleware(['auth', 'verified'])->name('dashboard');
});

require __DIR__.'/auth.php';

// ===== USER (public, tidak wajib login) =====
Route::name('user.')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/stock', [ProductController::class, 'stock'])
        ->middleware('throttle:60,1')
        ->name('products.stock');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/recommendations', [RecommendationController::class, 'index'])->name('recommendations.index');

    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart', [CartController::class, 'store'])->name('cart.store');
    Route::put('/cart/{productId}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/cart/{productId}', [CartController::class, 'destroy'])->name('cart.destroy');
});

Route::get('/courier-application', [CourierApplicationController::class, 'create'])->name('courier-applications.create');
Route::post('/courier-application', [CourierApplicationController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('courier-applications.store');

// ===== USER (wajib login) =====
Route::middleware('auth')->name('user.')->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout/shipping-quote', [CheckoutController::class, 'shippingQuote'])
        ->middleware('throttle:10,1')
        ->name('checkout.shipping-quote');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/invoice', [OrderInvoiceController::class, 'show'])->name('orders.invoice');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/payment-proof', [OrderPaymentController::class, 'store'])->name('orders.payment-proof');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('throttle:60,1')
        ->name('notifications.unread-count');
    Route::post('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');

    Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::post('/addresses/reverse-geocode', ReverseGeocodeController::class)
        ->middleware('throttle:10,1')
        ->name('addresses.reverse-geocode');
    Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
    Route::put('/addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');
});

// ===== COURIER (wajib login + akun kurir terhubung) =====
Route::prefix('courier')->name('courier.')->middleware(['auth', 'courier'])->group(function () {
    Route::get('/', [DeliveryController::class, 'index'])->name('dashboard');
    Route::get('/history', [DeliveryController::class, 'history'])->name('history');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
    Route::post('/deliveries/{delivery}/route-from-depot', [DeliveryController::class, 'routeFromDepot'])
        ->middleware('throttle:10,1')
        ->name('deliveries.route-from-depot');
    Route::patch('/deliveries/{delivery}/status', [DeliveryController::class, 'updateStatus'])->name('deliveries.status');
});

// ===== ADMIN (wajib login + role admin) =====
Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/delivery-availability', [DeliveryAvailabilityController::class, 'update'])->name('delivery-availability.update');

    Route::resource('products', AdminProductController::class);
    Route::patch('/products/{product}/toggle-active', [AdminProductController::class, 'toggleActive'])->name('products.toggle-active');
    Route::get('/stock-receipts', [StockReceiptController::class, 'index'])->name('stock-receipts.index');
    Route::post('/stock-receipts', [StockReceiptController::class, 'store'])->name('stock-receipts.store');
    Route::get('/stock-movements', [StockMovementController::class, 'index'])->name('stock-movements.index');
    Route::get('/stock-dispositions/create', [StockDispositionController::class, 'create'])->name('stock-dispositions.create');
    Route::post('/stock-dispositions', [StockDispositionController::class, 'store'])->name('stock-dispositions.store');
    Route::get('/stock-opnames', [StockOpnameController::class, 'index'])->name('stock-opnames.index');
    Route::post('/stock-opnames', [StockOpnameController::class, 'store'])->name('stock-opnames.store');
    Route::resource('suppliers', SupplierController::class)->only(['index', 'store', 'edit', 'update']);
    Route::resource('service-zones', ServiceZoneController::class)->only(['index', 'store', 'edit', 'update']);
    Route::get('/product-units', [ProductUnitController::class, 'index'])->name('product-units.index');
    Route::post('/product-units', [ProductUnitController::class, 'store'])->name('product-units.store');
    Route::patch('/product-units/{productUnit}/toggle-active', [ProductUnitController::class, 'toggleActive'])->name('product-units.toggle-active');
    Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');

    Route::resource('orders', AdminOrderController::class)->only(['index', 'show', 'update']);
    Route::post('/orders/{order}/split-delivery', [AdminOrderController::class, 'splitDelivery'])->name('orders.split-delivery');
    Route::get('/orders/{order}/invoice', [OrderInvoiceController::class, 'show'])->name('orders.invoice');
    Route::patch('/routes/{route}/reschedule', [RouteController::class, 'reschedule'])->name('routes.reschedule');
    Route::post('/orders/{order}/cancel', [AdminOrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/refund', [AdminOrderController::class, 'markRefunded'])->name('orders.refund');
    Route::post('/orders/{order}/mark-paid', [AdminOrderController::class, 'markPaid'])->name('orders.mark-paid');
    Route::get('/payments', [PaymentVerificationController::class, 'index'])->name('payments.index');
    Route::get('/payment-reconciliation', [PaymentReconciliationController::class, 'index'])->name('payment-reconciliation.index');
    Route::get('/orders/{order}/payment-proof', [PaymentVerificationController::class, 'proof'])->name('orders.payment-proof.show');
    Route::post('/orders/{order}/review-payment', [PaymentVerificationController::class, 'review'])->name('orders.review-payment');

    Route::resource('couriers', CourierController::class)->except(['show']);
    Route::post('couriers/zones/{serviceZone}/add-slot', [CourierController::class, 'addServiceZoneSlot'])->name('couriers.zones.add-slot');
    Route::get('/courier-applications', [CourierApplicationController::class, 'index'])->name('courier-applications.index');
    Route::post('/courier-applications/{courierApplication}/approve', [CourierApplicationController::class, 'approve'])->name('courier-applications.approve');
    Route::post('/courier-applications/{courierApplication}/reject', [CourierApplicationController::class, 'reject'])->name('courier-applications.reject');

    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');

    Route::get('/routes/optimize', [RouteController::class, 'optimize'])->name('routes.optimize');
    Route::post('/routes', [RouteController::class, 'store'])->name('routes.store');
    Route::post('/routes/{route}/append-deliveries', [RouteController::class, 'appendDeliveries'])->name('routes.append-deliveries');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
});
