<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;

it('redirects guests to login on every new route', function (string $method, string $routeName, ?string $parameter) {
    freezeGuayaquil('2026-11-15 12:00');
    $models = [
        'account' => makeAccount('Banco', AccountType::Savings),
        'category' => makeCategory('Hogar', CategoryKind::Expense),
    ];

    $url = route($routeName, $parameter ? [$parameter => $models[$parameter]] : []);
    auth()->logout();

    $this->call($method, $url)->assertRedirect(route('login'));
})->with([
    ['GET', 'dashboard', null],
    ['GET', 'accounts.index', null],
    ['POST', 'accounts.store', null],
    ['PUT', 'accounts.update', 'account'],
    ['POST', 'accounts.archive', 'account'],
    ['POST', 'accounts.unarchive', 'account'],
    ['GET', 'categories.index', null],
    ['POST', 'categories.store', null],
    ['PUT', 'categories.update', 'category'],
    ['POST', 'categories.archive', 'category'],
    ['POST', 'categories.unarchive', 'category'],
]);
