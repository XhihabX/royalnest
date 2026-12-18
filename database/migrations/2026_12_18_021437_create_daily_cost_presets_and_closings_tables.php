<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('daily_cost_presets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('category', 60)->nullable();
            $table->decimal('default_amount', 12, 2)->default(0.00);
            $table->boolean('is_required_daily')->default(true);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('daily_closings', function (Blueprint $table) {
            $table->id();
            $table->date('closing_date')->unique();
            $table->decimal('yesterday_cash', 12, 2)->default(0.00);
            $table->decimal('closing_cash', 12, 2)->nullable();
            $table->decimal('cash_outflows', 12, 2)->default(0.00);
            $table->decimal('calculated_cash_sales', 12, 2)->default(0.00);
            $table->decimal('total_sales', 12, 2)->default(0.00);
            $table->json('selected_expense_ids')->nullable();
            $table->json('selected_presets')->nullable();
            $table->json('extra_items')->nullable();
            $table->boolean('include_staff_salary')->default(true);
            $table->boolean('include_consumptions')->default(true);
            $table->decimal('total_pnl_cost', 12, 2)->default(0.00);
            $table->decimal('net_profit', 12, 2)->default(0.00);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_closings');
        Schema::dropIfExists('daily_cost_presets');
    }
};
