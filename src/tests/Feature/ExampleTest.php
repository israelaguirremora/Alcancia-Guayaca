<?php

use App\Models\User;

test('the root redirects guests to the login page', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('the root redirects authenticated users to the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('home'))->assertRedirect(route('dashboard'));
});
