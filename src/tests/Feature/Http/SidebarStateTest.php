<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('shares the sidebar as open by default', function () {
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', true));
});

it('shares the sidebar as collapsed when the state cookie is false', function () {
    $this->withUnencryptedCookie('sidebar_state', 'false')
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', false));
});

it('shares the sidebar as open when the state cookie is true', function () {
    $this->withUnencryptedCookie('sidebar_state', 'true')
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', true));
});
