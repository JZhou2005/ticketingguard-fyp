<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AdminAlertController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\BlacklistController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SecuritySettingController;
use App\Http\Controllers\Admin\SecurityBlockController;
use App\Http\Controllers\Admin\RiskAssessmentController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\TicketLimitController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\AccessRecoveryController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\PendingCheckoutController;
use App\Http\Controllers\SecurityChallengeController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/tickets/verify/{ticket}/{hash}', [TicketController::class, 'verify'])->name('tickets.verify');
Route::get('/relogin', [LoginController::class, 'relogin'])->name('relogin');
Route::get('/access-help', [AccessRecoveryController::class, 'create'])->name('access-help');
Route::post('/access-help', [AccessRecoveryController::class, 'store'])->name('access-help.store');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.attempt');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/items', [CatalogController::class, 'index'])->name('items.index');
    Route::get('/items/{item}', [CatalogController::class, 'show'])->name('items.show');
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/{item}', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.update');
    Route::patch('/cart/items/{cartItem}/seats', [CartController::class, 'updateSeats'])->name('cart.seats.update');
    Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.destroy');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.process');
    Route::get('/pending-checkouts', [PendingCheckoutController::class, 'index'])->name('pending.index');
    Route::post('/pending-checkouts/{hold}/retry', [PendingCheckoutController::class, 'retry'])->name('pending.retry');
    Route::delete('/pending-checkouts/{hold}', [PendingCheckoutController::class, 'cancel'])->name('pending.cancel');
    Route::post('/pending-checkouts/{hold}/expire', [PendingCheckoutController::class, 'expire'])->name('pending.expire');
    Route::get('/orders/{order}/success', [CheckoutController::class, 'success'])->name('checkout.success');
    Route::get('/orders/{order}/receipt', [CheckoutController::class, 'receipt'])->name('checkout.receipt');
    Route::get('/orders/{order}/tickets.pdf', [CheckoutController::class, 'ticketPdf'])->name('checkout.tickets.pdf');
    Route::get('/security/challenges/{challenge}', [SecurityChallengeController::class, 'show'])->name('security.challenge.show');
    Route::post('/security/challenges/{challenge}/verify', [SecurityChallengeController::class, 'verify'])->name('security.challenge.verify');
    Route::get('/my-tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/my-tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');

    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/data', [DashboardController::class, 'data'])
            ->middleware('throttle:admin-read')->name('dashboard.data');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('throttle:admin-read')->name('audit-logs');
        Route::get('/risk-assessments', [RiskAssessmentController::class, 'index'])
            ->middleware('throttle:admin-read')->name('risk-assessments');
        Route::get('/blacklist', [BlacklistController::class, 'index'])
            ->middleware('throttle:admin-read')->name('blacklist');
        Route::get('/blacklist/{blacklistedIp}', [BlacklistController::class, 'show'])->name('blacklist.show');
        Route::get('/alerts', [AdminAlertController::class, 'index'])->name('alerts.index');
        Route::get('/alerts/summary', [AdminAlertController::class, 'summary'])
            ->middleware('throttle:admin-read')->name('alerts.summary');
        Route::post('/alerts/{alert}/acknowledge', [AdminAlertController::class, 'acknowledge'])->name('alerts.acknowledge');
        Route::post('/alerts/recovery/{recovery}/acknowledge', [AdminAlertController::class, 'acknowledgeRecovery'])->name('alerts.recovery.acknowledge');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::post('/blacklist', [BlacklistController::class, 'store'])->name('blacklist.store');
        Route::delete('/blacklist/{blacklistedIp}', [BlacklistController::class, 'destroy'])->name('blacklist.destroy');
        Route::post('/blacklist/{blacklistedIp}/extend', [BlacklistController::class, 'extend'])->name('blacklist.extend');
        Route::get('/blocks/{securityBlock}', [SecurityBlockController::class, 'show'])->name('blocks.show');
        Route::delete('/blocks/{securityBlock}', [SecurityBlockController::class, 'destroy'])->name('blocks.destroy');
        Route::post('/blocks/{securityBlock}/extend', [SecurityBlockController::class, 'extend'])->name('blocks.extend');
        Route::post('/blocks/account/{user}', [SecurityBlockController::class, 'blockAccount'])->name('blocks.account');
        Route::post('/blocks/device/{securityDevice}', [SecurityBlockController::class, 'blockDevice'])->name('blocks.device');
        Route::post('/allowlist', [SecurityBlockController::class, 'allowlist'])->name('allowlist.store');
        Route::get('/settings', [SecuritySettingController::class, 'index'])->name('settings');
        Route::put('/settings', [SecuritySettingController::class, 'update'])->name('settings.update');
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
        Route::get('/ticket-limits', [TicketLimitController::class, 'index'])->name('ticket-limits');
        Route::put('/ticket-limits/{ticketCategory}', [TicketLimitController::class, 'update'])->name('ticket-limits.update');
    });
});
