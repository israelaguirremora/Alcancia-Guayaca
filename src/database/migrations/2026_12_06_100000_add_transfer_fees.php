<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Transfer fees ("comisión de transferencia"): the bank charges a fixed
 * amount on top of what arrives. The fee is a separate expense row linked to
 * the movement that caused it (an expense paying an occurrence, or the
 * transfer_out row of a transfer) through fee_of_id, so balances, the
 * dashboard and every report treat it as a normal expense.
 *
 * The link is a composite foreign key (fee_of_id, user_id) to transactions
 * (id, user_id): a fee can only point to a movement of the same user. ON
 * DELETE CASCADE is only a safety net for physical deletes; movements are
 * soft deleted and TransactionService soft deletes the fee with its parent.
 * At most one active fee per parent (soft-deleted fees do not count, so a
 * fee removed by an edit can be added again). That the parent is not itself
 * a fee (no chains) is enforced by TransactionService.
 *
 * payment_templates.fee_amount_cents is the default fee that pre-fills the
 * payment of each occurrence (expenses and contributions only).
 *
 * Additive and nullable: safe on a populated database.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE transactions ADD COLUMN fee_of_id bigint NULL');
        DB::statement(
            'ALTER TABLE transactions ADD CONSTRAINT transactions_fee_of_id_user_id_foreign '
            .'FOREIGN KEY (fee_of_id, user_id) REFERENCES transactions (id, user_id) ON DELETE CASCADE'
        );
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_fee_only_expense_check CHECK (fee_of_id IS NULL OR type = 'expense')");
        DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_fee_not_self_check CHECK (fee_of_id <> id)');
        DB::statement('CREATE UNIQUE INDEX transactions_fee_of_id_active_unique ON transactions (fee_of_id) WHERE fee_of_id IS NOT NULL AND deleted_at IS NULL');
        // Lookups by parent, soft-deleted fees included (cascade, history).
        DB::statement('CREATE INDEX transactions_user_id_fee_of_id_index ON transactions (user_id, fee_of_id)');

        DB::statement('ALTER TABLE payment_templates ADD COLUMN fee_amount_cents bigint NULL');
        DB::statement('ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_fee_amount_positive_check CHECK (fee_amount_cents IS NULL OR fee_amount_cents > 0)');
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_no_fee_on_income_check CHECK (fee_amount_cents IS NULL OR kind <> 'income')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payment_templates DROP CONSTRAINT payment_templates_no_fee_on_income_check');
        DB::statement('ALTER TABLE payment_templates DROP CONSTRAINT payment_templates_fee_amount_positive_check');
        DB::statement('ALTER TABLE payment_templates DROP COLUMN fee_amount_cents');

        // Fee rows stay as plain expenses: only the link is dropped.
        DB::statement('DROP INDEX transactions_user_id_fee_of_id_index');
        DB::statement('DROP INDEX transactions_fee_of_id_active_unique');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_fee_not_self_check');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_fee_only_expense_check');
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT transactions_fee_of_id_user_id_foreign');
        DB::statement('ALTER TABLE transactions DROP COLUMN fee_of_id');
    }
};
