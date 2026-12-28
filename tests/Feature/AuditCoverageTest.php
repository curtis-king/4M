<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\CompanySetting;
use App\Models\Concerns\Auditable;
use App\Models\Devis;
use App\Models\DevisItem;
use App\Models\FormDraft;
use App\Models\InsuranceContract;
use App\Models\Insurer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePeriodItem;
use App\Models\Payment;
use App\Models\Reagent;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitExam;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_business_models_are_audited_and_form_draft_is_excluded(): void
    {
        $audited = [
            Agent::class,
            Client::class,
            ClientSite::class,
            CompanySetting::class,
            Devis::class,
            DevisItem::class,
            InsuranceContract::class,
            Invoice::class,
            InvoiceItem::class,
            InvoicePeriodItem::class,
            Payment::class,
            Reagent::class,
            Service::class,
            ServiceCategory::class,
            User::class,
            Visit::class,
            VisitExam::class,
        ];

        foreach ($audited as $model) {
            $this->assertContains(Auditable::class, class_uses_recursive($model), $model);
        }

        $this->assertNotContains(Auditable::class, class_uses_recursive(FormDraft::class));
    }

    public function test_catalogue_changes_are_journaled_with_labels_and_values(): void
    {
        $actor = User::factory()->create(['name' => 'Amina']);
        $this->actingAs($actor);

        $category = ServiceCategory::create(['name' => 'Biochimie', 'sort_order' => 1]);
        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Glycémie',
            'price' => 2500,
            'is_active' => true,
        ]);

        $created = AuditLog::query()->where('auditable_type', Service::class)->where('event', 'created')->latest('id')->first();
        $this->assertNotNull($created);
        $this->assertSame('Examen Glycémie', $created->auditable_label);
        $this->assertSame(2500.0, (float) $created->changes['price']['new']);
        $this->assertSame('Amina', $created->causer_name);

        $service->update(['price' => 3000, 'name' => 'Glycémie à jeun']);
        $updated = AuditLog::query()->where('auditable_type', Service::class)->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($updated);
        $this->assertSame(2500.0, (float) $updated->changes['price']['old']);
        $this->assertSame(3000.0, (float) $updated->changes['price']['new']);
        $this->assertSame('Glycémie', $updated->changes['name']['old']);
        $this->assertSame('Glycémie à jeun', $updated->changes['name']['new']);

        $service->delete();
        $deleted = AuditLog::query()->where('auditable_type', Service::class)->where('event', 'deleted')->latest('id')->first();
        $this->assertNotNull($deleted);
        $this->assertSame('Glycémie à jeun', $deleted->changes['name']['old']);
    }

    public function test_company_setting_secrets_never_enter_the_journal(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $settings = CompanySetting::create([
            'name' => 'Centre test',
            'niu' => 'M123456789012345',
            'address' => 'Pointe-Noire',
            'phone' => '+242 06 000 00 00',
            'email' => 'centre@example.com',
            'nif' => '1234567890',
            'rc' => 'RC-TEST',
            'sfec_api_key' => 'cle-secrete-production',
            'sfec_api_key_sandbox' => 'cle-secrete-sandbox',
        ]);

        $settings->update([
            'sfec_api_key' => 'nouvelle-cle-secrete',
            'phone' => '+242 06 111 11 11',
        ]);

        $entries = AuditLog::query()->where('auditable_type', CompanySetting::class)->get();

        $this->assertCount(2, $entries);
        $encoded = json_encode($entries->pluck('changes')->all(), JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('cle-secrete-production', $encoded);
        $this->assertStringNotContainsString('cle-secrete-sandbox', $encoded);
        $this->assertStringNotContainsString('nouvelle-cle-secrete', $encoded);
        $this->assertStringContainsString(AuditLogger::MASK, $encoded);

        $updated = $entries->firstWhere('event', 'updated');
        $this->assertSame(AuditLogger::MASK, $updated->changes['sfec_api_key']['old']);
        $this->assertSame(AuditLogger::MASK, $updated->changes['sfec_api_key']['new']);
        $this->assertSame('+242 06 111 11 11', $updated->changes['phone']['new']);
    }

    public function test_insurer_changes_are_journaled_under_insurer_type(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $insurer = Insurer::create([
            'name' => 'Assureur test',
            'type' => 'assureur',
            'recipient_type' => 'business',
        ]);

        $log = AuditLog::query()
            ->where('auditable_type', Insurer::class)
            ->where('auditable_id', $insurer->id)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('Assureur Assureur test', $log->auditable_label);
    }
}
