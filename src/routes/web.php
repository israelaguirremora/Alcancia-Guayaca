<?php

use App\Http\Controllers\Finance\AccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('cuentas', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('cuentas', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('cuentas/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::post('cuentas/{account}/archivar', [AccountController::class, 'archive'])->name('accounts.archive');
    Route::post('cuentas/{account}/desarchivar', [AccountController::class, 'unarchive'])->name('accounts.unarchive');
});

require __DIR__.'/settings.php';
