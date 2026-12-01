<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\OpportunityController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Single entry point: every landing lands on a sensible target instead of an
// empty shell page (TD8). The `home` name is what the guest middleware falls
// back to for authenticated users hitting guest routes.
Route::get('/', function (Request $request) {
    $user = $request->user();

    if ($user === null) {
        return redirect()->route('login');
    }

    return $user->hasVerifiedEmail()
        ? redirect()->route('funnel.index')
        : redirect()->route('verification.notice');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

// Outside the `auth` group on purpose: the e-mail link is opened while logged
// out and the target user is resolved from the signed parameters (framework
// pattern — same as Breeze).
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// App routes (auth + verified). Declared individually instead of
// `Route::resource()` because PendingResourceRegistration has no `whereUuid()`
// and the UUID constraint on `{contact}`/`{opportunity}` is required for the
// ownership strategy in ContactController/OpportunityController (cross-user
// UUID → 404 before the controller).
//
// Business mutations additionally pass the `agent.config` read-only gate
// (CONF-03): 403 while the agent identity config is pending.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/contacts', [ContactController::class, 'index'])
        ->name('contacts.index');
    Route::post('/contacts', [ContactController::class, 'store'])
        ->middleware('agent.config')
        ->name('contacts.store');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])
        ->whereUuid('contact')
        ->middleware('agent.config')
        ->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])
        ->whereUuid('contact')
        ->middleware('agent.config')
        ->name('contacts.destroy');

    Route::get('/funnel', [OpportunityController::class, 'index'])
        ->name('funnel.index');
    Route::post('/opportunities', [OpportunityController::class, 'store'])
        ->middleware('agent.config')
        ->name('opportunities.store');
    Route::patch('/opportunities/{opportunity}/move', [OpportunityController::class, 'move'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.move');
    Route::put('/opportunities/{opportunity}', [OpportunityController::class, 'update'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.update');
    Route::delete('/opportunities/{opportunity}', [OpportunityController::class, 'destroy'])
        ->whereUuid('opportunity')
        ->middleware('agent.config')
        ->name('opportunities.destroy');
});
