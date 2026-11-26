<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Licensing\Http\Controllers\LicenseController;
use App\Modules\Public\Http\Controllers\LandingOneController;
use App\Modules\Deployment\Http\Controllers\DeploymentController;

// Public Frontend
Route::get('/', [\App\Modules\Public\Http\Controllers\LandingOneController::class, 'index'])->name('home');

// Static & Legal Pages
Route::get('/despre-noi', [\App\Http\Controllers\PageController::class, 'about'])->name('about');
Route::get('/termeni-si-conditii', [\App\Http\Controllers\PageController::class, 'terms'])->name('terms');
Route::get('/gdpr', [\App\Http\Controllers\PageController::class, 'gdpr'])->name('gdpr');
Route::get('/politica-de-confidentialitate', [\App\Http\Controllers\PageController::class, 'privacy'])->name('privacy');
Route::get('/galerie-evenimente', [\App\Http\Controllers\PageController::class, 'gallery'])->name('gallery');
Route::get('/menu', [\App\Modules\Public\Http\Controllers\MenuController::class, 'index'])->name('menu.index');
Route::get('/alergeni', \App\Modules\Public\Http\Controllers\AllergenController::class)->name('allergens');

// Licensing Routes
Route::prefix('setup/license')->group(function () {
    Route::get('/', [LicenseController::class, 'show'])->name('license.show');
    Route::post('/activate', [LicenseController::class, 'activate'])->name('license.activate');
});

// Deployment
Route::get('/__deploy/migrate', [DeploymentController::class, 'migrate'])->name('deploy.migrate');
Route::get('/__deploy/run', [DeploymentController::class, 'run']);
Route::get('/__deploy/fresh', [DeploymentController::class, 'fresh']);
Route::get('/__deploy/admin', function() {
    \App\Models\User::updateOrCreate(
        ['email' => 'app@abistro.ro'],
        [
            'name' => 'Super Admin',
            'password' => \Illuminate\Support\Facades\Hash::make('ParolaApp2026?Das'),
        ]
    );
    return 'Admin user created successfully! You can now log in at /admin';
});

// Orders
Route::post('/checkout', [\App\Modules\Orders\Http\Controllers\OrderController::class, 'store'])->name('checkout');

// Staff Auth
Route::get('/staff', [\App\Modules\Staff\Http\Controllers\StaffAuthController::class, 'login'])->name('staff.login');
Route::post('/staff/verify', [\App\Modules\Staff\Http\Controllers\StaffAuthController::class, 'verify'])->name('staff.verify');
Route::post('/staff/logout', [\App\Modules\Staff\Http\Controllers\StaffAuthController::class, 'logout'])->name('staff.logout');

// Staff Apps (Protected)
Route::middleware([\App\Http\Middleware\StaffAuthMiddleware::class])->group(function () {
    Route::get('/waiter', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'index'])->name('waiter.index');
    Route::get('/waiter/menu/{table}', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'menu'])->name('waiter.menu');
    Route::post('/waiter/order/store', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'storeOrder'])->name('waiter.order.store');
    Route::get('/waiter/order/{table}', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'showOrder'])->name('waiter.order.show');
    Route::get('/waiter/api/daily-report', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'getDailyReportJson'])->name('waiter.api.daily-report');
    Route::get('/waiter/print-daily-report', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'printDailyReport'])->name('waiter.print-daily-report');
    Route::get('/waiter/pdf-daily-report', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'pdfDailyReport'])->name('waiter.pdf-daily-report');
    Route::get('/waiter/api/order/{table}', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'getOrderJson'])->name('waiter.api.order');
    Route::get('/waiter/api/notifications', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'getNotifications'])->name('waiter.api.notifications');
    Route::post('/waiter/order/{order}/pay', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'payOrder'])->name('waiter.order.pay');
    Route::post('/waiter/order/{order}/pay-partial', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'payPartial'])->name('waiter.order.pay-partial');
    Route::get('/waiter/order/{order}/print', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'printBill'])->name('waiter.order.print');
    Route::post('/waiter/order/item/{item}/remove', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'removeItem'])->name('waiter.order.item.remove');
    Route::post('/waiter/order/item/{item}/update', [\App\Modules\Staff\Http\Controllers\WaiterController::class, 'updateQuantity'])->name('waiter.order.item.update');
    
    Route::get('/kitchen', [\App\Modules\Kitchen\Http\Controllers\KitchenController::class, 'index'])->name('kitchen.index');
    Route::get('/bar', [\App\Modules\Kitchen\Http\Controllers\KitchenController::class, 'barIndex'])->name('bar.index');
    Route::get('/kitchen/api/orders', [\App\Modules\Kitchen\Http\Controllers\KitchenController::class, 'getOrders'])->name('kitchen.api.orders');
    Route::post('/kitchen/api/orders/{order}/status', [\App\Modules\Kitchen\Http\Controllers\KitchenController::class, 'updateStatus'])->name('kitchen.api.update-status');
});

// Admin Reports (A4 Printing & PDF)
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/reports/print', [\App\Http\Controllers\AdminReportController::class, 'printReport'])->name('admin.reports.print');
    Route::get('/admin/reports/pdf', [\App\Http\Controllers\AdminReportController::class, 'pdfReport'])->name('admin.reports.pdf');
    Route::get('/admin/service-reports/print', [\App\Http\Controllers\AdminReportController::class, 'printServiceReport'])->name('admin.service-reports.print');
    Route::get('/admin/service-reports/pdf', [\App\Http\Controllers\AdminReportController::class, 'pdfServiceReport'])->name('admin.service-reports.pdf');

    // Inventory A4 Print
    Route::get('/admin/inventory/{snapshot}/print', [\App\Http\Controllers\InventoryPrintController::class, 'show'])->name('inventory.print');
});

// Service Module (Touch Dashboard, Orders & Reports)
Route::middleware([
    \App\Http\Middleware\StaffAuthMiddleware::class,
    \App\Http\Middleware\ServiceStaffMiddleware::class,
    'module.enabled:service',
])->group(function () {
    Route::get('/service', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'index'])->name('service.index');
    Route::post('/service/orders', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'storeOrder'])->name('service.orders.store');
    Route::get('/service/orders/{order}', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'showOrder'])->name('service.orders.show');
    Route::post('/service/orders/{order}/complete', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'completeOrder'])->name('service.orders.complete');
    Route::post('/service/orders/{order}/cancel', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'cancelOrder'])->name('service.orders.cancel');
    Route::get('/service/print-daily-report', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'printDailyReport'])->name('service.print-daily-report');
    Route::get('/service/pdf-daily-report', [\App\Modules\Service\Http\Controllers\ServiceController::class, 'pdfDailyReport'])->name('service.pdf-daily-report');
});
