<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

const TEMPORARY = 'TemporalAbc23456';

beforeEach(function () {
    $this->user = User::factory()->create(['password' => TEMPORARY]);
    $this->user->forceFill(['must_change_password' => true])->save();
    $this->actingAs($this->user);
});

it('sends every other page to the forced change', function (string $url) {
    $this->get($url)->assertRedirect(route('password.change'));
})->with(['/dashboard', '/cuentas', '/movimientos', '/pagos-programados', '/categorias', '/settings/profile', '/settings/appearance']);

it('shows the forced change page', function () {
    $this->get(route('password.change'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/change-password')->has('passwordRules'));
});

it('allows signing out', function () {
    $this->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
});

it('validates the temporary and the new password in Spanish', function () {
    $this->post(route('password.change.update'), [
        'current_password' => 'incorrecta',
        'password' => 'nueva-clave-123',
        'password_confirmation' => 'otra-clave-123',
    ])->assertSessionHasErrors([
        'current_password' => 'La contraseña temporal no es correcta.',
        'password' => 'La confirmación de nueva contraseña no coincide.',
    ]);

    $this->post(route('password.change.update'), [
        'current_password' => TEMPORARY,
        'password' => TEMPORARY,
        'password_confirmation' => TEMPORARY,
    ])->assertSessionHasErrors(['password' => 'La nueva contraseña debe ser distinta de la temporal.']);

    expect($this->user->refresh()->must_change_password)->toBeTrue();
});

it('unlocks the app after changing the password', function () {
    $this->post(route('password.change.update'), [
        'current_password' => TEMPORARY,
        'password' => 'nueva-clave-123',
        'password_confirmation' => 'nueva-clave-123',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    $this->user->refresh();

    expect($this->user->must_change_password)->toBeFalse()
        ->and(Hash::check('nueva-clave-123', $this->user->password))->toBeTrue();

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('password.change'))->assertRedirect(route('dashboard'));
});

it('does not affect users without the flag', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('password.change'))->assertRedirect(route('dashboard'));
});
