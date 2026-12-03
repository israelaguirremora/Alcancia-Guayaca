<?php

namespace App\Finance;

use App\Models\Category;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * All category mutations. Maximum depth is 2 (a child cannot have children)
 * and a child has the same kind as its parent.
 */
class CategoryService
{
    /** Ways out when deleting a category tree that has active movements. */
    public const DELETE_ARCHIVE = 'archive';

    public const DELETE_REASSIGN = 'reassign';

    public const DELETE_UNCATEGORIZE = 'uncategorize';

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

    /**
     * What deleting a category would affect: its children, the active (not
     * soft deleted) movements of the whole tree, and the scheduled payment
     * templates (active and archived) that use it.
     *
     * @return array{children: int, active_movements: int, templates: int, active_templates: int, archived_templates: int}
     */
    public function deletionSummary(Category $category): array
    {
        $ids = $this->treeIds($category);
        $active = PaymentTemplate::whereIn('category_id', $ids)->whereNull('archived_at')->count();
        $archived = PaymentTemplate::whereIn('category_id', $ids)->whereNotNull('archived_at')->count();

        return [
            'children' => count($ids) - 1,
            'active_movements' => Transaction::whereIn('category_id', $ids)->count(),
            'templates' => $active + $archived,
            'active_templates' => $active,
            'archived_templates' => $archived,
        ];
    }

    /**
     * Delete a category for real. A parent is deleted with its children; a
     * child alone. Soft deleted movements of the tree lose their category.
     *
     * When the tree has active movements one way out is required:
     * - archive: archive instead of deleting (children too); templates untouched;
     * - reassign: move them, and the scheduled payment templates, to $target
     *   (same kind, active, outside the tree), then delete;
     * - uncategorize: leave them without category, then delete.
     * Whenever the tree is deleted, the templates still using it are left
     * without category.
     *
     * Returns false when the category was archived instead of deleted.
     */
    public function delete(Category $category, ?string $resolution = null, ?Category $target = null): bool
    {
        return DB::transaction(function () use ($category, $resolution, $target) {
            $ids = $this->treeIds($category);
            $active = Transaction::whereIn('category_id', $ids)->count();

            if ($resolution === self::DELETE_ARCHIVE) {
                $this->archive($category);

                return false;
            }

            if ($active > 0) {
                match ($resolution) {
                    self::DELETE_REASSIGN => $this->reassign($category, $ids, $target),
                    self::DELETE_UNCATEGORIZE => Transaction::whereIn('category_id', $ids)->update(['category_id' => null]),
                    default => throw new FinanceException(
                        "La categoría «{$category->name}» tiene ".($active === 1 ? '1 movimiento activo' : "{$active} movimientos activos").': elige archivarla, reasignar sus movimientos o dejarlos sin categoría.'
                    ),
                };
            }

            Transaction::onlyTrashed()->whereIn('category_id', $ids)->update(['category_id' => null]);
            PaymentTemplate::whereIn('category_id', $ids)->update(['category_id' => null]);

            // Children first: parent_id restricts deleting a parent with children.
            Category::whereIn('id', $ids)->whereKeyNot($category->id)->delete();
            $category->delete();

            return true;
        });
    }

    /**
     * @param  list<int>  $ids
     */
    private function reassign(Category $category, array $ids, ?Category $target): void
    {
        if ($target === null) {
            throw new FinanceException('Elige la categoría a la que se moverán los movimientos.');
        }

        if ($target->kind !== $category->kind) {
            throw new FinanceException("La categoría «{$target->name}» es de otro tipo; elige una de tipo {$category->kind->label()}.");
        }

        if ($target->isArchived()) {
            throw new FinanceException("La categoría «{$target->name}» está archivada.");
        }

        if (in_array($target->id, $ids, true)) {
            throw new FinanceException('Los movimientos no se pueden mover a una categoría que también se va a borrar.');
        }

        Transaction::whereIn('category_id', $ids)->update(['category_id' => $target->id]);
        PaymentTemplate::whereIn('category_id', $ids)->update(['category_id' => $target->id]);
    }

    /**
     * The category and, for a parent, its children (archived ones included).
     *
     * @return list<int>
     */
    private function treeIds(Category $category): array
    {
        $children = $category->parent_id === null
            ? $category->children()->pluck('id')->all()
            : [];

        return [$category->id, ...$children];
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
