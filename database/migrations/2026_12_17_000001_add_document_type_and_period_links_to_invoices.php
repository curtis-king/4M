<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('document_type', 20)->nullable()->after('invoice_type');
            $table->foreignId('visit_id')->nullable()->unique()->after('document_type')
                ->constrained('visites')->nullOnDelete();
            $table->string('period_type', 20)->nullable()->after('statement_end_date');
            $table->index(['document_type', 'date'], 'invoices_document_type_date_idx');
        });

        Schema::create('invoice_period_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodic_invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('visit_invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->decimal('included_amount', 12, 2)->default(0);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['periodic_invoice_id', 'visit_invoice_id'], 'invoice_period_items_periodic_visit_unique');
            $table->index('visit_invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_period_items');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_document_type_date_idx');
            $table->dropUnique(['visit_id']);
            $table->dropForeign(['visit_id']);
            $table->dropColumn(['document_type', 'visit_id', 'period_type']);
        });
    }
};
