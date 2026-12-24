<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Insurer;
use App\Models\Invoice;
use App\Models\Visit;
use App\Services\StatementService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StatementController extends Controller
{
    public function __construct(private StatementService $service) {}

    /**
     * Écran « À facturer » : ce qui reste à facturer aux assureurs et aux
     * entreprises sur la période, avec un accès direct à l'assistant prérempli.
     */
    public function toBill(Request $request)
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $month = Carbon::createFromFormat('Y-m-d', ($validated['month'] ?? now()->format('Y-m')).'-01')->startOfDay();
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $pending = $this->service->pendingRecipients($start, $end);

        $unbilledVisits = Visit::where('status', 'realisee')
            ->whereBetween('visit_date', [$start, $end])
            ->whereDoesntHave('visitInvoice')
            ->whereDoesntHave('billingItems')
            ->count();

        return view('invoices.to-bill', [
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'insurers' => $pending['insurers'],
            'companies' => $pending['companies'],
            'unbilledVisits' => $unbilledVisits,
        ]);
    }

    public function create(Request $request)
    {
        $clients = Client::orderBy('name')->get(['id', 'name', 'type', 'discount_rate', 'recipient_type']);
        $insurers = Insurer::orderBy('name')->get(['id', 'name', 'discount_rate']);
        $insurerDiscounts = $insurers->pluck('discount_rate', 'id')->map(fn ($d) => (float) $d);
        $recipientDiscounts = $clients->pluck('discount_rate', 'id')->map(fn ($d) => (float) $d);

        $selectedRecipientId = null;
        if ($request->filled('recipient_id')) {
            $selectedRecipientId = $request->integer('recipient_id');
        } elseif ($request->filled('insurer_id')) {
            $selectedRecipientId = $request->integer('insurer_id');
        }

        $selectedMonth = $request->filled('month')
            ? (string) $request->input('month')
            : now()->format('Y-m');

        $selectedStart = $request->filled('start_date')
            ? (string) $request->input('start_date')
            : Carbon::parse($selectedMonth.'-01')->startOfMonth()->toDateString();
        $selectedEnd = $request->filled('end_date')
            ? (string) $request->input('end_date')
            : Carbon::parse($selectedMonth.'-01')->endOfMonth()->toDateString();

        $selectedVisitId = null;
        $selectedVisitInvoiceId = null;
        if ($request->filled('visit_id')) {
            $visit = Visit::with([
                'insuranceContract.insurer',
                'visitInvoice.periodicInclusion.periodicInvoice',
                'statementItems',
            ])->find($request->integer('visit_id'));

            if (! $visit) {
                return redirect()->route('visits.index')
                    ->with('error', 'Prestation introuvable.');
            }

            if ($visit->status !== 'realisee') {
                return redirect()->route('visits.show', $visit)
                    ->with('error', "Cette prestation n'est pas facturable (statut non réalisé).");
            }

            $visitInvoice = $visit->visitInvoice;
            if ($visitInvoice?->periodicInclusion?->periodicInvoice
                && $visitInvoice->periodicInclusion->periodicInvoice->status !== 'annulee') {
                return redirect()->route('visits.show', $visit)
                    ->with('error', 'Cette facture de visite est déjà incluse dans une facture périodique active.');
            }

            if (! $visitInvoice && $visit->billingItems()->exists()) {
                return redirect()->route('visits.show', $visit)
                    ->with('error', 'Cette prestation est déjà facturée dans un document historique.');
            }

            $selectedRecipientId = $visit->insuranceContract?->insurer_id ?? $visit->client_id;
            $selectedMonth = $visit->visit_date->format('Y-m');
            $selectedStart = $visit->visit_date->copy()->startOfMonth()->toDateString();
            $selectedEnd = $visit->visit_date->copy()->endOfMonth()->toDateString();
            $selectedVisitId = (int) $visit->id;
            $selectedVisitInvoiceId = $visitInvoice?->id;
        }

        if ($request->filled('start_date')) {
            $selectedStart = (string) $request->input('start_date');
        }
        if ($request->filled('end_date')) {
            $selectedEnd = (string) $request->input('end_date');
        }

        $selectedVisitInvoiceIds = collect((array) $request->input('visit_invoice_ids', []))
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $entrepriseSites = Client::with('sites')->where('type', 'entreprise')->has('sites')->orderBy('name')->get(['id', 'name']);

        // Factures créées à l'instant par une génération séparée.
        $generatedInvoices = Invoice::with('periodicItems.visitInvoice.client', 'items')
            ->whereKey((array) session('generated_invoice_ids', []))
            ->orderBy('id')
            ->get();

        return view('invoices.statement-create', compact(
            'generatedInvoices',
            'clients',
            'insurers',
            'insurerDiscounts',
            'recipientDiscounts',
            'entrepriseSites',
            'selectedRecipientId',
            'selectedMonth',
            'selectedStart',
            'selectedEnd',
            'selectedVisitId',
            'selectedVisitInvoiceId',
            'selectedVisitInvoiceIds'
        ));
    }

    public function options(Request $request)
    {
        $validated = $request->validate([
            'recipient_id' => 'required_without:insurer_id|nullable|exists:clients,id',
            'insurer_id' => 'required_without:recipient_id|nullable|exists:clients,id',
            'company_id' => 'nullable|string',
            'month' => 'nullable|date_format:Y-m',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        if (! empty($validated['recipient_id'])) {
            $recipient = Client::findOrFail($validated['recipient_id']);

            if (! empty($validated['start_date']) && ! empty($validated['end_date'])) {
                $start = $validated['start_date'];
                $end = $validated['end_date'];
            } else {
                $month = $validated['month'] ?? now()->format('Y-m');
                $start = Carbon::parse($month.'-01')->startOfMonth()->toDateString();
                $end = Carbon::parse($month.'-01')->endOfMonth()->toDateString();
            }

            return response()->json($this->service->periodicOptions($recipient, $start, $end));
        }

        $insurer = Insurer::findOrFail($validated['insurer_id']);

        $companyId = $validated['company_id'] ?? null;
        if ($companyId !== null && $companyId !== 'all') {
            if (! is_numeric($companyId) || ! Client::whereKey((int) $companyId)->exists()) {
                return response()->json(['message' => 'Société invalide.'], 422);
            }
            $companyId = (int) $companyId;
        }

        return response()->json(
            $this->service->options($insurer, $companyId, $validated['month'] ?? null)
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'recipient_id' => 'required_without:insurer_id|nullable|exists:clients,id',
            'insurer_id' => 'required_without:recipient_id|nullable|exists:clients,id',
            'start_date' => 'required_with:recipient_id|nullable|date',
            'end_date' => 'required_with:recipient_id|nullable|date|after_or_equal:start_date',
            'month' => 'required_without:start_date|nullable|date_format:Y-m',
            'visit_ids' => 'required_without:visit_invoice_ids|nullable|array|min:1',
            'visit_ids.*' => 'integer',
            'visit_invoice_ids' => 'required_without:visit_ids|nullable|array|min:1',
            'visit_invoice_ids.*' => 'integer',
            'discount_value' => 'nullable|numeric|min:0',
            'period_type' => 'nullable|string|max:20',
            'group_by' => 'nullable|in:none,company,beneficiary',
            'subject' => 'nullable|string|max:255',
            'sample_nature' => 'nullable|string|max:255',
            'company_site' => 'nullable|string|max:255',
            'preauthorization_code' => 'nullable|string|max:255',
            'preauthorization_total' => 'nullable|numeric|min:0',
        ]);

        $discountValue = (float) ($validated['discount_value'] ?? 0);

        $mission = [
            'subject' => $validated['subject'] ?? null,
            'sample_nature' => $validated['sample_nature'] ?? null,
            'company_site' => $validated['company_site'] ?? null,
            'preauthorization_code' => $validated['preauthorization_code'] ?? null,
            'preauthorization_total' => $validated['preauthorization_total'] ?? null,
        ];

        try {
            if (! empty($validated['recipient_id'])) {
                $recipient = Client::findOrFail($validated['recipient_id']);
                $invoices = $this->service->createPeriodicBatch(
                    $recipient,
                    $validated['visit_invoice_ids'] ?? [],
                    $validated['start_date'],
                    $validated['end_date'],
                    $discountValue,
                    $mission,
                    $validated['period_type'] ?? null,
                    $validated['group_by'] ?? 'none'
                );
            } else {
                $insurer = Insurer::findOrFail($validated['insurer_id']);
                $invoices = [$this->service->create(
                    $insurer,
                    $validated['visit_ids'] ?? [],
                    $validated['month'] ?? null,
                    $discountValue,
                    $mission
                )];
            }
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if (count($invoices) > 1) {
            return redirect()
                ->route('invoices.statement.create', [
                    'recipient_id' => $validated['recipient_id'],
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                ])
                ->with('success', count($invoices).' factures périodiques générées avec succès.')
                ->with('generated_invoice_ids', array_map(fn (Invoice $invoice) => $invoice->id, $invoices));
        }

        return redirect()
            ->route('invoices.show', $invoices[0])
            ->with('success', 'Facture périodique générée avec succès.');
    }
}
