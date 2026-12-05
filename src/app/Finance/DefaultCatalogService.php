<?php

namespace App\Finance;

use App\Models\Category;
use App\Models\User;
use App\Ownership\Owner;
use Illuminate\Support\Facades\DB;

/**
 * Generic (non-personal) default categories, copied to each user when the
 * user is created. Idempotent by name within that user: copying again does
 * not create duplicates (an archived category with the same name counts).
 */
class DefaultCatalogService
{
    public const EXPENSE_CATEGORIES = [
        'Alimentación',
        'Transporte',
        'Vivienda',
        'Servicios básicos',
        'Salud',
        'Educación',
        'Entretenimiento y suscripciones',
        'Ropa y cuidado personal',
        'Hogar',
        'Mascotas',
        'Regalos y donaciones',
        'Impuestos, multas y comisiones',
        // Transfer fees go here (CategoryService::FEE_CATEGORY_NAME).
        CategoryService::FEE_CATEGORY_NAME,
        'Otros',
    ];

    public const INCOME_CATEGORIES = [
        'Sueldo',
        'Décimos',
        'Utilidades',
        'Ingresos extra',
        'Rendimientos',
        'Reembolsos',
        'Otros',
    ];

    /**
     * Copy the catalog to $user. Returns how many categories were created.
     */
    public function copyTo(User $user): int
    {
        return Owner::actAs($user, fn () => DB::transaction(function () {
            $created = 0;

            foreach ([CategoryKind::Expense->value => self::EXPENSE_CATEGORIES, CategoryKind::Income->value => self::INCOME_CATEGORIES] as $kind => $names) {
                foreach ($names as $name) {
                    $category = Category::firstOrCreate(['name' => $name, 'kind' => $kind, 'parent_id' => null]);
                    $created += $category->wasRecentlyCreated ? 1 : 0;
                }
            }

            return $created;
        }));
    }
}
