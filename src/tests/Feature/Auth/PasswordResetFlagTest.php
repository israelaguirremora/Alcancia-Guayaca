<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

/*
| Password reset by email is behind auth.password_reset_enabled
| (PASSWORD_RESET_ENABLED, false by default).
*/

it('is disabled by default', function () {
    expect(config('auth.password_reset_enabled'))->toBeFalse()
        ->and(Features::enabled(Features::resetPasswords()))->toBeFalse()
        ->and(Route::has(['password.request', 'password.reset', 'password.email', 'password.update']))->toBeFalse();
});

it('answers 404 on both pages and ignores posts while the flag is off', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => 'clave-original']);

    $this->get('/forgot-password')->assertNotFound();
    $this->get('/reset-password/cualquier-token')->assertNotFound();

    $this->post('/forgot-password', ['email' => $user->email])->assertNotFound();
    $this->post('/reset-password', [
        'token' => 'cualquier-token',
        'email' => $user->email,
        'password' => 'clave-nueva-123',
        'password_confirmation' => 'clave-nueva-123',
    ])->assertNotFound();

    Notification::assertNothingSent();
    expect(DB::table('password_reset_tokens')->count())->toBe(0)
        ->and(Hash::check('clave-original', $user->fresh()->password))->toBeTrue();
});

it('keeps the link to «Servicio no disponible» on the login page', function () {
    $this->get(route('password.unavailable'))->assertOk();
});

it('registers the pages again when the flag is on', function () {
    enablePasswordReset();
    Notification::fake();
    $user = User::factory()->create();

    $this->get('/forgot-password')->assertOk();
    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});
