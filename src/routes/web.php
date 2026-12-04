<?php

use App\Http\Controllers\Auth\ChangeTemporaryPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\AccountController;
use App\Http\Controllers\Finance\CategoryController;
use App\Http\Controllers\Finance\MovementController;
use App\Http\Controllers\Finance\RefundController;
use App\Http\Controllers\Finance\ScheduledPaymentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

// "¿Olvidaste tu contraseña?" leads here while recovery is not offered
// (Fortify's reset routes are left as they are).
Route::inertia('recuperar-contrasena', 'auth/unavailable')
    ->middleware('guest')
    ->name('password.unavailable');

Route::middleware(['auth'])->group(function () {
    // Forced change after `usuario:restablecer-clave` (see EnsurePasswordIsChanged).
    Route::get('cambiar-clave', [ChangeTemporaryPasswordController::class, 'edit'])->name('password.change');
    Route::post('cambiar-clave', [ChangeTemporaryPasswordController::class, 'update'])->name('password.change.update');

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

    Route::get('reembolsos/gastos', [RefundController::class, 'candidates'])->name('refunds.candidates');
    Route::post('reembolsos', [RefundController::class, 'store'])->name('refunds.store');
    Route::put('reembolsos/{transaction}', [RefundController::class, 'update'])->name('refunds.update');

    Route::get('pagos-programados', [ScheduledPaymentController::class, 'index'])->name('scheduled.index');
    Route::post('pagos-programados/plantillas', [ScheduledPaymentController::class, 'storeTemplate'])->name('scheduled.templates.store');
    Route::put('pagos-programados/plantillas/{template}', [ScheduledPaymentController::class, 'updateTemplate'])->name('scheduled.templates.update');
    Route::post('pagos-programados/plantillas/{template}/archivar', [ScheduledPaymentController::class, 'archiveTemplate'])->name('scheduled.templates.archive');
    Route::delete('pagos-programados/plantillas/{template}', [ScheduledPaymentController::class, 'destroyTemplate'])->name('scheduled.templates.destroy');

    // {period} is a month: YYYY-MM.
    Route::prefix('pagos-programados/plantillas/{template}/ocurrencias/{period}')
        ->where(['period' => '[0-9]{4}-(0[1-9]|1[0-2])'])
        ->group(function () {
            Route::post('omitir', [ScheduledPaymentController::class, 'skip'])->name('scheduled.occurrences.skip');
            Route::post('reactivar', [ScheduledPaymentController::class, 'unskip'])->name('scheduled.occurrences.unskip');
            Route::put('ajuste', [ScheduledPaymentController::class, 'adjust'])->name('scheduled.occurrences.adjust');
            Route::post('pago', [ScheduledPaymentController::class, 'pay'])->name('scheduled.occurrences.pay');
        });
});

require __DIR__.'/settings.php';
