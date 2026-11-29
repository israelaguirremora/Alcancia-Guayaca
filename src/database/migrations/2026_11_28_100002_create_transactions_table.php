<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('type', 20);
            $table->bigInteger('amount_cents');
            $table->date('occurred_on');
            $table->string('nature', 20)->nullable();
            $table->text('note')->nullable();
            $table->uuid('transfer_id')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['transfer_id', 'type']);
            $table->index(['account_id', 'occurred_on']);
            $table->index('occurred_on');
            $table->index('category_id');
            $table->index('transfer_id');
        });

        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_type_check CHECK (type IN ('income', 'expense', 'transfer_in', 'transfer_out'))");
        DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_amount_positive_check CHECK (amount_cents > 0)');
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_nature_check CHECK (nature IS NULL OR nature IN ('necessary', 'want', 'unforeseen'))");
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_transfer_id_check CHECK ((transfer_id IS NOT NULL) = (type IN ('transfer_in', 'transfer_out')))");
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_nature_only_expense_check CHECK (nature IS NULL OR type = 'expense')");
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_no_category_on_transfer_check CHECK (category_id IS NULL OR type IN ('income', 'expense'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
