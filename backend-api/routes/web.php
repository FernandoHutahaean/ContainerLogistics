<?php

use App\Http\Controllers\Web\AccountApprovalController;
use App\Http\Controllers\Web\AdminModuleController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\InvoicePdfController;
use App\Http\Controllers\Web\UserManagementController;
use App\Http\Controllers\Web\WaybillController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! auth()->check()) return redirect()->route('login');
    return auth()->user()->role === 'mekanik' ? redirect()->route('admin.workshop') : redirect()->route('admin.dashboard');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:driver-login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:driver-login');
});

Route::middleware(['auth', 'active.user', 'password.changed'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/password/first-login', [AuthController::class, 'showFirstLoginPassword'])->name('password.first-login');
    Route::post('/password/first-login', [AuthController::class, 'updateFirstLoginPassword'])->name('password.first-login.update');

    Route::middleware('role:super_admin,admin')->group(function (): void {
        Route::get('/admin', fn () => redirect()->route('admin.dashboard'));
        Route::get('/admin/dashboard', DashboardController::class)->name('admin.dashboard');
        Route::get('/admin/delivery-orders', [AdminModuleController::class, 'deliveryOrders'])->name('admin.delivery-orders.index');
        Route::get('/admin/tracking', [AdminModuleController::class, 'tracking'])->name('admin.tracking.index');
        Route::get('/admin/chat', [AdminModuleController::class, 'chat'])->name('admin.chat.index');
        Route::get('/admin/drivers', [AdminModuleController::class, 'drivers'])->name('admin.drivers.index');
        Route::get('/admin/units', [AdminModuleController::class, 'units'])->name('admin.units.index');
        Route::get('/admin/customers', [AdminModuleController::class, 'customers'])->name('admin.customers.index');
        Route::get('/admin/invoices', [AdminModuleController::class, 'invoices'])->name('admin.invoices.index');
        Route::get('/admin/reports', [AdminModuleController::class, 'reports'])->name('admin.reports.index');
        Route::get('/admin/delivery-orders/{deliveryOrder}/waybill', [WaybillController::class, 'show'])->name('admin.delivery-orders.waybill');
        Route::get('/admin/trips/{trip}/waybill', [WaybillController::class, 'showTrip'])->name('admin.trips.waybill');
        Route::get('/admin/invoices/{invoice}/pdf', [InvoicePdfController::class, 'show'])->name('admin.invoices.pdf');
    });

    Route::middleware('role:super_admin,mekanik')->group(function (): void {
        Route::get('/admin/workshop', DashboardController::class)->name('admin.workshop');
        Route::get('/admin/maintenances', [AdminModuleController::class, 'maintenances'])->name('admin.maintenances.index');
        Route::get('/admin/fleet-status', [AdminModuleController::class, 'fleetStatus'])->name('admin.fleet-status.index');
        Route::get('/admin/maintenance-history', [AdminModuleController::class, 'maintenanceHistory'])->name('admin.maintenance-history.index');
    });

    Route::middleware('role:super_admin,admin,mekanik')->get('/admin/dashboard-data', [DashboardController::class, 'data'])->name('admin.dashboard.data');

    Route::middleware('role:super_admin')->prefix('/admin/accounts')->name('admin.accounts.')->group(function (): void {
        Route::get('/pending', [AccountApprovalController::class, 'index'])->name('pending');
        Route::post('/{user}/approve', [AccountApprovalController::class, 'approve'])->name('approve');
        Route::post('/{user}/reject', [AccountApprovalController::class, 'reject'])->name('reject');
    });

    Route::middleware('role:super_admin')->prefix('/admin/users')->name('admin.users.')->group(function (): void {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::patch('/{user}/status', [UserManagementController::class, 'updateStatus'])->name('status');
        Route::patch('/{user}/password', [UserManagementController::class, 'resetPassword'])->name('password');
    });
});

Route::get('/driver/documents/delivery-orders/{deliveryOrder}/external', [WaybillController::class, 'externalDocument'])
    ->middleware('signed:relative')->name('driver.documents.external-do');
Route::get('/driver/documents/trips/{trip}/waybill', [WaybillController::class, 'signedTrip'])
    ->middleware('signed:relative')->name('driver.documents.waybill');
