<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A row exists only when the user acted on an occurrence (paid,
        // skipped or adjusted) or when an edit froze a past occurrence.
        Schema::create('payment_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_template_id')->constrained('payment_templates')->cascadeOnDelete();
            // Always the first day of a month.
            $table->date('period');
            $table->date('due_on_override')->nullable();
            $table->bigInteger('amount_min_cents_override')->nullable();
            $table->bigInteger('amount_max_cents_override')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['payment_template_id', 'period']);
        });

        DB::statement('ALTER TABLE payment_occurrences ADD CONSTRAINT payment_occurrences_period_first_day_check CHECK (EXTRACT(DAY FROM period) = 1)');
        DB::statement('ALTER TABLE payment_occurrences ADD CONSTRAINT payment_occurrences_amount_min_check CHECK (amount_min_cents_override IS NULL OR amount_min_cents_override > 0)');
        DB::statement('ALTER TABLE payment_occurrences ADD CONSTRAINT payment_occurrences_amount_max_check CHECK (amount_max_cents_override IS NULL OR (amount_min_cents_override IS NOT NULL AND amount_max_cents_override > amount_min_cents_override))');
        DB::statement('ALTER TABLE payment_occurrences ADD CONSTRAINT payment_occurrences_paid_or_skipped_check CHECK (skipped_at IS NULL OR transaction_id IS NULL)');
        DB::statement('CREATE UNIQUE INDEX payment_occurrences_transaction_id_unique ON payment_occurrences (transaction_id) WHERE transaction_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_occurrences');
    }
};
