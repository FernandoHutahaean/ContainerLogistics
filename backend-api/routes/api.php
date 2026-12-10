<?php

use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\Driver\AuthController as DriverAuthController;
use App\Http\Controllers\Api\Driver\OrderController as DriverOrderController;
use App\Http\Controllers\Api\Driver\StatusController as DriverStatusController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\VehicleIssueController;
use App\Http\Controllers\Api\V1\AssignmentController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeliveryOrderController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MaintenanceController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReportExportController;
use App\Http\Controllers\Api\V1\TripMonitoringController;
use App\Http\Controllers\Api\V1\AvailabilityController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Web\WaybillController;
use Illuminate\Support\Facades\Route;

Route::get('locations', [LocationController::class, 'index']);

Route::prefix('driver')->group(function (): void {
    Route::post('register', [DriverAuthController::class, 'register'])->middleware('throttle:driver-login');
    Route::post('login', [DriverAuthController::class, 'login'])->middleware('throttle:driver-login');
    Route::post('forgot-password', [DriverAuthController::class, 'forgotPassword'])->middleware('throttle:driver-login');
    Route::post('reset-password', [DriverAuthController::class, 'resetPassword'])->middleware('throttle:driver-login');

    Route::middleware(['auth:sanctum', 'role:supir', 'active.user', 'password.changed', 'abilities:driver:jobs', 'throttle:api'])->group(function (): void {
        Route::post('logout', [DriverAuthController::class, 'logout']);
        Route::get('profile', [DriverAuthController::class, 'profile']);
        Route::get('orders', [DriverOrderController::class, 'index']);
        Route::get('orders/{order}', [DriverOrderController::class, 'show']);
        Route::post('orders/{order}/start', [DriverOrderController::class, 'start']);
        Route::post('orders/{order}/checkpoints', [DriverOrderController::class, 'checkInCheckpoint']);
        Route::post('orders/{order}/upload-photo', [DriverOrderController::class, 'uploadPhoto']);
        Route::post('orders/{order}/complete', [DriverOrderController::class, 'complete']);
        Route::post('sync-batch', [DriverOrderController::class, 'syncBatch']);
        Route::post('broadcasting/auth', fn (\Illuminate\Http\Request $request) => \Illuminate\Support\Facades\Broadcast::auth($request));
        Route::post('gps-logs', [DriverStatusController::class, 'storeGps'])->middleware('throttle:locations');
        Route::get('unit-status', [DriverStatusController::class, 'unitStatus']);
        Route::post('duty-status', [DriverStatusController::class, 'updateDutyStatus']);
        Route::post('unit-issues', [VehicleIssueController::class, 'driverStore']);
        Route::get('chat/messages', [ChatController::class, 'driverMessages']);
        Route::post('chat/messages', [ChatController::class, 'driverSendMessage']);
        Route::post('chat/read', [ChatController::class, 'driverMarkRead']);
        Route::get('notifications', [DriverStatusController::class, 'notifications']);
        Route::post('notifications/read-all', [DriverStatusController::class, 'readAll']);
        Route::post('notifications/{notification}/read', [DriverStatusController::class, 'read']);
    });
});

