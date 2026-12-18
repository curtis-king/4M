<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('coverage_discount_rate', 5, 2)->nullable()->after('coverage_rate');
            $table->decimal('coverage_discount_amount', 12, 2)->default(0)->after('coverage_discount_rate');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn(['coverage_discount_rate', 'coverage_discount_amount']);
        });
    }
};
