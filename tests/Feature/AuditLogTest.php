<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creation_records_actor_label_and_values_with_masked_password(): void
    {
        $actor = User::factory()->create(['name' => 'Alice Martin']);
        $this->actingAs($actor);

        $target = User::factory()->create([
            'name' => 'Bob Durand',
            'email' => 'bob@example.com',
        ]);

        $log = AuditLog::query()->where('event', 'created')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $target->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($actor->id, $log->causer_id);
        $this->assertSame('Alice Martin', $log->causer_name);
        $this->assertStringContainsString('Bob Durand', $log->auditable_label);
        $this->assertSame('Bob Durand', $log->changes['name']['new']);
        $this->assertNull($log->changes['name']['old']);
        $this->assertSame(AuditLogger::MASK, $log->changes['password']['new']);
        $this->assertStringNotContainsString('$2y$', json_encode($log->changes));
    }

    public function test_update_records_old_and_new_values_but_ignores_timestamp_only_change(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $target = User::factory()->create(['email' => 'avant@example.com']);
        $before = AuditLog::query()->count();

        $target->update(['email' => 'apres@example.com']);

        $log = AuditLog::query()->where('event', 'updated')->latest('id')->first();

        $this->assertSame($before + 1, AuditLog::query()->count());
        $this->assertSame('avant@example.com', $log->changes['email']['old']);
        $this->assertSame('apres@example.com', $log->changes['email']['new']);
        $this->assertArrayNotHasKey('updated_at', $log->changes);

        $log->delete();
        $target->touch();

        $this->assertSame(0, AuditLog::query()->where('event', 'updated')->count());
    }

    public function test_update_of_sensitive_field_is_masked(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $target = User::factory()->create();
        $target->update(['password' => 'nouveau-secret']);

        $log = AuditLog::query()->where('event', 'updated')->latest('id')->first();

        $this->assertSame(AuditLogger::MASK, $log->changes['password']['old']);
        $this->assertSame(AuditLogger::MASK, $log->changes['password']['new']);
        $this->assertStringNotContainsString('nouveau-secret', json_encode($log->changes));
    }

    public function test_deletion_records_old_snapshot(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $target = User::factory()->create(['email' => 'parti@example.com']);
        $target->delete();

        $log = AuditLog::query()->where('event', 'deleted')->latest('id')->first();

        $this->assertSame(User::class, $log->auditable_type);
        $this->assertSame($target->id, $log->auditable_id);
        $this->assertSame('parti@example.com', $log->changes['email']['old']);
        $this->assertNull($log->changes['email']['new']);
    }

    public function test_without_auditing_suspends_then_restores_logging(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $target = User::factory()->create();
        $before = AuditLog::query()->count();

        Audit::without(function () use ($target): void {
            $target->update(['name' => 'Silencieux']);
            $target->delete();
        });

        $this->assertSame($before, AuditLog::query()->count());

        $target2 = User::factory()->create();
        $this->assertSame($before + 1, AuditLog::query()->count());
        $this->assertNotNull($target2);
    }

    public function test_explicit_action_is_recorded(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $target = User::factory()->create(['name' => 'Cible']);

        Audit::log('action', $target, ['fichier' => 'import.xlsx', 'lignes' => 12]);

        $log = AuditLog::query()->where('event', 'action')->latest('id')->first();

        $this->assertSame('import.xlsx', $log->changes['fichier']);
        $this->assertSame(12, $log->changes['lignes']);
        $this->assertSame($actor->id, $log->causer_id);
    }

    public function test_login_logout_and_failed_login_are_journaled_without_password(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'mauvais-mot-de-passe',
        ]);

        $failed = AuditLog::query()->where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($failed);
        $this->assertSame($user->email, $failed->changes['email']);
        $this->assertStringNotContainsString('mauvais-mot-de-passe', json_encode($failed->changes));
        $this->assertNull($failed->causer_id);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $login = AuditLog::query()->where('event', 'login')->latest('id')->first();
        $this->assertNotNull($login);
        $this->assertSame($user->id, $login->causer_id);
        $this->assertSame($user->id, $login->auditable_id);

        $this->post('/logout');

        $logout = AuditLog::query()->where('event', 'logout')->latest('id')->first();
        $this->assertNotNull($logout);
        $this->assertSame($user->id, $logout->causer_id);
    }

    public function test_audit_entry_rolls_back_with_the_business_transaction(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $target = User::factory()->create(['name' => 'Original']);
        $before = AuditLog::query()->count();

        try {
            DB::transaction(function () use ($target): void {
                $target->update(['name' => 'Annulé']);
                throw new RuntimeException('rollback volontaire');
            });
        } catch (RuntimeException) {
            // attendu
        }

        $this->assertSame($before, AuditLog::query()->count());
        $this->assertSame('Original', $target->fresh()->name);
    }
}
