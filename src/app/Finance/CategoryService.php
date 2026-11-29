<?php

namespace App\Finance;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

/**
 * All category mutations. Maximum depth is 2 (a child cannot have children)
 * and a child has the same kind as its parent.
 */
class CategoryService
{
    public function create(string $name, CategoryKind $kind, ?Category $parent = null): Category
    {
        $name = $this->cleanName($name);

        if ($parent !== null) {
            if ($parent->parent_id !== null) {
                throw new FinanceException('Una subcategoría no puede tener subcategorías.');
            }

            if ($parent->kind !== $kind) {
                throw new FinanceException('Una subcategoría debe ser del mismo tipo (ingreso o gasto) que su categoría padre.');
            }

            if ($parent->isArchived()) {
                throw new FinanceException('No se puede crear una subcategoría dentro de una categoría archivada.');
            }
        }

        return Category::create([
            'name' => $name,
            'kind' => $kind,
            'parent_id' => $parent?->id,
        ]);
    }

    public function rename(Category $category, string $name): Category
    {
        $category->update(['name' => $this->cleanName($name)]);

        return $category;
    }

    /**
     * Archive a category together with its active children.
     */
    public function archive(Category $category): Category
    {
        DB::transaction(function () use ($category) {
            $now = now();

            if (! $category->isArchived()) {
                $category->update(['archived_at' => $now]);
            }

            $category->children()->whereNull('archived_at')->update(['archived_at' => $now]);
        });

        return $category;
    }

    /**
     * Unarchive a category. A child can only be unarchived while its parent is active.
     * Children of an unarchived parent stay archived.
     */
    public function unarchive(Category $category): Category
    {
        if ($category->parent_id !== null && $category->parent()->value('archived_at') !== null) {
            throw new FinanceException('No se puede desarchivar una subcategoría mientras su categoría padre esté archivada.');
        }

        if ($category->isArchived()) {
            $category->update(['archived_at' => null]);
        }

        return $category;
    }

    private function cleanName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new FinanceException('El nombre de la categoría es obligatorio.');
        }

        if (mb_strlen($name) > 100) {
            throw new FinanceException('El nombre de la categoría no puede superar 100 caracteres.');
        }

        return $name;
    }
}
