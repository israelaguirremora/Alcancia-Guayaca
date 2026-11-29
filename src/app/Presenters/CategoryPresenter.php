<?php

namespace App\Presenters;

use App\Finance\CategoryKind;
use App\Models\Category;

/**
 * Builds the props of the categories page: root categories with their
 * children (one level), active and archived.
 */
class CategoryPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function index(): array
    {
        $roots = Category::query()
            ->roots()
            ->with(['children' => fn ($query) => $query->orderBy('name')->orderBy('id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return [
            'categories' => $roots->map(fn (Category $root) => [
                'id' => $root->id,
                'name' => $root->name,
                'kind' => $root->kind->value,
                'archived' => $root->isArchived(),
                'children' => $root->children->map(fn (Category $child) => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'archived' => $child->isArchived(),
                ])->values()->all(),
            ])->values()->all(),
            'kinds' => [
                ['value' => CategoryKind::Expense->value, 'label' => 'Gastos', 'singular' => CategoryKind::Expense->label()],
                ['value' => CategoryKind::Income->value, 'label' => 'Ingresos', 'singular' => CategoryKind::Income->label()],
            ],
        ];
    }
}
