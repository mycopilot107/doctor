<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Webhooks\RazorpayWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Models\CmsPage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = Auth::user();

    if ($user !== null) {
        return redirect()->route($user->isSuperAdmin() ? 'superadmin.dashboard' : 'clinic.dashboard');
    }

    $homePublished = CmsPage::query()
        ->where('slug', 'home')
        ->where('is_published', true)
        ->exists();

    if (! $homePublished) {
        return redirect()->route('login');
    }

    return app(PublicPageController::class)->show('home');
})->name('home');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Keep a single canonical URL for the marketing home page.
Route::redirect('/home', '/');

// Public legal pages (linked from the login screen, the mobile app and the
// Google Play listing). Content is managed in Super Admin > CMS.
foreach (config('legal.pages') as $path => $slug) {
    Route::get('/'.$path, [PublicPageController::class, 'show'])
        ->defaults('slug', $slug)
        ->name('legal.'.$path);
}

Route::get('/pages/{slug}', [PublicPageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('pages.show');

// Any other published CMS page at /{slug} (e.g. /about). As the fallback it
// is matched last, so application routes always take precedence.
Route::fallback([PublicPageController::class, 'fallback']);

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.attempt');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

// Razorpay server-to-server callback. CSRF-exempt (see bootstrap/app.php);
// authenticated by the X-Razorpay-Signature HMAC instead.
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.razorpay');

// WhatsApp Cloud API webhook: GET is Meta's verification handshake; POST carries
// delivery statuses and patient replies, authenticated by X-Hub-Signature-256.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])
    ->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])
    ->middleware('throttle:300,1')
    ->name('webhooks.whatsapp');

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');
