<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('preauthorization_code')->nullable()->after('company_site');
            $table->decimal('preauthorization_total', 12, 2)->nullable()->after('preauthorization_code');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['preauthorization_code', 'preauthorization_total']);
        });
    }
};
