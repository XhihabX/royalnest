<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operating_expenses', function (Blueprint $table) {
            $table->string('category', 80)->change();
        });

        Schema::table('wastages', function (Blueprint $table) {
            $table->string('reason', 80)->change();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('department', 80)->default('kitchen')->change();
            $table->string('assigned_shift', 50)->default('morning')->change();
        });

        Schema::table('employee_attendances', function (Blueprint $table) {
            $table->string('shift', 50)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('department', 50)->default('kitchen')->change();
            $table->string('assigned_shift', 20)->default('both')->change();
        });

        Schema::table('employee_attendances', function (Blueprint $table) {
            $table->string('shift', 20)->nullable()->default(null)->change();
        });
    }
};
