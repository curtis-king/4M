<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Avoirs certifiés SFEC (doc/avoirs.md) : un avoir est une facture de type
 * « credit_note » rattachée à sa facture d'origine. SFEC n'accepte qu'un avoir
 * par facture : credited_invoice_id est donc unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('credited_invoice_id')->nullable()->unique()->after('visit_id')
                ->constrained('invoices')->restrictOnDelete();
            $table->string('credit_reason', 40)->nullable()->after('credited_invoice_id');
            $table->string('credit_reason_detail', 500)->nullable()->after('credit_reason');
            // Règlement d'un avoir sur une facture déjà payée : refund (remboursé) ou credit (gardé en crédit).
            $table->string('credit_settlement', 10)->nullable()->after('credit_reason_detail');
        });

        // Série distincte AV-4M-AAAA-NNNNNN, sans réutilisation de numéro.
        Schema::create('credit_note_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        $permission = Permission::firstOrCreate(['name' => 'create credit note', 'guard_name' => 'web']);

        Role::query()
            ->whereIn('name', ['administrateur', 'comptable'])
            ->where('guard_name', 'web')
            ->get()
            ->each(function (Role $role) use ($permission) {
                if (! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = Permission::query()->where('name', 'create credit note')->where('guard_name', 'web')->first();
        if ($permission) {
            $permission->roles()->detach();
            $permission->users()->detach();
            $permission->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::dropIfExists('credit_note_sequences');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credited_invoice_id');
            $table->dropColumn(['credit_reason', 'credit_reason_detail', 'credit_settlement']);
        });

        DB::table('invoices')->where('document_type', 'credit_note')->update(['document_type' => null]);
    }
};
