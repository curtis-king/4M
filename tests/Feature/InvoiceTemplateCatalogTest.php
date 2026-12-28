<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Support\InvoiceTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Socle des modèles de factures (doc/modeles-factures-configurables.md, lot 1). */
class InvoiceTemplateCatalogTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function originals(): array
    {
        return [
            'assureur' => ['assureur', 'FACTURE DE VENTE', 'NET À PAYER'],
            'entreprise' => ['entreprise', 'FACTURE ENTREPRISE', 'NET À PAYER'],
            'patient' => ['patient', 'FACTURE PATIENT', 'TOTAL TTC'],
            'simple' => ['simple', 'FACTURE', 'TOTAL TTC'],
            'releve' => ['releve', 'RELEVÉ DES PRESTATIONS', 'TOTAL DÉJÀ FACTURÉ'],
        ];
    }

    #[DataProvider('originals')]
    public function test_original_template_of_each_type(string $type, string $title, string $due): void
    {
        $template = InvoiceTemplate::for($type);

        $this->assertSame($title, $template->label('title'));
        $this->assertSame($due, $template->label('total_due'));
        $this->assertSame(['meta', 'parties', 'object', 'items', 'totals', 'sfec', 'footer'], array_column($template->blocks(), 'type'));
        $this->assertFalse($template->has('ticket'));

        foreach (array_keys(InvoiceTemplate::elementsFor($type)) as $element) {
            $this->assertTrue($template->shows($element));
        }
    }

    public function test_every_type_is_covered(): void
    {
        $this->assertSame(array_keys(InvoiceTemplate::TYPES), array_keys(self::originals()));
    }

    public function test_saved_setting_applies_to_its_type_and_keeps_only_differences(): void
    {
        $template = InvoiceTemplate::make('assureur', [
            'labels' => ['title' => ' NOTE ', 'date' => 'Date', 'col_total' => 'Autre famille', 'inconnu' => 'x'],
            'hidden' => ['print_ip', 'col_discount', 'items'],
            'blocks' => [['type' => 'ticket'], ...InvoiceTemplate::make('assureur', null)->blocks()],
        ]);
        $this->assertSame(['title' => 'NOTE'], $template->toArray()['labels']);
        $this->assertSame(['print_ip'], $template->toArray()['hidden']);

        CompanySetting::instance()->update(['invoice_templates' => ['assureur' => $template->toArray()]]);

        $this->assertSame('NOTE', InvoiceTemplate::for('assureur')->label('title'));
        $this->assertSame('ticket', InvoiceTemplate::for('assureur')->blocks()[0]['type']);
        $this->assertFalse(InvoiceTemplate::for('assureur')->shows('print_ip'));
        $this->assertSame('FACTURE ENTREPRISE', InvoiceTemplate::for('entreprise')->label('title'));
    }

    public function test_label_falls_back_to_the_text_of_the_view_then_to_the_original(): void
    {
        $this->assertSame('Objet / prestation :', InvoiceTemplate::for('assureur')->label('object', 'Objet / prestation :'));
        $this->assertSame('RÉGLÉ', InvoiceTemplate::make('assureur', ['labels' => ['object' => 'RÉGLÉ']])->label('object', 'Objet / prestation :'));
    }

    public function test_damaged_setting_never_removes_a_mandatory_block(): void
    {
        foreach (['texte', 12, ['blocks' => 'x', 'labels' => 'x', 'hidden' => 'x'], ['labels' => ['title' => ['x']], 'hidden' => [['x']]]] as $damaged) {
            $this->assertSame(InvoiceTemplate::make('assureur', null)->toArray(), InvoiceTemplate::make('assureur', $damaged)->toArray());
        }

        $template = InvoiceTemplate::make('patient', ['blocks' => ['x', ['type' => 'inconnu'], ['type' => 'ticket'], ['type' => 'totals'], ['type' => 'totals'], ['type' => 'text', 'title' => ['x'], 'align' => 'x']]]);
        $this->assertSame(['totals', 'text', 'meta', 'parties', 'items', 'sfec'], array_column($template->blocks(), 'type'));
        $this->assertSame(['type' => 'text', 'title' => '', 'body' => '', 'align' => 'left', 'boxed' => false], $template->blocks()[1]);
    }

    public function test_type_of_an_invoice(): void
    {
        $invoice = fn (array $attributes, string $client = 'entreprise') => (new Invoice($attributes))
            ->setRelation('client', new Client(['type' => $client]));

        $this->assertSame('assureur', InvoiceTemplate::typeFor($invoice(['is_statement' => true], 'assureur')));
        $this->assertSame('entreprise', InvoiceTemplate::typeFor($invoice(['is_statement' => true])));
        $this->assertSame('patient', InvoiceTemplate::typeFor($invoice(['document_type' => 'visit'], 'particulier')));
        $this->assertSame('simple', InvoiceTemplate::typeFor($invoice(['invoice_type' => 'controle_alimentaire'])));
        $this->assertSame('simple', InvoiceTemplate::typeFor($invoice([])));
    }
}
