<?php

use App\Http\Controllers\Clinic\AppointmentController;
use App\Http\Controllers\Clinic\ConsultationController;
use App\Http\Controllers\Clinic\DashboardController;
use App\Http\Controllers\Clinic\DoctorController;
use App\Http\Controllers\Clinic\DoctorLeaveController;
use App\Http\Controllers\Clinic\DoctorScheduleController;
use App\Http\Controllers\Clinic\HolidayController;
use App\Http\Controllers\Clinic\InvoiceController;
use App\Http\Controllers\Clinic\NotificationLogController;
use App\Http\Controllers\Clinic\NotificationSettingController;
use App\Http\Controllers\Clinic\OpdController;
use App\Http\Controllers\Clinic\PatientAllergyController;
use App\Http\Controllers\Clinic\PatientConsentController;
use App\Http\Controllers\Clinic\PatientController;
use App\Http\Controllers\Clinic\PatientDocumentController;
use App\Http\Controllers\Clinic\PatientMedicalHistoryController;
use App\Http\Controllers\Clinic\PrescriptionController;
use App\Http\Controllers\Clinic\ProfileController;
use App\Http\Controllers\Clinic\ReportController;
use App\Http\Controllers\Clinic\StaffController;
use App\Http\Controllers\Clinic\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Clinic Routes
|--------------------------------------------------------------------------
|
| Loaded from bootstrap/app.php with the "web", "auth", "clinic" and
| "tenant" middleware, the "clinic" URI prefix and "clinic." name prefix
| already applied.
|
*/

// Billing portal: outside the "subscribed" gate so an expired clinic can renew.
Route::prefix('subscription')->name('subscription.')->group(function () {
    Route::get('/', [SubscriptionController::class, 'show'])->name('show');
    Route::post('order', [SubscriptionController::class, 'order'])->name('order');
    Route::post('verify', [SubscriptionController::class, 'verify'])->name('verify');
    Route::get('invoices/{invoice}', [SubscriptionController::class, 'invoice'])->name('invoices.download');
});

