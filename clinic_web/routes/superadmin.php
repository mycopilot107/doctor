<?php

use App\Http\Controllers\SuperAdmin\AuditLogController;
use App\Http\Controllers\SuperAdmin\ClinicController;
use App\Http\Controllers\SuperAdmin\CmsPageController;
use App\Http\Controllers\SuperAdmin\DashboardController;
use App\Http\Controllers\SuperAdmin\NotificationSettingController;
use App\Http\Controllers\SuperAdmin\PaymentController;
use App\Http\Controllers\SuperAdmin\PlanController;
use App\Http\Controllers\SuperAdmin\ProfileController;
use App\Http\Controllers\SuperAdmin\ReportController;
use App\Http\Controllers\SuperAdmin\SettingController;
use App\Http\Controllers\SuperAdmin\SubscriptionController;
use App\Http\Controllers\SuperAdmin\TicketController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super Admin Routes
|--------------------------------------------------------------------------
|
| Loaded from bootstrap/app.php with the "web", "auth", "superadmin" and
| "tenant" middleware, the "superadmin" URI prefix and "superadmin." name
| prefix already applied.
|
*/

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// Clinics
Route::resource('clinics', ClinicController::class)->except(['destroy']);
Route::patch('clinics/{clinic}/suspend', [ClinicController::class, 'suspend'])->name('clinics.suspend');
Route::patch('clinics/{clinic}/activate', [ClinicController::class, 'activate'])->name('clinics.activate');
Route::post('clinics/{clinic}/subscription', [ClinicController::class, 'assignSubscription'])->name('clinics.subscription');

// Plans
Route::resource('plans', PlanController::class)->except(['show']);

// Subscriptions
Route::get('subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
Route::post('subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
Route::post('subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');
Route::post('subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
Route::post('subscriptions/{subscription}/expire', [SubscriptionController::class, 'expire'])->name('subscriptions.expire');

// Payments
Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
Route::post('payments/{payment}/refund', [PaymentController::class, 'markRefunded'])->name('payments.refund');

// Reports & audit logs
Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

// Support tickets
Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
Route::patch('tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->name('tickets.status');

// CMS pages
Route::resource('cms-pages', CmsPageController::class)->except(['show']);
Route::patch('cms-pages/{cms_page}/publish', [CmsPageController::class, 'togglePublish'])->name('cms-pages.publish');

// Settings
Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
Route::get('notification-settings', [NotificationSettingController::class, 'edit'])->name('notification-settings.edit');
Route::put('notification-settings', [NotificationSettingController::class, 'update'])->name('notification-settings.update');

// Profile
Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
