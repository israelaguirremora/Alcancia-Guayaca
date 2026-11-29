<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('type', 20);
            // Signed balance at creation; for credit cards, the initial debt stored as a negative number.
            $table->bigInteger('opening_balance_cents')->default(0);
            $table->boolean('counts_as_available');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (type IN ('cash', 'savings', 'checking', 'credit_card', 'investment', 'other'))");
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_credit_card_not_available_check CHECK (type <> 'credit_card' OR counts_as_available = false)");
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