Route::middleware('subscribed')->group(function () {
    // Overview
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('opd', [OpdController::class, 'index'])->name('opd.index');

    // Clinic profile & holidays (clinic owner / settings.manage, enforced by the
    // "manage-clinic-settings" gate).
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::resource('holidays', HolidayController::class)->only(['index', 'store', 'update', 'destroy'])
        ->middleware('plan.feature:advanced_clinic_features');

    // WhatsApp / push notifications: settings and templates (notifications.settings),
    // delivery log (notifications.view) and retry (notifications.send).
    Route::get('notification-settings', [NotificationSettingController::class, 'edit'])
        ->middleware(['permission:notifications.settings', 'plan.feature:whatsapp_reminders'])->name('notification-settings.edit');
    Route::put('notification-settings', [NotificationSettingController::class, 'update'])
        ->middleware(['permission:notifications.settings', 'plan.feature:whatsapp_reminders'])->name('notification-settings.update');
    Route::get('notifications', [NotificationLogController::class, 'index'])
        ->middleware(['permission:notifications.view', 'plan.feature:whatsapp_reminders'])->name('notifications.index');
    Route::post('notifications/{message}/retry', [NotificationLogController::class, 'retry'])
        ->middleware(['permission:notifications.send', 'plan.feature:whatsapp_reminders'])->name('notifications.retry');

    // Doctors, schedules and leaves (clinic owner only, enforced by DoctorPolicy).
    Route::resource('doctors', DoctorController::class)->except(['destroy']);
    Route::patch('doctors/{doctor}/deactivate', [DoctorController::class, 'deactivate'])->name('doctors.deactivate');
    Route::patch('doctors/{doctor}/activate', [DoctorController::class, 'activate'])->name('doctors.activate');
    Route::get('doctors/{doctor}/availability', [DoctorController::class, 'availability'])->name('doctors.availability');
    Route::get('doctors/{doctor}/schedule', [DoctorScheduleController::class, 'edit'])->name('doctors.schedule.edit');
    Route::put('doctors/{doctor}/schedule', [DoctorScheduleController::class, 'update'])->name('doctors.schedule.update');
    Route::resource('leaves', DoctorLeaveController::class)->except(['show'])->parameters(['leaves' => 'leave'])
        ->middleware('plan.feature:advanced_clinic_features');

    // Staff (clinic owner only, enforced by StaffPolicy): receptionists and
    // clinic assistants; doctors are managed under "doctors".
    Route::middleware('plan.feature:staff_management')->group(function () {
        Route::resource('staff', StaffController::class)->except(['show', 'destroy']);
        Route::patch('staff/{staff}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
        Route::patch('staff/{staff}/activate', [StaffController::class, 'activate'])->name('staff.activate');
    });

    // Patients and their nested records.
    Route::resource('patients', PatientController::class);
    Route::prefix('patients/{patient}')->name('patients.')->group(function () {
        Route::post('consent', [PatientConsentController::class, 'store'])
            ->middleware('permission:consent.manage')
            ->name('consent.store');
        Route::post('histories', [PatientMedicalHistoryController::class, 'store'])->name('histories.store');
        Route::delete('histories/{history}', [PatientMedicalHistoryController::class, 'destroy'])->name('histories.destroy');
        Route::post('allergies', [PatientAllergyController::class, 'store'])->name('allergies.store');
        Route::delete('allergies/{allergy}', [PatientAllergyController::class, 'destroy'])->name('allergies.destroy');
        Route::middleware('plan.feature:advanced_clinic_features')->group(function () {
            Route::post('documents', [PatientDocumentController::class, 'store'])->name('documents.store');
            Route::get('documents/{document}', [PatientDocumentController::class, 'show'])->name('documents.show');
            Route::delete('documents/{document}', [PatientDocumentController::class, 'destroy'])->name('documents.destroy');
        });
    });

    // The calendar must be registered before the {appointment} wildcard.
    Route::get('appointments/calendar', [AppointmentController::class, 'calendar'])->name('appointments.calendar');
    Route::resource('appointments', AppointmentController::class)->except(['destroy']);
    Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'status'])->name('appointments.status');

    Route::resource('consultations', ConsultationController::class)->except(['destroy']);
    Route::post('consultations/{consultation}/prescriptions', [ConsultationController::class, 'storePrescription'])
        ->middleware('plan.feature:prescriptions')
        ->name('consultations.prescriptions.store');
    // Medicine line removal (kept separate from digital prescription header routes).
    Route::delete('prescription-items/{prescriptionItem}', [ConsultationController::class, 'destroyPrescription'])
        ->middleware('plan.feature:prescriptions')
        ->name('prescription-items.destroy');

    // Digital prescriptions: drafts, finalization, amendments, PDF and sharing.
    // "prescriptions/create" must be registered before the {prescription} wildcard.
    Route::middleware('plan.feature:prescriptions')->group(function () {
        Route::get('prescriptions', [PrescriptionController::class, 'index'])->name('prescriptions.index');
        Route::get('prescriptions/create', [PrescriptionController::class, 'create'])->name('prescriptions.create');
        Route::post('prescriptions', [PrescriptionController::class, 'store'])->name('prescriptions.store');
        Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show'])->name('prescriptions.show');
        Route::get('prescriptions/{prescription}/edit', [PrescriptionController::class, 'edit'])->name('prescriptions.edit');
        Route::put('prescriptions/{prescription}', [PrescriptionController::class, 'update'])->name('prescriptions.update');
        Route::post('prescriptions/{prescription}/finalize', [PrescriptionController::class, 'finalize'])->name('prescriptions.finalize');
        Route::get('prescriptions/{prescription}/amend', [PrescriptionController::class, 'amend'])->name('prescriptions.amend');
        Route::post('prescriptions/{prescription}/amend', [PrescriptionController::class, 'storeAmendment'])->name('prescriptions.amend.store');
        Route::get('prescriptions/{prescription}/pdf', [PrescriptionController::class, 'pdf'])->name('prescriptions.pdf');
        Route::get('prescriptions/{prescription}/print', [PrescriptionController::class, 'print'])->name('prescriptions.print');
        Route::post('prescriptions/{prescription}/share', [PrescriptionController::class, 'share'])->name('prescriptions.share');
    });

    Route::middleware('plan.feature:billing')->group(function () {
        Route::resource('invoices', InvoiceController::class)->except(['destroy']);
        Route::patch('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::patch('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    });

    Route::get('reports', [ReportController::class, 'index'])->middleware('plan.feature:reports')->name('reports.index');
});
