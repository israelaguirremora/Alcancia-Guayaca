<?php

use App\Finance\CategoryKind;
use App\Models\Category;
use Database\Seeders\DefaultCatalogSeeder;

it('seeds 13 expense and 7 income categories without duplicates when run twice', function () {
    $this->seed(DefaultCatalogSeeder::class);
    $this->seed(DefaultCatalogSeeder::class);

    expect(Category::ofKind(CategoryKind::Expense)->count())->toBe(13)
        ->and(Category::ofKind(CategoryKind::Income)->count())->toBe(7)
        ->and(Category::ofKind(CategoryKind::Expense)->distinct()->count('name'))->toBe(13)
        ->and(Category::ofKind(CategoryKind::Income)->distinct()->count('name'))->toBe(7)
        ->and(Category::whereNotNull('parent_id')->count())->toBe(0);
});
