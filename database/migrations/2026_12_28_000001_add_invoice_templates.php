<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Modèles de factures (doc/modeles-factures-configurables.md) : réglages par
     * type, et modèle figé sur chaque facture au moment de sa certification.
     */
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->json('invoice_templates')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->json('print_template')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('invoice_templates');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('print_template');
        });
    }
};
