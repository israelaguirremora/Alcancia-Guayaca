<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Days before the due date when the dashboard starts alerting
        // (expenses and contributions). Existing templates get 3.
        Schema::table('payment_templates', function (Blueprint $table) {
            $table->smallInteger('alert_days_before')->default(3);
        });

        DB::statement('ALTER TABLE payment_templates ADD CONSTRAINT payment_templates_alert_days_before_check CHECK (alert_days_before BETWEEN 0 AND 30)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payment_templates DROP CONSTRAINT payment_templates_alert_days_before_check');

        Schema::table('payment_templates', function (Blueprint $table) {
            $table->dropColumn('alert_days_before');
        });
    }
};
