<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrige les clés étrangères des documents comptables sur les bases déjà
 * migrées (MySQL/MariaDB/PostgreSQL).
 *
 * - invoices/devis.created_by : nullOnDelete (ne détruit plus l'historique)
 * - invoices/devis/visites.client_id : restrictOnDelete (protège les données)
 *
 * Les migrations d'origine ont été corrigées pour les installations neuves et
 * pour SQLite (tests) ; cette migration aligne les bases existantes.
 */
return new class extends Migration
{
    private array $drivers = ['mysql', 'mariadb', 'pgsql'];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), $this->drivers, true)) {
            return;
        }

        // invoices
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
            $table->dropForeign(['created_by']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->change();
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        // devis
        Schema::table('devis', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
            $table->dropForeign(['created_by']);
        });
        Schema::table('devis', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->change();
        });
        Schema::table('devis', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        // visites
        Schema::table('visites', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });
        Schema::table('visites', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), $this->drivers, true)) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->cascadeOnDelete();
        });

        Schema::table('devis', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });
        Schema::table('devis', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->cascadeOnDelete();
        });

        Schema::table('visites', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });
        Schema::table('visites', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->cascadeOnDelete();
        });
    }
};