Route::prefix('v1')->group(function (): void {
    Route::middleware(['auth:sanctum', 'active.user', 'password.changed', 'throttle:api'])->group(function (): void {
        Route::get('me', [AuthController::class, 'me'])->middleware('role:super_admin,admin,mekanik');
        Route::get('dashboard/summary', DashboardController::class)->middleware('role:super_admin,admin,mekanik');
        Route::get('trips', [TripMonitoringController::class, 'index'])->middleware('role:super_admin,admin');
        Route::get('trips/{trip}', [TripMonitoringController::class, 'show'])->middleware('role:super_admin,admin');
        Route::get('availability', AvailabilityController::class)->middleware('role:super_admin,admin');
        Route::get('drivers', [MasterDataController::class, 'index'])->defaults('type', 'drivers')->middleware('role:super_admin,admin');
        Route::get('customers', [MasterDataController::class, 'index'])->defaults('type', 'customers')->middleware('role:super_admin,admin');
        Route::get('units', [MasterDataController::class, 'index'])->defaults('type', 'units')->middleware('role:super_admin,admin,mekanik');
        Route::get('reports/operations', [ReportController::class, 'operations'])->middleware('role:super_admin,admin');
        Route::get('reports/receivables', [ReportController::class, 'receivables'])->middleware('role:super_admin,admin');
        Route::middleware('role:super_admin,admin')->group(function (): void {
            Route::post('exports', [ReportExportController::class, 'store']);
            Route::get('exports/{export}', [ReportExportController::class, 'show']);
            Route::get('exports/{export}/download', [ReportExportController::class, 'download'])->name('api.exports.download');
            Route::get('delivery-orders/{deliveryOrder}/photos', [DeliveryOrderController::class, 'photos']);
            Route::post('delivery-orders/{deliveryOrder}/photos/{photoId}/verify', [DeliveryOrderController::class, 'verifyPhoto']);
            Route::post('delivery-orders/{deliveryOrder}/photos/{photoId}/reject', [DeliveryOrderController::class, 'rejectPhoto']);
            Route::apiResource('delivery-orders', DeliveryOrderController::class)->only(['index', 'show', 'store', 'update']);
            Route::delete('delivery-orders/{deliveryOrder}', [DeliveryOrderController::class, 'destroy']);
            Route::post('delivery-orders/{deliveryOrder}/confirm', [DeliveryOrderController::class, 'confirm']);
            Route::post('delivery-orders/{deliveryOrder}/cancel', [DeliveryOrderController::class, 'cancel']);
            Route::get('delivery-orders/{deliveryOrder}/waybill', [WaybillController::class, 'show']);
            Route::post('delivery-order-items/{item}/assignments', [AssignmentController::class, 'store']);
            Route::post('trips/{trip}/cancel', [TripMonitoringController::class, 'cancel']);
            Route::post('trips/{trip}/reassign', [TripMonitoringController::class, 'reassign']);
            Route::post('trips/{trip}/close-exception', [TripMonitoringController::class, 'closeException']);
            foreach (['customers', 'units', 'drivers'] as $type) {
                Route::post($type, [MasterDataController::class, 'store'])->defaults('type', $type);
                Route::patch($type.'/{id}', [MasterDataController::class, 'update'])->defaults('type', $type);
                Route::delete($type.'/{id}', [MasterDataController::class, 'destroy'])->defaults('type', $type);
            }
            Route::post('drivers/{driver}/photo', [MasterDataController::class, 'uploadPhoto']);
            Route::get('drivers/{driver}/photo', [MasterDataController::class, 'photo']);
            Route::get('invoices/billable-sources', [InvoiceController::class, 'billableSources']);
            Route::apiResource('invoices', InvoiceController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
            Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
            Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue']);
            Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void']);
            Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'payment']);
            Route::post('payments/{payment}/reversals', [InvoiceController::class, 'reversePayment']);
            Route::get('chat/conversations', [ChatController::class, 'adminConversations']);
            Route::get('chat/conversations/{conversation}/messages', [ChatController::class, 'adminMessages']);
            Route::post('chat/conversations/{conversation}/messages', [ChatController::class, 'adminSendMessage']);
            Route::post('chat/conversations/{conversation}/read', [ChatController::class, 'adminMarkRead']);
        });
        Route::middleware('role:super_admin')->group(function (): void {
            Route::get('containers', [MasterDataController::class, 'index'])->defaults('type', 'containers');
            Route::post('containers', [MasterDataController::class, 'store'])->defaults('type', 'containers');
            Route::patch('containers/{id}', [MasterDataController::class, 'update'])->defaults('type', 'containers');
            Route::delete('containers/{id}', [MasterDataController::class, 'destroy'])->defaults('type', 'containers');
        });
        Route::middleware('role:super_admin,mekanik')->group(function (): void {
            Route::get('maintenances', [MaintenanceController::class, 'index']);
            Route::get('maintenances/{maintenance}', [MaintenanceController::class, 'show']);
            Route::post('maintenances', [MaintenanceController::class, 'store']);
            Route::patch('maintenances/{maintenance}', [MaintenanceController::class, 'update']);
            Route::delete('maintenances/{maintenance}', [MaintenanceController::class, 'destroy']);
            Route::post('maintenances/{maintenance}/start', [MaintenanceController::class, 'start']);
            Route::put('maintenances/{maintenance}/items', [MaintenanceController::class, 'items']);
            Route::post('maintenances/{maintenance}/complete', [MaintenanceController::class, 'complete']);
            Route::post('maintenances/{maintenance}/cancel', [MaintenanceController::class, 'cancel']);
            Route::patch('unit-issues/{issue}', [VehicleIssueController::class, 'update']);
        });
        Route::get('unit-issues', [VehicleIssueController::class, 'index'])->middleware('role:super_admin,admin,mekanik');
        Route::middleware('role:super_admin')->prefix('accounts')->group(function (): void {
            Route::get('pending', [\App\Http\Controllers\Web\AccountApprovalController::class, 'index']);
            Route::post('{user}/approve', [\App\Http\Controllers\Web\AccountApprovalController::class, 'approve']);
            Route::post('{user}/reject', [\App\Http\Controllers\Web\AccountApprovalController::class, 'reject']);
        });
    });
});
