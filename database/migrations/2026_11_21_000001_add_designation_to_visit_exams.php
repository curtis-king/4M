<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_exams', function (Blueprint $table) {
            $table->string('description')->nullable()->after('service_id');
        });

        // Une ligne peut désormais être identifiée par un libellé / numéro de ticket
        // sans service du catalogue (comme les lignes de facture en désignation libre).
        Schema::table('visit_exams', function (Blueprint $table) {
            $table->dropForeign(['service_id']);
            $table->unsignedBigInteger('service_id')->nullable()->change();
            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('visit_exams')->whereNull('service_id')->delete();

        Schema::table('visit_exams', function (Blueprint $table) {
            $table->dropForeign(['service_id']);
            $table->unsignedBigInteger('service_id')->nullable(false)->change();
            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
        });

        Schema::table('visit_exams', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
