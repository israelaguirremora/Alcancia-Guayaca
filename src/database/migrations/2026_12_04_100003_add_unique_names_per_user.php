<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Names are unique per user among active rows, ignoring case and
     * surrounding spaces: accounts by (name, type); categories by (name,
     * kind, parent). Two users may both have «Efectivo».
     */
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX accounts_user_type_name_active_unique ON accounts (user_id, type, lower(btrim(name))) WHERE archived_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX categories_user_kind_parent_name_active_unique ON categories (user_id, kind, COALESCE(parent_id, 0), lower(btrim(name))) WHERE archived_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX categories_user_kind_parent_name_active_unique');
        DB::statement('DROP INDEX accounts_user_type_name_active_unique');
    }
};
