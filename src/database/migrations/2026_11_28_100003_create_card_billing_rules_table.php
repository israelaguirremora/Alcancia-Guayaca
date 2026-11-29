<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_billing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->smallInteger('cutoff_day');
            $table->smallInteger('payment_due_day');
            $table->smallInteger('alert_days_before')->default(5);
            // Always the first day of a month.
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['account_id', 'effective_from']);
        });

        DB::statement('ALTER TABLE card_billing_rules ADD CONSTRAINT card_billing_rules_cutoff_day_check CHECK (cutoff_day BETWEEN 1 AND 31)');
        DB::statement('ALTER TABLE card_billing_rules ADD CONSTRAINT card_billing_rules_payment_due_day_check CHECK (payment_due_day BETWEEN 1 AND 31)');
        DB::statement('ALTER TABLE card_billing_rules ADD CONSTRAINT card_billing_rules_alert_days_before_check CHECK (alert_days_before BETWEEN 0 AND 30)');
        DB::statement('ALTER TABLE card_billing_rules ADD CONSTRAINT card_billing_rules_effective_from_first_day_check CHECK (EXTRACT(DAY FROM effective_from) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('card_billing_rules');
    }
};
