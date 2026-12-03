<?php

use Inertia\Testing\AssertableInertia as Assert;

it('renders the simple login without remember me or registration', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('canResetPassword')
            ->missing('canRegister'));

    $this->get('/register')->assertNotFound();
});

it('shows "Servicio no disponible" to guests from the recover password link', function () {
    $this->get(route('password.unavailable'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/unavailable'));
});
