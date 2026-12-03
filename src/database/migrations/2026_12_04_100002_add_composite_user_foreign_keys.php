<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Tables referenced by other domain tables: they get UNIQUE (id, user_id). */
    private const REFERENCED = ['accounts', 'categories', 'transactions', 'payment_templates'];

    /**
     * Links between domain tables: [table, column, referenced table, on delete].
     * Each simple foreign key becomes (column, user_id) -> table (id, user_id),
     * so the database rejects linking rows of different users. ON DELETE SET
     * NULL only nulls the link column (PostgreSQL 15+), never user_id.
     */
    private const LINKS = [
        ['transactions', 'account_id', 'accounts', 'RESTRICT'],
        ['transactions', 'category_id', 'categories', 'RESTRICT'],
        ['card_billing_rules', 'account_id', 'accounts', 'RESTRICT'],
        ['payment_templates', 'account_id', 'accounts', 'RESTRICT'],
        ['payment_templates', 'category_id', 'categories', 'SET NULL (category_id)'],
        ['payment_occurrences', 'payment_template_id', 'payment_templates', 'CASCADE'],
        ['payment_occurrences', 'transaction_id', 'transactions', 'RESTRICT'],
        ['categories', 'parent_id', 'categories', 'RESTRICT'],
    ];

    public function up(): void
    {
        foreach (self::REFERENCED as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_id_user_id_unique UNIQUE (id, user_id)");
        }

        foreach (self::LINKS as [$table, $column, $referenced, $onDelete]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_{$column}_foreign");
            DB::statement(
                "ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_user_id_foreign "
                ."FOREIGN KEY ({$column}, user_id) REFERENCES {$referenced} (id, user_id) ON DELETE {$onDelete}"
            );
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::LINKS) as [$table, $column, $referenced, $onDelete]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_{$column}_user_id_foreign");
            $simple = str_starts_with($onDelete, 'SET NULL') ? 'SET NULL' : $onDelete;
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_foreign FOREIGN KEY ({$column}) REFERENCES {$referenced} (id) ON DELETE {$simple}");
        }

        foreach (array_reverse(self::REFERENCED) as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_id_user_id_unique");
        }
    }
};
