<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\ClientErrorController;
use App\Http\Controllers\Api\V1\ConsultationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\DoctorProfileController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
| The framework applies the "api" URI prefix, so these are served at /api/v1/...
*/

Route::get('health', HealthController::class)->middleware('throttle:30,1')->name('api.health');

Route::prefix('v1')->name('api.v1.')->group(function () {
    // Public auth endpoints.
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
        Route::post('forgot', [AuthController::class, 'forgot'])->middleware('throttle:5,1')->name('forgot');
        Route::post('reset', [AuthController::class, 'reset'])->middleware('throttle:5,1')->name('reset');
        Route::post('otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:5,1')->name('otp.send');
        Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('otp.verify');
    });

    Route::post('client-errors', ClientErrorController::class)->middleware('throttle:20,1')->name('client-errors.store');

    // Authenticated endpoints.
    Route::middleware(['auth:sanctum', 'throttle:api', 'tenant'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

        // Account-level endpoints: usable even when the active clinic's
        // subscription has lapsed (change password, switch to another clinic).
        Route::put('auth/password', [AuthController::class, 'changePassword'])->name('auth.password');
        Route::get('auth/clinics', [AuthController::class, 'clinics'])->name('auth.clinics');
        Route::post('auth/select-clinic', [AuthController::class, 'selectClinic'])->name('auth.select-clinic');
    });

    // Clinic endpoints.
    Route::middleware(['auth:sanctum', 'throttle:api', 'tenant', 'clinic'])->group(function () {
        // Billing portal (clinic owner): outside the "subscribed" gate so an
        // expired clinic can renew.
        Route::prefix('subscription')->name('subscription.')->group(function () {
            Route::get('/', [SubscriptionController::class, 'summary'])->name('show');
            Route::post('order', [SubscriptionController::class, 'order'])->name('order');
            Route::post('verify', [SubscriptionController::class, 'verify'])->name('verify');
            Route::get('invoices/{invoice}', [SubscriptionController::class, 'invoice'])->name('invoices.download');
        });

        Route::middleware('subscribed')->group(function () {
            Route::get('dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');

            Route::post('device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');
            Route::delete('device-tokens', [DeviceTokenController::class, 'destroy'])->name('device-tokens.destroy');

            // Staff (clinic owner only).
            // Creating front-desk staff needs the staff-management feature and
            // seat limits; StaffService enforces both (doctors are allowed on every plan).
            Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
            Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
            Route::get('staff/{id}', [StaffController::class, 'show'])->name('staff.show');
            Route::put('staff/{id}', [StaffController::class, 'update'])->name('staff.update');

            Route::put('auth/profile', [AuthController::class, 'updateProfile'])->name('auth.profile');
            Route::put('doctor-profile', [DoctorProfileController::class, 'update'])->name('doctor-profile.update');

            Route::apiResource('patients', PatientController::class);
            Route::get('patients/{patient}/prescriptions', [PatientController::class, 'prescriptions'])
                ->name('patients.prescriptions');

            Route::middleware('plan.feature:prescriptions')->group(function () {
                Route::get('prescriptions', [PrescriptionController::class, 'index'])->name('prescriptions.index');
                Route::post('prescriptions', [PrescriptionController::class, 'store'])->name('prescriptions.store');
                Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show'])->name('prescriptions.show');
                Route::put('prescriptions/{prescription}', [PrescriptionController::class, 'update'])->name('prescriptions.update');
                Route::post('prescriptions/{prescription}/finalize', [PrescriptionController::class, 'finalize'])
                    ->name('prescriptions.finalize');
                Route::get('prescriptions/{prescription}/pdf', [PrescriptionController::class, 'pdf'])
                    ->name('prescriptions.pdf');
            });

            Route::apiResource('appointments', AppointmentController::class)->except(['destroy']);
            Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'status'])
                ->name('appointments.status');

            Route::apiResource('consultations', ConsultationController::class)->except(['destroy']);
            Route::post('consultations/{consultation}/prescriptions', [ConsultationController::class, 'storePrescription'])
                ->middleware('plan.feature:prescriptions')
                ->name('consultations.prescriptions.store');
            Route::delete('prescription-items/{prescription}', [ConsultationController::class, 'destroyPrescription'])
                ->middleware('plan.feature:prescriptions')
                ->name('prescription-items.destroy');

            Route::middleware('plan.feature:billing')->group(function () {
                Route::apiResource('invoices', InvoiceController::class)->except(['destroy']);
                Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
                Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
                Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
            });
        });
    });
});
