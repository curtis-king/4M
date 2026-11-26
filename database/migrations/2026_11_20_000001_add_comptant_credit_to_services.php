<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'comptant')) {
                $table->decimal('comptant', 12, 2)->nullable()->after('price');
            }
            if (! Schema::hasColumn('services', 'credit')) {
                $table->decimal('credit', 12, 2)->nullable()->after('comptant');
            }
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('services', 'credit') ? 'credit' : null,
                Schema::hasColumn('services', 'comptant') ? 'comptant' : null,
            ]));

            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
