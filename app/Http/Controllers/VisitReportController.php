<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\Visit;
use App\Services\StatementService;
use App\Services\VisitInvoiceService;
use App\Services\VisitReportService;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Relevé des prestations de services d'un destinataire : factures déjà
 * émises à consulter, aperçu imprimable et génération de la facture définitive
 * des seules prestations non facturées (certification SFEC explicite ensuite).
 */
class VisitReportController extends Controller
{
    public function __construct(
        private VisitReportService $reports,
        private StatementService $statements,
    ) {}

    public function index(Request $request): View
    {
        [$filters, $report] = $this->report($request, 'nullable');

        return view('invoices.report.index', [
            'clients' => Client::orderBy('name')->get(['id', 'name', 'type'])->groupBy('type'),
            'start' => $filters['start_date'],
            'end' => $filters['end_date'],
            'report' => $report,
        ]);
    }

    public function print(Request $request): View
    {
        [$filters, $report] = $this->report($request, 'required');

        $invoice = null;
        $excluded = ['count' => 0, 'numbers' => []];
        $invoiceId = $request->integer('invoice');
        if ($invoiceId > 0) {
            $invoice = Invoice::query()
                ->with(['client', 'items', 'payments'])
                ->whereKey($invoiceId)
                ->where('client_id', $report['recipient']->id)
                ->where('document_type', 'periodic')
                ->firstOrFail();

            $report = $this->reports->restrictToInvoice($report, $invoice);
        } else {
            // Même périmètre que la facture à générer : une prestation déjà
            // facturée ne doit pas être réclamée une seconde fois.
            [$report, $excluded] = $this->reports->restrictToUnbilled($report);
        }

        return view('invoices.report.print', [
            'company' => CompanySetting::instance(),
            'start' => Carbon::parse($filters['start_date']),
            'end' => Carbon::parse($filters['end_date']),
            'report' => $report,
            'invoice' => $invoice,
            'excluded' => $excluded,
            'printIp' => $request->ip(),
        ]);
    }

