<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BlacklistController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SecuritySettingController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\TicketLimitController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\SecurityChallengeController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/tickets/verify/{ticket}/{hash}', [TicketController::class, 'verify'])->name('tickets.verify');
Route::get('/relogin', [LoginController::class, 'relogin'])->name('relogin');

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
    Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.destroy');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.process');
    Route::get('/orders/{order}/success', [CheckoutController::class, 'success'])->name('checkout.success');
    Route::get('/security/challenges/{challenge}', [SecurityChallengeController::class, 'show'])->name('security.challenge.show');
    Route::post('/security/challenges/{challenge}/verify', [SecurityChallengeController::class, 'verify'])->name('security.challenge.verify');
    Route::get('/my-tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/my-tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');

    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs');
        Route::get('/blacklist', [BlacklistController::class, 'index'])->name('blacklist');
        Route::post('/blacklist', [BlacklistController::class, 'store'])->name('blacklist.store');
        Route::delete('/blacklist/{blacklistedIp}', [BlacklistController::class, 'destroy'])->name('blacklist.destroy');
        Route::get('/settings', [SecuritySettingController::class, 'index'])->name('settings');
        Route::put('/settings', [SecuritySettingController::class, 'update'])->name('settings.update');
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
        Route::get('/ticket-limits', [TicketLimitController::class, 'index'])->name('ticket-limits');
        Route::put('/ticket-limits/{ticketCategory}', [TicketLimitController::class, 'update'])->name('ticket-limits.update');
    });
});
