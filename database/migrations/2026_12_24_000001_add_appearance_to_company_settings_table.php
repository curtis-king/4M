<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Logo, nom affiché et organisation du menu
     * (doc/menu-et-identite-configurables.md § 4). Vide : valeurs d'origine.
     */
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('app_name', 40)->nullable();
            $table->string('app_tagline', 60)->nullable();
            $table->string('logo_path')->nullable();
            $table->json('navigation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['app_name', 'app_tagline', 'logo_path', 'navigation']);
        });
    }
};
