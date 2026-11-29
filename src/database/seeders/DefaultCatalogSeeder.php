<?php

namespace Database\Seeders;

use App\Finance\CategoryKind;
use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Generic (non-personal) default categories. Idempotent: running it again
 * does not create duplicates.
 */
class DefaultCatalogSeeder extends Seeder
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

    public function run(): void
    {
        foreach (self::EXPENSE_CATEGORIES as $name) {
            $this->ensure($name, CategoryKind::Expense);
        }

        foreach (self::INCOME_CATEGORIES as $name) {
            $this->ensure($name, CategoryKind::Income);
        }
    }

    private function ensure(string $name, CategoryKind $kind): void
    {
        Category::firstOrCreate([
            'name' => $name,
            'kind' => $kind->value,
            'parent_id' => null,
        ]);
    }
}
