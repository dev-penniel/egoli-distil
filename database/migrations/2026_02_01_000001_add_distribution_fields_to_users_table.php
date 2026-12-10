<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('internal_sales')->after('email');
            $table->string('phone')->nullable()->after('role');
            $table->string('employee_code')->nullable()->unique()->after('phone');
            $table->boolean('is_active')->default(true)->after('employee_code');
            $table->index('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone', 'employee_code', 'is_active']);
        });
    }
};
