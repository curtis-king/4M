<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Visit;
use App\Services\FormDraftService;
use App\Services\SfecException;
use App\Services\SfecService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function __construct(private readonly FormDraftService $drafts) {}

    public function index(Request $request)
    {
        $query = Invoice::with(['client', 'agent', 'insuranceContract.insurer']);

        if ($request->boolean('certified')) {
            $query->where('sfec_certified', true);
        }

        if ($request->boolean('statement')) {
            $query->periodic();
        }

        if ($request->boolean('overdue')) {
            $query->overdue();
        }

        if ($request->boolean('controle_alimentaire')) {
            $query->where('invoice_type', 'controle_alimentaire');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                    ->orWhere('voucher_number', 'like', "%{$search}%")
                    ->orWhere('pec_number', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('date_from')) {
            $query->where('date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('date', '<=', $request->date_to);
        }

        $statsQuery = clone $query;
        $totalFacture = (clone $statsQuery)->sum('total');
        $totalEncaisse = (clone $statsQuery)->sum('paid_amount');
        $nbFacturesFiltrees = (clone $statsQuery)->count();
        $totalRestant = $totalFacture - $totalEncaisse;

        $invoices = $query->latest('date')->paginate(15)->appends($request->query());

        return view('invoices.index', compact('invoices', 'totalFacture', 'totalEncaisse', 'totalRestant', 'nbFacturesFiltrees'));
    }

    public function create(Request $request)
    {
        $clients = Client::orderBy('name')->get();
        $services = Service::with('category')->where('is_active', true)->orderBy(ServiceCategory::select('sort_order')->whereColumn('service_categories.id', 'services.category_id'))->orderBy('name')->get();
        $serviceOptions = $this->servicePayload($services);

        $selectedClient = null;
        $prefillItems = [];

        $selectedVisit = null;
        if ($request->filled('visit_id')) {
            $selectedVisit = Visit::with(['client', 'examLines.service'])->find($request->integer('visit_id'));

            if ($selectedVisit) {
                if ($request->filled('client_id') && (int) $request->input('client_id') !== (int) $selectedVisit->client_id) {
                    $selectedVisit = null;
                } elseif ($selectedVisit->status !== 'realisee' || $selectedVisit->isBilled()) {
                    return redirect()->route('visits.show', $selectedVisit)
                        ->with('error', "Cette prestation n'est pas facturable (statut non réalisé ou déjà facturée).");
                } elseif ($selectedVisit->examLines->isEmpty()) {
                    return redirect()->route('visits.show', $selectedVisit)
                        ->with('error', 'Cette prestation ne contient aucune ligne à facturer.');
                } else {
                    $request->merge(['client_id' => $selectedVisit->client_id]);

                    $prefillItems = $selectedVisit->examLines->map(fn ($line) => [
                        'source_visit_id' => $selectedVisit->id,
                        'service_id' => $line->service_id ? (string) $line->service_id : '',
                        'service_search' => $line->description ?: ($line->service?->name ?? ''),
                        'designation_mode' => $line->service_id ? 'service' : 'libre',
                        'description' => $line->description ?: ($line->service?->name ?? ''),
                        'type' => 'analyse',
                        'item_type' => 'service',
                        'quantity' => (float) $line->quantity,
                        'unit_price' => (float) $line->unit_price,
                        'discount_type' => $line->discount_type,
                        'discount_value' => (float) $line->discount_value,
                        'net_amount' => (float) $line->net_amount,
                    ])->values()->all();
                }
            }
        }

        if ($request->filled('client_id')) {
            $selectedClient = Client::with(['insuranceContracts.insurer', 'agents', 'sites'])->find($request->client_id);
        }

        $formKey = 'invoices.create';
        $draftMeta = $this->drafts->metaFor($request->user(), $formKey);

        return view('invoices.create', compact('clients', 'services', 'serviceOptions', 'selectedClient', 'selectedVisit', 'prefillItems', 'formKey', 'draftMeta'));
    }

    public function store(Request $request)
    {
        if ($request->has('items') && is_string($request->input('items'))) {
            $request->merge(['items' => json_decode($request->input('items'), true) ?? []]);
        }

        $request->merge(['invoice_type' => $request->input('invoice_type', 'standard')]);

        $validated = $request->validate([
            'client_id' => 'nullable|exists:clients,id',
            'walk_in_name' => 'required_without:client_id|nullable|string|max:255',
            'agent_id' => 'nullable|exists:agents,id',
            'date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:date',
            'insurance_contract_id' => 'nullable|exists:insurance_contracts,id',
            'recipient_type' => 'required|in:business,individual,government,foreign',
            'invoice_type' => 'required|in:standard,controle_alimentaire',
            'subject' => 'nullable|string|max:255',
            'sample_nature' => 'nullable|string|max:255',
            'company_site' => 'nullable|string|max:255',
            'currency' => 'required|in:XAF,USD',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'discount_type' => 'required|in:aucun,pourcentage,montant',
            'discount_value' => ['required', 'numeric', 'min:0', $this->percentDiscountRule()],
            'payment_status' => 'required|in:a_credit,acompte,payee',
            'notes' => 'nullable|string',
            'pec_number' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.designation_mode' => 'nullable|in:service,libre',
            'items.*.service_id' => 'nullable|required_if:items.*.designation_mode,service|exists:services,id',
            'items.*.item_type' => 'nullable|in:service,produit',
            'items.*.description' => 'required|string',
            'items.*.type' => 'required|in:analyse,consultation,prelevement,frais',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_type' => 'required|in:aucun,pourcentage,montant',
            'items.*.discount_value' => ['required', 'numeric', 'min:0', $this->percentDiscountRule()],
            'items.*.source_visit_id' => 'nullable|integer|exists:visites,id',
        ]);

        $items = $validated['items'];
        unset($validated['items']);

        if (empty($validated['client_id'])) {
            $validated['client_id'] = null;
            $validated['agent_id'] = null;
            $validated['insurance_contract_id'] = null;
        } else {
            $validated['walk_in_name'] = null;
        }

        $this->assertVisitsBillable($items, $validated['client_id'] ? (int) $validated['client_id'] : null);

        $validated['created_by'] = auth()->id();

        $invoice = Invoice::create($validated);

        foreach ($items as $item) {
            $designationMode = $item['designation_mode'] ?? null;
            $item['item_type'] = $designationMode === 'libre'
                ? (($item['item_type'] ?? null) === 'produit' ? 'produit' : 'service')
                : ($item['service_id'] ? 'service' : 'produit');
            unset($item['designation_mode']);
            if ($designationMode === 'libre') {
                $item['service_id'] = null;
            }
            $item['service_id'] = $item['service_id'] ?: null;
            $invoice->items()->create($item);
        }

        $invoice->recalculate();

        $this->drafts->deleteFor($request->user(), 'invoices.create');

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Facture créée avec succès.')
            ->with('draft_cleared', 'invoices.create');
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['client', 'agent', 'insuranceContract.insurer', 'items.service.category', 'items.sourceVisit.examLines.service', 'payments', 'creator', 'visit.agents', 'visit.agent', 'visit.client', 'periodicInclusion.periodicInvoice.client']);
        $payments = $invoice->payments()->latest('payment_date')->get();

        return view('invoices.show', compact('invoice', 'payments'));
    }

    public function edit(Invoice $invoice)
    {
        if ($invoice->status !== 'brouillon') {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Seules les factures en brouillon peuvent être modifiées.');
        }

        if ($invoice->is_statement) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Les factures mensuelles ne sont pas modifiables manuellement. Supprimez-la puis régénérez si nécessaire.');
        }

        if ($invoice->isIncludedInActivePeriodic()) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Cette facture de visite est incluse dans une facture périodique active. Annulez la facture périodique avant de la modifier.');
        }

        $clients = Client::orderBy('name')->get();
        $services = Service::with('category')->where('is_active', true)->orderBy(ServiceCategory::select('sort_order')->whereColumn('service_categories.id', 'services.category_id'))->orderBy('name')->get();
        $serviceOptions = $this->servicePayload($services);
        $selectedClient = $invoice->client?->load(['insuranceContracts.insurer', 'agents', 'sites']);

        $formKey = 'invoices.edit.'.$invoice->id;
        $draftMeta = $this->drafts->metaFor(request()->user(), $formKey);

        return view('invoices.edit', compact('invoice', 'clients', 'services', 'serviceOptions', 'selectedClient', 'formKey', 'draftMeta'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        if ($invoice->status !== 'brouillon') {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Seules les factures en brouillon peuvent être modifiées.');
        }

        if ($invoice->is_statement) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Les factures mensuelles ne sont pas modifiables manuellement.');
        }

        if ($invoice->isIncludedInActivePeriodic()) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Cette facture de visite est incluse dans une facture périodique active. Annulez la facture périodique avant de la modifier.');
        }

        if ($request->has('items') && is_string($request->input('items'))) {
            $request->merge(['items' => json_decode($request->input('items'), true) ?? []]);
        }

        $request->merge(['invoice_type' => $request->input('invoice_type', 'standard')]);

        $validated = $request->validate([
            'client_id' => 'nullable|exists:clients,id',
            'walk_in_name' => 'required_without:client_id|nullable|string|max:255',
            'agent_id' => 'nullable|exists:agents,id',
            'date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:date',
            'insurance_contract_id' => 'nullable|exists:insurance_contracts,id',
            'recipient_type' => 'required|in:business,individual,government,foreign',
            'invoice_type' => 'required|in:standard,controle_alimentaire',
            'subject' => 'nullable|string|max:255',
            'sample_nature' => 'nullable|string|max:255',
            'company_site' => 'nullable|string|max:255',
            'currency' => 'required|in:XAF,USD',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'discount_type' => 'required|in:aucun,pourcentage,montant',
            'discount_value' => ['required', 'numeric', 'min:0', $this->percentDiscountRule()],
            'payment_status' => 'required|in:a_credit,acompte,payee',
            'notes' => 'nullable|string',
            'pec_number' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.designation_mode' => 'nullable|in:service,libre',
            'items.*.service_id' => 'nullable|required_if:items.*.designation_mode,service|exists:services,id',
            'items.*.item_type' => 'nullable|in:service,produit',
            'items.*.description' => 'required|string',
            'items.*.type' => 'required|in:analyse,consultation,prelevement,frais',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_type' => 'required|in:aucun,pourcentage,montant',
            'items.*.discount_value' => ['required', 'numeric', 'min:0', $this->percentDiscountRule()],
            'items.*.source_visit_id' => 'nullable|integer|exists:visites,id',
        ]);

        $items = $validated['items'];
        unset($validated['items']);

        if (empty($validated['client_id'])) {
            $validated['client_id'] = null;
            $validated['agent_id'] = null;
            $validated['insurance_contract_id'] = null;
        } else {
            $validated['walk_in_name'] = null;
        }

        $this->assertVisitsBillable($items, $validated['client_id'] ? (int) $validated['client_id'] : null, $invoice->id);

        $invoice->update($validated);

        $invoice->items()->delete();
        foreach ($items as $item) {
            $designationMode = $item['designation_mode'] ?? null;
            $item['item_type'] = $designationMode === 'libre'
                ? (($item['item_type'] ?? null) === 'produit' ? 'produit' : 'service')
                : ($item['service_id'] ? 'service' : 'produit');
            unset($item['designation_mode']);
            if ($designationMode === 'libre') {
                $item['service_id'] = null;
            }
            $item['service_id'] = $item['service_id'] ?: null;
            $invoice->items()->create($item);
        }

        $invoice->recalculate();

        $this->drafts->deleteFor($request->user(), 'invoices.edit.'.$invoice->id);

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Facture mise à jour.')
            ->with('draft_cleared', 'invoices.edit.'.$invoice->id);
    }

    public function destroy(Invoice $invoice)
    {
        if ($invoice->sfec_certified) {
            return redirect()->route('invoices.index')->with('error', 'Une facture certifiée SFEC ne peut pas être supprimée.');
        }

        if (! in_array($invoice->status, ['brouillon', 'annulee'])) {
            return redirect()->route('invoices.index')->with('error', 'Facture non supprimable.');
        }

        if ($invoice->isIncludedInActivePeriodic()) {
            return redirect()->route('invoices.show', $invoice)->with('error', "Cette facture de visite est incluse dans une facture périodique active. Annulez d'abord la facture périodique.");
        }

        $invoice->delete();

        return redirect()->route('invoices.index')->with('success', 'Facture supprimée.');
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        $request->validate([
            'status' => 'nullable|in:brouillon,envoyee,payee,partiel,annulee',
            'payment_status' => 'nullable|in:a_credit,acompte,payee',
        ]);

        if (! $request->filled('status') && ! $request->filled('payment_status')) {
            return back()->with('error', 'Aucun statut à mettre à jour.');
        }

        $updates = [];

        if ($request->filled('status')) {
            if ($invoice->sfec_certified && $request->status !== $invoice->status) {
                return back()->with('error', 'Une facture certifiée SFEC ne peut plus changer de statut.');
            }

            $allowed = match ($invoice->status) {
                'brouillon' => ['brouillon', 'envoyee', 'annulee'],
                'envoyee' => ['brouillon', 'envoyee', 'payee', 'partiel', 'annulee'],
                'partiel' => ['envoyee', 'partiel', 'payee', 'annulee'],
                'payee' => ['payee', 'annulee'],
                'annulee' => ['annulee', 'brouillon'],
                default => [],
            };

            if (! in_array($request->status, $allowed, true)) {
                return back()->with('error', 'Transition de statut non autorisée.');
            }

            // Une facture périodique annulée a libéré ses visites : la rétablir
            // après leur refacturation les compterait deux fois.
            if ($invoice->status === 'annulee' && $request->status !== 'annulee'
                && $invoice->includedVisitInvoices()->whereHas('periodicInclusion')->exists()) {
                return back()->with('error', 'Impossible de rétablir cette facture : certaines de ses visites ont été reprises dans une autre facture périodique.');
            }

            $updates['status'] = $request->status;
        }

        if ($request->filled('payment_status')) {
            $updates['payment_status'] = $request->payment_status;
        }

        $invoice->update($updates);

        return back()->with('success', 'Statut mis à jour.');
    }

    public function print(Request $request, Invoice $invoice)
    {
        $invoice->load(['client', 'agent', 'insuranceContract.insurer', 'items.service.category', 'items.sourceVisit.examLines.service', 'payments', 'creator']);
        $company = CompanySetting::instance();

        return view('invoices.print', [
            'invoice' => $invoice,
            'company' => $company,
            'printIp' => $request->ip(),
        ]);
    }

    public function certify(Request $request, Invoice $invoice, SfecService $sfec)
    {
        if ($invoice->sfec_certified) {
            return back()->with('error', 'Facture déjà certifiée SFEC.');
        }

        if ($invoice->status === 'brouillon') {
            return back()->with('error', 'Envoyez d\'abord la facture avant de la certifier.');
        }

        // Le montant dû transmis à SFEC est le net à payer de la facture
        // (total), jamais le reste après règlements.
        $invoice->load(['client', 'items', 'payments']);

        try {
            $data = $sfec->certify($invoice);
        } catch (SfecException $e) {
            return back()->with('error', $e->getMessage());
        }

        $qrCode = $data['qr_code'] ?? null;
        if ($qrCode && str_starts_with($qrCode, 'data:')) {
            $qrCode = substr($qrCode, strpos($qrCode, ',') + 1);
        }

        $invoice->update([
            'sfec_certified' => true,
            'sfec_certification_number' => $data['certification_number'] ?? null,
            'sfec_certification_date' => $data['certification_date'] ?? now(),
            'sfec_signature' => $data['signature'] ?? null,
            'sfec_short_signature' => $data['short_signature'] ?? null,
            'sfec_qr_code' => $qrCode,
            'sfec_identifier' => $data['identifier'] ?? null,
        ]);

        return back()->with('success', 'Facture certifiée SFEC avec succès.');
    }

    public function apiClientData(Request $request, Client $client)
    {
        $client->load(['insuranceContracts.insurer', 'agents', 'sites']);

        return response()->json([
            'client' => $client,
            'active_contract' => $client->activeContract(),
        ]);
    }

    /**
     * Vérifie que les prestations liées aux lignes sont bien facturables :
     * même client, réalisées, non déjà facturées (ou déjà liées à cette facture en édition).
     */
    protected function assertVisitsBillable(array $items, ?int $clientId, ?int $ignoreInvoiceId = null): void
    {
        $visitIds = collect($items)
            ->pluck('source_visit_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($visitIds->isEmpty()) {
            return;
        }

        if (! $clientId) {
            throw ValidationException::withMessages([
                'items' => 'Une facture sans client ne peut pas être liée à une prestation.',
            ]);
        }

        $query = Visit::whereIn('id', $visitIds)
            ->where('client_id', $clientId)
            ->where('status', 'realisee');

        if ($ignoreInvoiceId) {
            $query->where(function ($q) use ($ignoreInvoiceId) {
                $q->whereDoesntHave('billingItems')
                    ->orWhereHas('billingItems', fn ($q2) => $q2->where('invoice_id', $ignoreInvoiceId));
            });
        } else {
            $query->whereDoesntHave('billingItems');
        }

        if ($query->count() !== $visitIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Une ou plusieurs prestations liées ne sont plus facturables (client différent, non réalisées ou déjà facturées).',
            ]);
        }
    }

    /**
     * Empêche une remise en pourcentage supérieure à 100 % (global ou par ligne).
     */
    protected function percentDiscountRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $typePath = str_starts_with($attribute, 'items.')
                ? str_replace('discount_value', 'discount_type', $attribute)
                : 'discount_type';

            if (request()->input($typePath) === 'pourcentage' && (float) $value > 100) {
                $fail('La remise en pourcentage ne peut pas dépasser 100 %.');
            }
        };
    }

    protected function servicePayload($services): array
    {
        return $services->map(fn ($s) => [
            'id' => (string) $s->id,
            'name' => $s->name,
            'code' => $s->code,
            'price' => (float) $s->price,
            'category_id' => $s->category_id,
            'category_name' => $s->category?->name ?? 'Autres prestations',
            'is_alimentaire' => (bool) $s->is_alimentaire,
        ])->all();
    }
}
