<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->string('recurrence', 20);
            // Always the first day of a month: the first period of the series.
            $table->date('starts_on');
            $table->smallInteger('day_from');
            $table->smallInteger('day_to');
            // Both null: permanent.
            $table->integer('duration_value')->nullable();
            $table->string('duration_unit', 10)->nullable();
            $table->string('amount_mode', 10);
            // The amount when fixed, the minimum when it is a range.
            $table->bigInteger('amount_min_cents');
            $table->bigInteger('amount_max_cents')->nullable();
            // Default account; for a contribution, the destination investment account.
            $table->foreignId('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            // Categories can be deleted for real: the template just loses it.
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('nature', 20)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index('archived_at');
        });

        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_kind_check CHECK (kind IN ('income', 'expense', 'contribution'))");
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_recurrence_check CHECK (recurrence IN ('monthly', 'yearly', 'once'))");
        DB::statement('ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_starts_on_first_day_check CHECK (EXTRACT(DAY FROM starts_on) = 1)');
        DB::statement('ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_days_check CHECK (day_from BETWEEN 1 AND 31 AND day_to BETWEEN 1 AND 31 AND day_from <= day_to)');
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_duration_unit_check CHECK (duration_unit IS NULL OR duration_unit IN ('days', 'months', 'years'))");
        DB::statement('ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_duration_pair_check CHECK ((duration_value IS NULL AND duration_unit IS NULL) OR (duration_value IS NOT NULL AND duration_unit IS NOT NULL AND duration_value > 0))');
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_once_no_duration_check CHECK (recurrence <> 'once' OR duration_value IS NULL)");
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_amount_mode_check CHECK (amount_mode IN ('fixed', 'range'))");
        DB::statement('ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_amount_min_positive_check CHECK (amount_min_cents > 0)');
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_amount_max_check CHECK ((amount_mode = 'fixed' AND amount_max_cents IS NULL) OR (amount_mode = 'range' AND amount_max_cents IS NOT NULL AND amount_max_cents > amount_min_cents))");
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_nature_check CHECK (nature IS NULL OR (nature IN ('necessary', 'want', 'unforeseen') AND kind = 'expense'))");
        DB::statement("ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_no_category_on_contribution_check CHECK (category_id IS NULL OR kind <> 'contribution')");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_templates');
    }
};
