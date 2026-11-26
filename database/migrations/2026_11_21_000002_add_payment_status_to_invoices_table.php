<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('invoices', 'payment_status')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('payment_status', 20)->default('a_credit')->after('status');
            });
        }

        // Backfill based on existing data without overwriting anything destructively.
        DB::table('invoices')
            ->where('status', 'annulee')
            ->update(['payment_status' => 'a_credit']);

        DB::table('invoices')
            ->where('status', '!=', 'annulee')
            ->whereColumn('paid_amount', '>=', 'total')
            ->where('total', '>', 0)
            ->update(['payment_status' => 'payee']);

        DB::table('invoices')
            ->where('status', '!=', 'annulee')
            ->where('paid_amount', '>', 0)
            ->whereColumn('paid_amount', '<', 'total')
            ->update(['payment_status' => 'acompte']);

        DB::table('invoices')
            ->where('status', '!=', 'annulee')
            ->where(function ($q) {
                $q->whereNull('paid_amount')->orWhere('paid_amount', '<=', 0);
            })
            ->where(function ($q) {
                $q->whereColumn('paid_amount', '<', 'total')->orWhere('total', '<=', 0);
            })
            ->where('payment_status', 'a_credit')
            ->update(['payment_status' => 'a_credit']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'payment_status')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('payment_status');
            });
        }
    }
};
