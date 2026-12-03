<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Nothing is seeded globally: every domain row has an owner. Users are
     * created with `usuario:crear` (which copies the category catalog) and
     * demo data with `demo:sembrar {correo}`.
     */
    public function run(): void
    {
        //
    }
}
