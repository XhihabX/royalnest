<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_parties', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('shop_name', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('party_type', 40)->default('shopkeeper'); // shopkeeper, party, regular
            $table->decimal('opening_balance', 12, 2)->default(0.00);
            $table->decimal('current_balance', 12, 2)->default(0.00);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['is_active', 'current_balance']);
        });

        Schema::create('credit_party_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_party_id')->constrained('credit_parties')->cascadeOnDelete();
            $table->string('type', 30); // due_bill | collection
            $table->date('transaction_date');
            $table->decimal('amount', 12, 2);
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->string('payment_method', 30)->nullable(); // cash, bkash, nagad, bank, other
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_status', 30)->nullable(); // null | voided
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreignId('compensating_transaction_id')->nullable()->constrained('account_transactions')->nullOnDelete();
            $table->timestamps();

            $table->index(['transaction_date', 'type', 'reversal_status'], 'cpt_date_type_rev_idx');
            $table->index(['credit_party_id', 'transaction_date'], 'cpt_party_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_party_transactions');
        Schema::dropIfExists('credit_parties');
    }
};
