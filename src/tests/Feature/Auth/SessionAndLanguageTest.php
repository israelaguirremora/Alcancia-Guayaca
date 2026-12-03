<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

it('runs in Spanish', function () {
    expect(config('app.locale'))->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('es');

    $this->get(route('login'))->assertOk()->assertSee('<html lang="es"', false);
});

it('ends the session after 120 idle minutes and when the browser closes', function () {
    expect(config('session.lifetime'))->toBe(120)
        ->and(config('session.expire_on_close'))->toBeTrue();
});

it('shows a failed login in Spanish', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrecta'])
        ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);

    $this->post(route('login.store'), [])
        ->assertSessionHasErrors([
            'email' => 'El campo correo es obligatorio.',
            'password' => 'El campo contraseña es obligatorio.',
        ]);

    $this->assertGuest();
});

it('shows too many login attempts in Spanish', function () {
    $user = User::factory()->create();
    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrecta'])
        ->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toMatch('/^Demasiados intentos de inicio de sesión\. Vuelve a intentarlo en \d+ segundos\.$/');
    $this->assertGuest();
});

it('ignores a "remember" field sent by hand', function () {
    // Logging in with "remember" would set a remember token on this user.
    $user = User::factory()->create(['remember_token' => null]);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $this->assertAuthenticatedAs($user);

    foreach ($response->headers->getCookies() as $cookie) {
        expect($cookie->getName())->not->toStartWith('remember_');
    }

    expect($user->refresh()->remember_token)->toBeNull();
});

it('sends guests to the login', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
