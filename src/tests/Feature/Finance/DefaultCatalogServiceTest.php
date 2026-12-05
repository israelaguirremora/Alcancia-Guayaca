<?php

use App\Finance\CategoryKind;
use App\Finance\DefaultCatalogService;
use App\Models\Category;
use App\Models\User;
use App\Ownership\Owner;

it('copies 14 expense and 7 income categories to a user without duplicates when run twice', function () {
    $user = User::factory()->create();
    $catalog = app(DefaultCatalogService::class);

    expect($catalog->copyTo($user))->toBe(21)
        ->and($catalog->copyTo($user))->toBe(0);

    Owner::actAs($user, function () {
        expect(Category::ofKind(CategoryKind::Expense)->count())->toBe(14)
            ->and(Category::ofKind(CategoryKind::Income)->count())->toBe(7)
            ->and(Category::ofKind(CategoryKind::Expense)->distinct()->count('name'))->toBe(14)
            ->and(Category::ofKind(CategoryKind::Income)->distinct()->count('name'))->toBe(7)
            ->and(Category::whereNotNull('parent_id')->count())->toBe(0);
    });
});

it('gives each user its own copy of the catalog', function () {
    [$a, $b] = User::factory()->count(2)->create();
    $catalog = app(DefaultCatalogService::class);

    $catalog->copyTo($a);
    $catalog->copyTo($b);

    expect(Category::acrossAllUsers()->count())->toBe(42)
        ->and(Category::acrossAllUsers()->where('user_id', $a->id)->count())->toBe(21)
        ->and(Category::acrossAllUsers()->where('user_id', $b->id)->count())->toBe(21);
});

it('seeds nothing globally', function () {
    $this->seed();

    expect(Category::acrossAllUsers()->count())->toBe(0);
});
