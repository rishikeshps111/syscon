<?php

use App\Http\Controllers\Api\V1\AttendanceConsolidateController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DriverManagementController;
use App\Http\Controllers\Api\V1\EmployeeIncidentController;
use App\Http\Controllers\Api\V1\GeneralSettingController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OemController;
use App\Http\Controllers\Api\V1\PayrollDownloadController;
use App\Http\Controllers\Api\V1\RouteController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\TripCancellationController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TripDriverController;
use App\Http\Controllers\Api\V1\TripVehicleController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\VehicleDashboardImageReadController;
use App\Http\Controllers\Api\V1\VehicleImageReadController;
use App\Http\Middleware\EnforceDepotAccess;
use App\Http\Middleware\EnsureStaffApiModule;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::get('/free-no', [GeneralSettingController::class, 'freeNo'])->name('free-no');
    Route::post('/read-vehicle-image', [VehicleImageReadController::class, 'read']);
    Route::post('/read-vehicle-dashboard-image', [VehicleDashboardImageReadController::class, 'read']);

    Route::middleware(['auth:sanctum', EnforceDepotAccess::class])->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::put('/device-token', [AuthController::class, 'updateDeviceToken'])->name('device-token.update');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/messages', [NotificationController::class, 'messages'])->name('notifications.messages');
        Route::patch('/notifications/messages/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.messages.read');

        Route::prefix('incidents')->name('incidents.')->group(function () {
            Route::get('/people', [EmployeeIncidentController::class, 'peopleSearch'])->name('people');
            Route::get('/categories', [EmployeeIncidentController::class, 'categories'])->name('categories');
            Route::get('/categories/{category}/subcategories', [EmployeeIncidentController::class, 'subcategories'])->name('subcategories');
            Route::get('/people/{user}/trips', [EmployeeIncidentController::class, 'tripSearch'])->name('trips');
            Route::get('/people/{user}', [EmployeeIncidentController::class, 'index'])->name('index');
            Route::post('/people/{user}', [EmployeeIncidentController::class, 'store'])->name('store');
            Route::get('/people/{user}/{incident}', [EmployeeIncidentController::class, 'show'])->name('show');
            Route::put('/people/{user}/{incident}', [EmployeeIncidentController::class, 'update'])->name('update');
            Route::delete('/people/{user}/{incident}', [EmployeeIncidentController::class, 'destroy'])->name('destroy');
        });

        Route::middleware(EnsureStaffApiModule::class.':hr')->group(function () {
            Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
            Route::get('/staff/designations', [StaffController::class, 'designations'])->name('staff.designations');
            Route::get('/staff/{staff}/incidents', [StaffController::class, 'incidents'])->name('staff.incidents');
            Route::get('/staff/{staff}/incidents/{incident}', [StaffController::class, 'showIncident'])->name('staff.incidents.show');
            Route::get('/staff/{staff}/documents', [StaffController::class, 'documents'])->name('staff.documents');
            Route::get('/staff/{staff}/documents/{document}/preview', [StaffController::class, 'previewDocument'])->name('staff.documents.preview');
            Route::get('/staff/{staff}/documents/{document}/download', [StaffController::class, 'downloadDocument'])->name('staff.documents.download');
            Route::get('/staff/{staff}/letters', [StaffController::class, 'letters'])->name('staff.letters');
            Route::get('/staff/{staff}/letters/{letter}/preview', [StaffController::class, 'previewLetter'])->name('staff.letters.preview');
            Route::get('/staff/{staff}/letters/{letter}/download', [StaffController::class, 'downloadLetter'])->name('staff.letters.download');
            Route::get('/staff/{staff}/letters/{letter}', [StaffController::class, 'showLetter'])->name('staff.letters.show');
            Route::get('/staff/{staff}', [StaffController::class, 'show'])->name('staff.show');

            Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves.index');
            Route::get('/leaves/types', [LeaveController::class, 'types'])->name('leaves.types');
            Route::get('/leaves/{leave}', [LeaveController::class, 'show'])->name('leaves.show');
            Route::post('/leaves/{leave}/status', [LeaveController::class, 'changeStatus'])->name('leaves.status');

            Route::get('/attendance-consolidate', [AttendanceConsolidateController::class, 'index'])->name('attendance-consolidate.index');
            Route::get('/attendance-consolidate/{import}/download', [AttendanceConsolidateController::class, 'download'])
                ->whereNumber('import')->name('attendance-consolidate.download');

            Route::get('/salary-reports/export', [PayrollDownloadController::class, 'salaryReport'])->name('salary-reports.export');
            Route::get('/salary-slips/users', [PayrollDownloadController::class, 'users'])->name('salary-slips.users');
            Route::get('/salary-slips/pdf', [PayrollDownloadController::class, 'pdf'])->name('salary-slips.pdf');
            Route::post('/salary-slips/zip', [PayrollDownloadController::class, 'zip'])->name('salary-slips.zip');

            Route::get('/drivers', [DriverManagementController::class, 'index'])->name('drivers.index');
            Route::get('/drivers/filter-options', [DriverManagementController::class, 'filterOptions'])->name('drivers.filter-options');
            Route::get('/drivers/{driver}/incidents', [DriverManagementController::class, 'incidents'])->name('drivers.incidents');
            Route::get('/drivers/{driver}/incidents/{incident}', [DriverManagementController::class, 'showIncident'])->name('drivers.incidents.show');
            Route::get('/drivers/{driver}/documents', [DriverManagementController::class, 'documents'])->name('drivers.documents');
            Route::get('/drivers/{driver}/documents/{document}/preview', [DriverManagementController::class, 'previewDocument'])->name('drivers.documents.preview');
            Route::get('/drivers/{driver}/documents/{document}/download', [DriverManagementController::class, 'downloadDocument'])->name('drivers.documents.download');
            Route::get('/drivers/{driver}/letters', [DriverManagementController::class, 'letters'])->name('drivers.letters');
            Route::get('/drivers/{driver}/letters/{letter}/preview', [DriverManagementController::class, 'previewLetter'])->name('drivers.letters.preview');
            Route::get('/drivers/{driver}/letters/{letter}/download', [DriverManagementController::class, 'downloadLetter'])->name('drivers.letters.download');
            Route::get('/drivers/{driver}/letters/{letter}', [DriverManagementController::class, 'showLetter'])->name('drivers.letters.show');
            Route::get('/drivers/{driver}/qr/download', [DriverManagementController::class, 'downloadQr'])->name('drivers.qr.download');
            Route::get('/drivers/{driver}/qr', [DriverManagementController::class, 'qr'])->name('drivers.qr');
            Route::get('/drivers/{driver}', [DriverManagementController::class, 'show'])->name('drivers.show');
        });

        Route::middleware(EnsureStaffApiModule::class.':operations')->group(function () {
            Route::get('/oems/filter-options', [OemController::class, 'filterOptions'])->name('oems.filter-options');
            Route::get('/oems', [OemController::class, 'index'])->name('oems.index');
            Route::get('/oems/{oem}/documents/{document}/preview', [OemController::class, 'previewDocument'])->name('oems.documents.preview');
            Route::get('/oems/{oem}/documents', [OemController::class, 'documents'])->name('oems.documents');
            Route::get('/oems/{oem}/trip-sheets', [OemController::class, 'tripSheets'])->name('oems.trip-sheets');
            Route::get('/oems/{oem}', [OemController::class, 'show'])->name('oems.show');
            Route::get('/routes/filter-options', [RouteController::class, 'filterOptions'])->name('routes.filter-options');
            Route::get('/routes', [RouteController::class, 'index'])->name('routes.index');
            Route::get('/routes/{route}', [RouteController::class, 'show'])->name('routes.show');
        });

        Route::prefix('driver/trips')->name('driver.trips.')->group(function () {
            Route::get('/today', [TripController::class, 'driverToday'])->name('today');
            Route::get('/{tripSheetEntry}', [TripController::class, 'driverShow'])->name('show');
            Route::get('/', [TripController::class, 'driverIndex'])->name('index');
        });

        Route::prefix('trips')->name('trips.')->group(function () {
            Route::get('/{tripSheetEntry}/available-drivers', [TripDriverController::class, 'available'])->name('available-drivers');
            Route::patch('/{tripSheetEntry}/driver', [TripDriverController::class, 'update'])->name('driver.update');
            Route::get('/{tripSheetEntry}/available-vehicles', [TripVehicleController::class, 'available'])->name('available-vehicles');
            Route::patch('/{tripSheetEntry}/vehicle', [TripVehicleController::class, 'update'])->name('vehicle.update');
            Route::patch('/{tripSheetEntry}/cancel', [TripCancellationController::class, 'cancel'])->name('cancel');
            Route::get('/today', [TripController::class, 'today'])->name('today');
            Route::get('/controllers', [TripController::class, 'controllers'])->name('controllers');
            Route::post('/verify-driver', [TripController::class, 'verifyDriver'])->name('verify-driver');
            Route::post('/start-verification', [TripController::class, 'startVerification'])->name('start-verification');
            Route::get('/{tripSheetEntry}', [TripController::class, 'show'])->name('show');
            Route::get('/', [TripController::class, 'index'])->name('index');
        });

        Route::prefix('vehicles')->name('vehicles.')->group(function () {
            Route::get('/detail', [VehicleController::class, 'detail'])->name('detail');
            Route::middleware(EnsureStaffApiModule::class.':operations')->group(function () {
                Route::get('/filter-options', [VehicleController::class, 'filterOptions'])->name('filter-options');
                Route::get('/', [VehicleController::class, 'index'])->name('index');
                Route::get('/{vehicle}/documents/{document}/preview', [VehicleController::class, 'previewDocument'])->name('documents.preview');
                Route::get('/{vehicle}', [VehicleController::class, 'show'])->name('show');
            });
        });
    });
});
