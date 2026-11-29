<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\AccountController;
use App\Http\Controllers\Finance\CategoryController;
use App\Http\Controllers\Finance\MovementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('cuentas', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('cuentas', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('cuentas/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::post('cuentas/{account}/archivar', [AccountController::class, 'archive'])->name('accounts.archive');
    Route::post('cuentas/{account}/desarchivar', [AccountController::class, 'unarchive'])->name('accounts.unarchive');

    Route::get('categorias', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categorias', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categorias/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::post('categorias/{category}/archivar', [CategoryController::class, 'archive'])->name('categories.archive');
    Route::post('categorias/{category}/desarchivar', [CategoryController::class, 'unarchive'])->name('categories.unarchive');
    Route::get('categorias/{category}/borrado', [CategoryController::class, 'deletion'])->name('categories.deletion');
    Route::delete('categorias/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::get('movimientos', [MovementController::class, 'index'])->name('movements.index');
    Route::post('movimientos', [MovementController::class, 'store'])->name('movements.store');
    Route::put('movimientos/{transaction}', [MovementController::class, 'update'])->name('movements.update');
    Route::delete('movimientos/{transaction}', [MovementController::class, 'destroy'])->name('movements.destroy');
});

require __DIR__.'/settings.php';