    /**
     * Matérialise les prestations à facturer en une vraie facture périodique
     * numérotée, puis ouvre sa fiche. Les prestations non facturées sans
     * facture individuelle en reçoivent une au passage (même règle que
     * l'assistant historique) ; la certification SFEC reste une étape
     * explicite, proposée depuis la fiche de la facture générée.
     */
    public function generate(Request $request): RedirectResponse
    {
        [$filters, $report] = $this->report($request, 'required');

        $rows = collect($report['groups'])
            ->flatMap(fn (array $company) => collect($company['beneficiaries'])->flatMap(fn (array $beneficiary) => $beneficiary['rows']))
            ->filter(fn (array $row) => $row['billed_by'] === null);

        if ($rows->isEmpty()) {
            return redirect()->route('invoices.report.index', $this->query($filters))
                ->with('error', $this->nothingToBillMessage($report['totals']));
        }

        // Pour un particulier, le document définitif est la facture de visite
        // elle-même : on émet uniquement les factures manquantes, sans créer
        // de facture périodique supplémentaire.
        if ($report['recipient']->type === 'particulier') {
            try {
                $invoices = DB::transaction(function () use ($rows) {
                    $visitInvoices = app(VisitInvoiceService::class);
                    $created = [];

                    foreach ($rows as $row) {
                        $visit = Visit::with(['client', 'agent', 'examLines.service', 'insuranceContract'])
                            ->findOrFail($row['visit_id']);
                        $invoice = $visitInvoices->createFromVisit($visit);
                        $invoice->update(['status' => 'envoyee']);
                        Audit::log('action', $invoice, ['origine' => 'Relevé des prestations']);
                        $created[] = $invoice;
                    }

                    return $created;
                });
            } catch (InvalidArgumentException $e) {
                return redirect()->route('invoices.report.index', $this->query($filters))
                    ->with('error', $e->getMessage());
            }

            if (count($invoices) === 1) {
                return redirect()->route('invoices.show', $invoices[0])
                    ->with('success', 'Facture '.$invoices[0]->number.' générée avec succès. Vérifiez-la, puis certifiez-la SFEC depuis sa fiche.');
            }

            return redirect()->route('invoices.index', ['client_id' => $report['recipient']->id])
                ->with('success', count($invoices).' factures de visite générées. Vérifiez-les, puis certifiez-les SFEC depuis leur fiche.');
        }

        $note = ' Sélection : prestations non facturées';
        if ($report['selected_companies']) {
            $note .= ' — entreprises : '.collect($report['companies'])
                ->only($report['selected_companies'])->pluck('label')->implode(', ');
        }
        if ($report['selected_beneficiaries']) {
            $note .= ' — '.($report['recipient']->type === 'assureur' ? 'assurés' : 'employés');
            $note .= ' : '.collect($report['beneficiaries'])
                ->only($report['selected_beneficiaries'])->pluck('label')->implode(', ');
        }

        try {
            $invoice = DB::transaction(function () use ($report, $filters, $rows, $note) {
                $invoice = $this->statements->createPeriodic(
                    $report['recipient'],
                    $this->visitInvoiceIds($rows),
                    $filters['start_date'],
                    $filters['end_date'],
                    0,
                    ['selection_note' => $note.'.'],
                    'custom'
                );
                $invoice->update(['status' => 'envoyee']);
                Audit::log('action', $invoice, [
                    'origine' => 'Relevé des prestations',
                    'periode' => $filters['start_date'].' → '.$filters['end_date'],
                    'prestations' => $rows->count(),
                ]);

                return $invoice;
            });
        } catch (InvalidArgumentException $e) {
            return redirect()->route('invoices.report.index', $this->query($filters))
                ->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Facture '.$invoice->number.' générée avec succès. Vérifiez-la, puis certifiez-la SFEC depuis sa fiche.');
    }

    /**
     * Message guidant l'utilisateur quand la génération n'a rien à facturer :
     * distingue les prestations certifiées SFEC de celles dont la facture
     * attend encore sa certification (facturées à part ou regroupées).
     *
     * @param  array<string, float|int>  $totals
     */
    private function nothingToBillMessage(array $totals): string
    {
        if (($totals['count'] ?? 0) === 0) {
            return 'Aucune prestation de services ne correspond à ces choix ; élargissez la période ou affichez « Toutes » pour retrouver les prestations déjà facturées.';
        }

        if (($totals['uncertified_count'] ?? 0) > 0) {
            return 'Toutes les prestations affichées sont déjà facturées : '
                .$totals['certified_count'].' certifiée(s) SFEC, '
                .$totals['uncertified_count'].' en attente de certification — certifiez leur facture depuis sa fiche, ou annulez-la pour reprendre ces prestations.';
        }

        return 'Toutes les prestations affichées sont déjà facturées et certifiées SFEC ; rien à générer.';
    }

    /**
     * Factures de visite à regrouper : celles déjà émises, à défaut une
     * nouvelle facture individuelle créée pour la prestation non facturée
     * (même règle que l'assistant historique StatementService::create()).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, int>
     */
    private function visitInvoiceIds(Collection $rows): array
    {
        $visitInvoices = app(VisitInvoiceService::class);
        $ids = [];

        foreach ($rows as $row) {
            if ($row['visit_invoice_id'] !== null) {
                $ids[] = (int) $row['visit_invoice_id'];

                continue;
            }

            $visit = Visit::whereKey($row['visit_id'])->firstOrFail();
            $ids[] = (int) $visitInvoices->createFromVisit($visit)->id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array{0: array<string, mixed>, 1: ?array<string, mixed>}
     */
    private function report(Request $request, string $recipientRule): array
    {
        $request->mergeIfMissing([
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
        ]);

        $filters = $request->validate([
            'recipient_id' => [$recipientRule, 'integer', Rule::exists('clients', 'id')],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'companies' => ['nullable', 'array'],
            'companies.*' => ['integer'],
            'beneficiaries' => ['nullable', 'array'],
            'beneficiaries.*' => ['string', 'max:300'],
            'billing' => ['nullable', Rule::in(['all', 'billed', 'unbilled'])],
            'invoice' => ['nullable', 'integer'],
        ], [], ['start_date' => 'date de début', 'end_date' => 'date de fin', 'recipient_id' => 'destinataire']);

        $report = empty($filters['recipient_id']) ? null : $this->reports->build(
            Client::findOrFail($filters['recipient_id']),
            Carbon::parse($filters['start_date'])->toDateString(),
            Carbon::parse($filters['end_date'])->toDateString(),
            array_map('intval', $filters['companies'] ?? []),
            $filters['beneficiaries'] ?? [],
            $filters['billing'] ?? 'all'
        );

        return [$filters, $report];
    }

    /** @param array<string, mixed> $filters */
    private function query(array $filters): array
    {
        return array_filter([
            'recipient_id' => $filters['recipient_id'] ?? null,
            'start_date' => $filters['start_date'] ?? null,
            'end_date' => $filters['end_date'] ?? null,
            'companies' => $filters['companies'] ?? null,
            'beneficiaries' => $filters['beneficiaries'] ?? null,
            'billing' => $filters['billing'] ?? null,
        ], fn ($value) => $value !== null && $value !== [] && $value !== '');
    }
}
