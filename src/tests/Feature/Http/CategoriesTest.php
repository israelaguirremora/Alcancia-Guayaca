<?php

use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Models\Category;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists categories with their children', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);
    app(CategoryService::class)->create('Muebles', CategoryKind::Expense, $home);
    makeCategory('Sueldo', CategoryKind::Income);

    $this->get(route('categories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('categories/index')
            ->has('categories', 2)
            ->where('categories.0.name', 'Hogar')
            ->where('categories.0.children.0.name', 'Muebles')
            ->has('kinds', 2));
});

it('creates a category with a parent', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);

    $this->post(route('categories.store'), [
        'name' => 'Muebles',
        'kind' => 'expense',
        'parent_id' => $home->id,
    ])->assertRedirect(route('categories.index'))->assertSessionHasNoErrors();

    expect(Category::where('name', 'Muebles')->sole()->parent_id)->toBe($home->id);
});

it('rejects a third level', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);
    $furniture = app(CategoryService::class)->create('Muebles', CategoryKind::Expense, $home);

    $this->post(route('categories.store'), [
        'name' => 'Sillas',
        'kind' => 'expense',
        'parent_id' => $furniture->id,
    ])->assertSessionHasErrors(['form' => 'Una subcategoría no puede tener subcategorías.']);

    expect(Category::where('name', 'Sillas')->exists())->toBeFalse();
});

it('rejects a kind different from the parent', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);

    $this->post(route('categories.store'), [
        'name' => 'Arriendo cobrado',
        'kind' => 'income',
        'parent_id' => $home->id,
    ])->assertSessionHasErrors('form');

    expect(Category::where('name', 'Arriendo cobrado')->exists())->toBeFalse();
});

it('archives a category together with its children', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);
    $furniture = app(CategoryService::class)->create('Muebles', CategoryKind::Expense, $home);

    $this->post(route('categories.archive', $home))->assertRedirect(route('categories.index'));

    expect($home->fresh()->isArchived())->toBeTrue()
        ->and($furniture->fresh()->isArchived())->toBeTrue();
});

it('shows the service error when unarchiving a child of an archived parent', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);
    $furniture = app(CategoryService::class)->create('Muebles', CategoryKind::Expense, $home);
    app(CategoryService::class)->archive($home);

    $this->from(route('categories.index'))
        ->post(route('categories.unarchive', $furniture))
        ->assertRedirect(route('categories.index'))
        ->assertSessionHasErrors(['form' => 'No se puede desarchivar una subcategoría mientras su categoría padre esté archivada.']);

    expect($furniture->fresh()->isArchived())->toBeTrue();
});

it('renames a category without changing its kind or parent', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);

    $this->put(route('categories.update', $home), [
        'name' => 'Casa',
        'kind' => 'income',
        'parent_id' => 999,
    ])->assertRedirect(route('categories.index'))->assertSessionHasNoErrors();

    $home->refresh();

    expect($home->name)->toBe('Casa')
        ->and($home->kind)->toBe(CategoryKind::Expense)
        ->and($home->parent_id)->toBeNull();
});

it('sends no amounts to the categories screen', function () {
    makeCategory('Hogar', CategoryKind::Expense);

    $this->get(route('categories.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('categories/index')
            ->missing('categories.0.balance_formatted')
            ->missing('totals'));
});
