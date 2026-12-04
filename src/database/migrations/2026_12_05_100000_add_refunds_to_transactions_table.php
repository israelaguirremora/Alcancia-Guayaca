<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Refunds: a fourth movement type linked to the expense it refunds. A refund
 * adds to its destination account and has no category, nature or transfer:
 * reports derive them from the original expense through refund_of_id.
 *
 * The link is a composite foreign key (refund_of_id, user_id) to
 * transactions (id, user_id), so a refund can only point to a movement of
 * the same user. That the referenced row is an active expense and that the
 * refunds never exceed it is enforced by TransactionService.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_type_check');
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_type_check CHECK (type IN ('income', 'expense', 'transfer_in', 'transfer_out', 'refund'))");

        DB::statement('ALTER TABLE transactions ADD COLUMN refund_of_id bigint NULL');
        DB::statement(
            'ALTER TABLE transactions ADD CONSTRAINT transactions_refund_of_id_user_id_foreign '
            .'FOREIGN KEY (refund_of_id, user_id) REFERENCES transactions (id, user_id) ON DELETE RESTRICT'
        );

        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_refund_shape_check CHECK (type <> 'refund' OR (refund_of_id IS NOT NULL AND category_id IS NULL AND nature IS NULL AND transfer_id IS NULL))");
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_refund_of_only_refund_check CHECK (type = 'refund' OR refund_of_id IS NULL)");
        DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_refund_not_self_check CHECK (refund_of_id <> id)');

        DB::statement('CREATE INDEX transactions_user_id_refund_of_id_index ON transactions (user_id, refund_of_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX transactions_user_id_refund_of_id_index');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_refund_not_self_check');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_refund_of_only_refund_check');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_refund_shape_check');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_refund_of_id_user_id_foreign');
        DB::statement('ALTER TABLE transactions DROP COLUMN refund_of_id');

        // Fails while refund rows exist: they must be removed by hand first.
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_type_check');
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_type_check CHECK (type IN ('income', 'expense', 'transfer_in', 'transfer_out'))");
    }
};
