<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Domain tables, parents first. */
    private const TABLES = [
        'accounts',
        'categories',
        'transactions',
        'card_billing_rules',
        'payment_templates',
        'payment_occurrences',
    ];

    /**
     * Every domain row gets an owner. Existing rows go to the only user; with
     * no user or several users and existing rows the migration aborts (it
     * never guesses owners). With empty tables only the column is added.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            });
        }

        $rows = array_sum(array_map(fn (string $table) => DB::table($table)->count(), self::TABLES));

        if ($rows > 0) {
            $users = DB::table('users')->pluck('id');

            if ($users->count() !== 1) {
                throw new RuntimeException(
                    "No se puede asignar dueño a los {$rows} registros existentes: hay {$users->count()} usuarios y la migración solo los asigna cuando hay exactamente uno. Asigna los datos a mano antes de migrar."
                );
            }

            foreach (self::TABLES as $table) {
                DB::table($table)->update(['user_id' => $users->first()]);
            }
        }

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN user_id SET NOT NULL");
        }

        // Per-user lookups: lists, balances and monthly sums by date.
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['user_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'occurred_on']);
        });

        foreach (array_reverse(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('user_id');
            });
        }
    }
};
