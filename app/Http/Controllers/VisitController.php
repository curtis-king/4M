<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Insurer;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Visit;
use App\Services\FormDraftService;
use App\Services\PaymentRecorder;
use App\Services\VisitInvoiceService;
use App\Support\Ui;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class VisitController extends Controller
{
    public function __construct(private readonly FormDraftService $drafts) {}

    public function index(Request $request)
    {
        $query = Visit::with([
            'client',
            'agent',
            'agents',
            'insuranceContract.insurer',
            'statementItems.invoice',
            'visitInvoice.periodicInclusion.periodicInvoice',
        ])
            ->withCount('examLines');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('billing')) {
            if ($request->billing === 'a_facturer') {
                $query->where('status', 'realisee')
                    ->whereDoesntHave('visitInvoice')
                    ->whereDoesntHave('billingItems');
            } elseif ($request->billing === 'facturee') {
                $query->where(function ($q) {
                    $q->whereHas('visitInvoice')->orWhereHas('billingItems');
                });
            }
        }

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $query->where(function ($q) use ($search) {
                $q->where('objet', 'like', $search)
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', $search))
                    ->orWhereHas('agent', fn ($aq) => $aq->where('name', 'like', $search))
                    ->orWhereHas('agents', fn ($aq) => $aq->where('name', 'like', $search));
            });
        }

        if ($request->filled('date_from')) {
            $query->where('visit_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('visit_date', '<=', $request->date_to);
        }

        $visits = $query->latest('visit_date')->paginate(15);

        return view('visits.index', compact('visits'));
    }

    public function create(Request $request)
    {
        $clients = Client::whereIn('type', ['entreprise', 'particulier'])->orderBy('name')->get();
        $services = Service::with('category')->where('is_active', true)->orderBy(ServiceCategory::select('sort_order')->whereColumn('service_categories.id', 'services.category_id'))->orderBy('name')->get();
        $serviceOptions = $this->servicePayload($services);
        $insurers = Insurer::orderBy('name')->get(['id', 'name']);

        $formKey = 'visits.create';
        $draftMeta = $this->drafts->metaFor($request->user(), $formKey);

        return view('visits.create', compact('clients', 'services', 'serviceOptions', 'insurers', 'formKey', 'draftMeta'));
    }

    public function groupedCreate(Request $request)
    {
        $clients = Client::where('type', 'entreprise')->orderBy('name')->get();
        $services = Service::with('category')->where('is_active', true)->orderBy(ServiceCategory::select('sort_order')->whereColumn('service_categories.id', 'services.category_id'))->orderBy('name')->get();
        $serviceOptions = $this->servicePayload($services);
        $insurers = Insurer::orderBy('name')->get(['id', 'name']);

        $formKey = 'visits.grouped.create';
        $draftMeta = $this->drafts->metaFor($request->user(), $formKey);

        return view('visits.grouped-create', compact('clients', 'serviceOptions', 'insurers', 'formKey', 'draftMeta'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateVisit($request);
        $checkout = $this->validateCheckout($request, $validated);

        $this->normalizeDiscount($validated);
        $validated['patient_paid'] = (float) ($validated['patient_paid'] ?? 0);

        $examItems = $validated['exam_items'] ?? [];
        unset($validated['exam_items']);

        if (! empty($validated['insurance_contract_id'])) {
            $clientId = $validated['client_id'];
            $contract = InsuranceContract::find($validated['insurance_contract_id']);

            if (! $contract || $contract->client_id != $clientId || $contract->insurer_id == $clientId) {
                return back()->withErrors(['insurance_contract_id' => 'Ce contrat d\'assurance ne correspond pas au client sélectionné.'])->withInput();
            }
        }

        $agentIds = $validated['agent_ids'] ?? [];
        if ($agentIds && ! $this->agentsBelongToClient($agentIds, $validated['client_id'])) {
            return back()->withErrors(['agent_ids' => 'Certains employés sélectionnés ne font pas partie de cette société.'])->withInput();
        }
        $this->normalizeAgents($validated, $agentIds);

        $visit = Visit::create($validated);

        $this->syncAgents($visit, $agentIds);

        $this->syncExamLines($visit, $examItems);

        $visit->recalculate();

        $this->drafts->deleteFor($request->user(), 'visits.create');
        session()->flash('draft_cleared', 'visits.create');

        if ($checkout === null) {
            return redirect()->route('visits.show', $visit)->with('success', 'Visite enregistrée.');
        }

        return $this->checkout($visit, $checkout);
    }

    /**
     * Options « Enregistrer et encaisser » du formulaire de visite.
     * Retourne null si l'utilisateur a choisi « Enregistrer sans encaisser ».
     * Le mode « plus_tard » valide la prestation et émet sa facture sans
     * encaissement : le ticket modérateur reste suivi comme impayé sur la
     * facture assureur jusqu'à un règlement ultérieur.
     *
     * @return array{amount: float, method: string, print: bool, deferred: bool}|null
     */
    protected function validateCheckout(Request $request, array $visit): ?array
    {
        if ($request->input('after_save') !== 'encaisser') {
            return null;
        }

        if (! $request->user()?->can('create invoice')) {
            throw ValidationException::withMessages([
                'after_save' => 'Vous n\'avez pas le droit de facturer : enregistrez la visite sans encaisser.',
            ]);
        }

        if (($visit['status'] ?? null) !== 'realisee') {
            throw ValidationException::withMessages([
                'after_save' => 'Seule une visite réalisée peut être facturée et encaissée.',
            ]);
        }

        $data = $request->validate([
            'payment_timing' => ['nullable', Rule::in(['maintenant', 'plus_tard'])],
        ]);

        $deferred = ($data['payment_timing'] ?? 'maintenant') === 'plus_tard';

        $amount = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim((string) $request->input('payment_amount', '0')));
        $request->merge(['payment_amount' => $amount === '' ? '0' : str_replace(',', '.', $amount)]);

        $data = $request->validate([
            'payment_amount' => 'required|numeric|min:0',
            'payment_method' => 'required_unless:payment_amount,0|nullable|in:especes,virement,mobile_money,cheque,carte',
            'print_invoice' => 'nullable|boolean',
        ], [
            'payment_method.required_unless' => 'Choisissez le mode de paiement.',
        ]);

        if ($deferred && (float) $data['payment_amount'] > 0) {
            throw ValidationException::withMessages([
                'payment_amount' => 'Pour un paiement différé, laissez le montant reçu à 0 : l\'encaissement se fera depuis la fiche facture.',
            ]);
        }

        if ((float) $data['payment_amount'] > 0 && ! $request->user()->can('manage payments')) {
            throw ValidationException::withMessages([
                'payment_amount' => 'Vous n\'avez pas le droit d\'encaisser : laissez le montant à 0 pour seulement facturer.',
            ]);
        }

        return [
            'amount' => $deferred ? 0.0 : round((float) $data['payment_amount'], 2),
            'method' => $data['payment_method'] ?? 'especes',
            'print' => (bool) ($data['print_invoice'] ?? false),
            'deferred' => $deferred,
        ];
    }

    /**
     * Génère la facture de la visite (règles inchangées de VisitInvoiceService),
     * l'émet, puis enregistre l'encaissement du patient s'il y en a un.
     */
    protected function checkout(Visit $visit, array $checkout)
    {
        try {
            $invoice = app(VisitInvoiceService::class)->createFromVisit($visit);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('visits.show', $visit)
                ->with('error', 'Visite enregistrée, mais la facture n\'a pas pu être générée : '.$e->getMessage());
        }

        $invoice->update(['status' => 'envoyee']);
        $message = "Visite enregistrée et facture {$invoice->number} émise.";

        if ($checkout['amount'] > 0) {
            try {
                app(PaymentRecorder::class)->record($invoice, [
                    'amount' => $checkout['amount'],
                    'payment_date' => now()->toDateString(),
                    'method' => $checkout['method'],
                    'payer' => 'patient',
                ]);
                $message .= ' Encaissement de '.Ui::money($checkout['amount']).' FCFA enregistré.';
            } catch (ValidationException $e) {
                return redirect()->route('invoices.show', $invoice)
                    ->with('error', 'Visite et facture enregistrées, mais l\'encaissement a été refusé : '
                        .collect($e->errors())->flatten()->first());
            }
        } elseif ($checkout['deferred'] && (float) $invoice->patient_amount > 0) {
            $label = $invoice->insurance_contract_id ? 'Ticket modérateur' : 'Part patient';
            $message .= ' '.$label.' de '.Ui::money($invoice->patient_amount)
                .' FCFA en attente d\'encaissement (signalé « Impayé » sur la facture assureur).';
        }

        return redirect()
            ->route('invoices.show', $checkout['print'] ? [$invoice, 'imprimer' => 1] : $invoice)
            ->with('success', $message);
    }

    public function groupedStore(Request $request)
    {
        $this->normalizeGroupedExamItems($request);

        $validated = $request->validate(array_merge([
            'client_id' => [
                'required',
                Rule::exists('clients', 'id')->where(fn ($query) => $query->where('type', 'entreprise')),
            ],
            'insurance_contract_id' => 'nullable|exists:insurance_contracts,id',
            'default_date' => 'nullable|date',
            'assureds' => 'required|array|min:1',
            'assureds.*.agent_id' => 'nullable|integer|exists:agents,id',
            'assureds.*.beneficiary_name' => 'nullable|string|max:255',
            'assureds.*.visit_date' => 'required|date',
            'assureds.*.status' => 'required|in:planifiee,realisee,annulee,absent',
            'assureds.*.objet' => 'nullable|string|max:255',
            'assureds.*.notes' => 'nullable|string',
            'assureds.*.discount_value' => 'nullable|numeric|min:0|max:100',
            'assureds.*.patient_paid' => 'nullable|numeric|min:0',
            'assureds.*.produit_alimentaire' => 'nullable|string|max:255',
            'assureds.*.numero_lot' => 'nullable|string|max:100',
            'assureds.*.origine_produit' => 'nullable|string|max:255',
            'assureds.*.date_prelevement' => 'nullable|date',
            'assureds.*.type_controle' => 'nullable|in:routine,surveillance,plainte,certification',
            'assureds.*.statut_resultat' => 'nullable|in:en_attente,conforme,non_conforme',
            'assureds.*.exam_items' => 'nullable|array',
        ], $this->examItemRules('assureds.*.exam_items')));

        $clientId = (int) $validated['client_id'];
        $contractId = ! empty($validated['insurance_contract_id']) ? (int) $validated['insurance_contract_id'] : null;

        if ($contractId) {
            $contract = InsuranceContract::find($contractId);

            if (! $contract || $contract->client_id != $clientId || $contract->insurer_id == $clientId) {
                return back()->withErrors(['insurance_contract_id' => 'Ce contrat d\'assurance ne correspond pas au client sélectionné.'])->withInput();
            }
        }

        $assureds = array_values($validated['assureds']);
        $errors = [];
        $seenAgentIds = [];

        foreach ($assureds as $index => $entry) {
            $agentId = ! empty($entry['agent_id']) ? (int) $entry['agent_id'] : null;
            $beneficiaryName = trim((string) ($entry['beneficiary_name'] ?? ''));

            if ($agentId && $beneficiaryName !== '') {
                $errors["assureds.{$index}.beneficiary_name"] = 'Choisissez soit un employé de la société, soit un nom libre, pas les deux.';
            } elseif (! $agentId && $beneficiaryName === '') {
                $errors["assureds.{$index}.agent_id"] = 'Identifiez l\'employé de chaque carte (agent de la société ou nom libre).';
            }

            if ($agentId) {
                if (! Agent::where('id', $agentId)->where('client_id', $clientId)->exists()) {
                    $errors["assureds.{$index}.agent_id"] = 'Cet employé ne fait pas partie de la société sélectionnée.';
                } elseif (in_array($agentId, $seenAgentIds, true)) {
                    $errors["assureds.{$index}.agent_id"] = 'Cet employé figure déjà dans une autre carte de la prestation groupée.';
                }

                $seenAgentIds[] = $agentId;
            }
        }

        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $batchId = (string) Str::uuid();

        $visits = DB::transaction(function () use ($assureds, $clientId, $contractId, $batchId) {
            $created = [];

            foreach ($assureds as $entry) {
                $examItems = $entry['exam_items'] ?? [];
                unset($entry['exam_items']);

                $agentId = ! empty($entry['agent_id']) ? (int) $entry['agent_id'] : null;
                $beneficiaryName = trim((string) ($entry['beneficiary_name'] ?? ''));
                $discount = (float) ($entry['discount_value'] ?? 0);

                $visit = Visit::create([
                    'client_id' => $clientId,
                    'agent_id' => $agentId,
                    'beneficiary_name' => $agentId ? null : $beneficiaryName,
                    'objet' => $entry['objet'] ?? null,
                    'produit_alimentaire' => $entry['produit_alimentaire'] ?? null,
                    'numero_lot' => $entry['numero_lot'] ?? null,
                    'origine_produit' => $entry['origine_produit'] ?? null,
                    'date_prelevement' => $entry['date_prelevement'] ?? null,
                    'type_controle' => $entry['type_controle'] ?? null,
                    'statut_resultat' => $entry['statut_resultat'] ?? null,
                    'insurance_contract_id' => $contractId,
                    'visit_date' => $entry['visit_date'],
                    'status' => $entry['status'],
                    'notes' => $entry['notes'] ?? null,
                    'patient_paid' => (float) ($entry['patient_paid'] ?? 0),
                    'discount_type' => $discount > 0 ? 'pourcentage' : 'aucun',
                    'discount_value' => $discount,
                    'collective_batch_id' => $batchId,
                ]);

                if ($agentId) {
                    $visit->agents()->sync([$agentId]);
                }

                $this->syncExamLines($visit, $examItems);
                $visit->recalculate();
                $created[] = $visit;
            }

            return $created;
        });

        $count = count($visits);

        $this->drafts->deleteFor($request->user(), 'visits.grouped.create');

        return redirect()->route('visits.batch.show', $batchId)
            ->with('success', $count > 1
                ? "Prestation groupée enregistrée : {$count} employés."
                : 'Prestation enregistrée.')
            ->with('draft_cleared', 'visits.grouped.create');
    }

    public function batchShow(string $batch)
    {
        $visits = Visit::with([
            'client',
            'agent',
            'agents',
            'insuranceContract.insurer',
            'statementItems.invoice',
            'visitInvoice.periodicInclusion.periodicInvoice',
        ])
            ->where('collective_batch_id', $batch)
            ->orderBy('visit_date')
            ->orderBy('id')
            ->get();

        if ($visits->isEmpty()) {
            abort(404);
        }

        $client = $visits->first()->client;
        $contract = $visits->first()->insuranceContract;
        $total = (float) $visits->sum(fn (Visit $visit) => (float) $visit->total);
        $billableCount = $visits
            ->filter(fn (Visit $visit) => $visit->status === 'realisee' && ! $visit->isBilled())
            ->count();

        $periodicVisits = $visits
            ->filter(fn (Visit $visit) => $visit->visitInvoice && ! $visit->visitInvoice->periodicInclusion)
            ->values();

        $periodicInvoiceIds = $periodicVisits->pluck('visitInvoice.id')->map(fn ($id) => (int) $id)->values()->all();
        $periodicRecipientId = $contract?->insurer_id ?? $client?->id;
        $periodicRecipientName = $contract?->insurer?->name ?? $client?->name;
        $periodicStart = $periodicVisits->isEmpty()
            ? null
            : $periodicVisits->min(fn (Visit $visit) => $visit->visit_date->toDateString());
        $periodicEnd = $periodicVisits->isEmpty()
            ? null
            : $periodicVisits->max(fn (Visit $visit) => $visit->visit_date->toDateString());

        return view('visits.batch-show', compact(
            'visits',
            'batch',
            'client',
            'contract',
            'total',
            'billableCount',
            'periodicInvoiceIds',
            'periodicRecipientId',
            'periodicRecipientName',
            'periodicStart',
            'periodicEnd'
        ));
    }

    public function groupedStoreAgent(Request $request)
    {
        $validated = $request->validate([
            'client_id' => [
                'required',
                Rule::exists('clients', 'id')->where(fn ($query) => $query->where('type', 'entreprise')),
            ],
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'matricule' => 'nullable|string|max:50',
        ]);

        $client = Client::where('type', 'entreprise')->findOrFail($validated['client_id']);
        $agent = $client->agents()->create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'matricule' => $validated['matricule'] ?? null,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'agent' => [
                    'id' => (string) $agent->id,
                    'name' => $agent->name,
                    'matricule' => $agent->matricule,
                    'phone' => $agent->phone,
                ],
            ], 201);
        }

        return back()->with('success', 'Agent ajouté.');
    }

    public function show(Visit $visit)
    {
        $visit->load([
            'client',
            'agent',
            'agents',
            'insuranceContract.insurer',
            'examLines.service',
            'statementItems.invoice',
            'visitInvoice.periodicInclusion.periodicInvoice',
        ]);

        return view('visits.show', compact('visit'));
    }

    public function edit(Visit $visit)
    {
        $visit->load(['client', 'agent', 'agents', 'insuranceContract.insurer', 'examLines.service']);

        $clients = Client::whereIn('type', ['entreprise', 'particulier'])->orderBy('name')->get();
        $agents = Agent::where('client_id', $visit->client_id)->orderBy('name')->get();
        $services = Service::with('category')->where('is_active', true)->orderBy(ServiceCategory::select('sort_order')->whereColumn('service_categories.id', 'services.category_id'))->orderBy('name')->get();
        $serviceOptions = $this->servicePayload($services);

        $formKey = 'visits.edit.'.$visit->id;
        $draftMeta = $this->drafts->metaFor(request()->user(), $formKey);

        return view('visits.edit', compact('visit', 'clients', 'agents', 'services', 'serviceOptions', 'formKey', 'draftMeta'));
    }

    public function update(Request $request, Visit $visit)
    {
        if ($visit->isBilled()) {
            return redirect()->route('visits.show', $visit)
                ->with('error', 'Cette prestation a déjà été facturée. Elle ne peut plus être modifiée.');
        }

        $validated = $this->validateVisit($request);

        $this->normalizeDiscount($validated);
        if (array_key_exists('patient_paid', $validated)) {
            $validated['patient_paid'] = (float) ($validated['patient_paid'] ?? 0);
        } else {
            unset($validated['patient_paid']);
        }

        $examItems = $validated['exam_items'] ?? [];
        unset($validated['exam_items']);

        if (! empty($validated['insurance_contract_id'])) {
            $contract = InsuranceContract::find($validated['insurance_contract_id']);

            if (! $contract || $contract->client_id != $validated['client_id'] || $contract->insurer_id == $validated['client_id']) {
                return back()->withErrors(['insurance_contract_id' => 'Ce contrat d\'assurance ne correspond pas au client sélectionné.'])->withInput();
            }
        }

        $agentIds = $validated['agent_ids'] ?? [];
        if ($agentIds && ! $this->agentsBelongToClient($agentIds, $validated['client_id'])) {
            return back()->withErrors(['agent_ids' => 'Certains employés sélectionnés ne font pas partie de cette société.'])->withInput();
        }
        $this->normalizeAgents($validated, $agentIds);

        $visit->update($validated);
        $this->syncAgents($visit, $agentIds);
        $this->syncExamLines($visit, $examItems);
        $visit->recalculate();

        $this->drafts->deleteFor($request->user(), 'visits.edit.'.$visit->id);

        return redirect()->route('visits.show', $visit)
            ->with('success', 'Prestation mise à jour.')
            ->with('draft_cleared', 'visits.edit.'.$visit->id);
    }

    public function destroy(Visit $visit)
    {
        if ($visit->isBilled()) {
            return back()->with('error', 'Cette prestation a déjà été facturée et ne peut pas être supprimée.');
        }

        $visit->delete();

        return redirect()->route('visits.index')->with('success', 'Prestation supprimée.');
    }

    public function calendar(Request $request)
    {
        $validated = $request->validate([
            'month' => 'nullable|date_format:Y-m',
        ]);

        $month = $validated['month'] ?? now()->format('Y-m');
        $startOfMonth = Carbon::parse($month)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        $visits = Visit::with(['client', 'agent'])
            ->whereBetween('visit_date', [$startOfMonth, $endOfMonth])
            ->get()
            ->groupBy(fn ($v) => $v->visit_date->format('Y-m-d'));

        return view('visits.calendar', compact('visits', 'startOfMonth', 'endOfMonth'));
    }

    protected function validateVisit(Request $request): array
    {
        $this->normalizeExamItems($request);

        return $request->validate(array_merge([
            'client_id' => 'required|exists:clients,id',
            'agent_id' => 'nullable|exists:agents,id',
            'beneficiary_name' => 'nullable|string|max:255',
            'objet' => 'nullable|string|max:255',
            'produit_alimentaire' => 'nullable|string|max:255',
            'numero_lot' => 'nullable|string|max:100',
            'origine_produit' => 'nullable|string|max:255',
            'date_prelevement' => 'nullable|date',
            'type_controle' => 'nullable|in:routine,surveillance,plainte,certification',
            'statut_resultat' => 'nullable|in:en_attente,conforme,non_conforme',
            'insurance_contract_id' => 'nullable|exists:insurance_contracts,id',
            'visit_date' => 'required|date',
            'status' => 'required|in:planifiee,realisee,annulee,absent',
            'notes' => 'nullable|string',
            'patient_paid' => 'nullable|numeric|min:0',
            'discount_value' => 'nullable|numeric|min:0|max:100',
            'agent_ids' => 'nullable|array',
            'agent_ids.*' => 'integer|exists:agents,id',
            'exam_items' => 'nullable|array',
        ], $this->examItemRules('exam_items')));
    }

    protected function examItemRules(string $prefix): array
    {
        return [
            "{$prefix}.*.designation_mode" => 'nullable|in:service,libre',
            "{$prefix}.*.service_id" => "nullable|required_if:{$prefix}.*.designation_mode,service|exists:services,id",
            "{$prefix}.*.description" => 'required|string|max:255',
            "{$prefix}.*.quantity" => 'required|numeric|min:0.01',
            "{$prefix}.*.unit_price" => 'required|numeric|min:0',
            "{$prefix}.*.discount_type" => 'required|in:aucun,pourcentage,montant',
            "{$prefix}.*.discount_value" => 'required|numeric|min:0',
            "{$prefix}.*.result" => 'nullable|string',
            "{$prefix}.*.resultat_valeur" => 'nullable|string|max:255',
            "{$prefix}.*.unite_mesure" => 'nullable|string|max:50',
            "{$prefix}.*.valeur_limite" => 'nullable|string|max:255',
            "{$prefix}.*.est_conforme" => 'nullable|boolean',
        ];
    }

    /**
     * Compatibilité avec les anciens formulaires/API : une ligne sans mode est une ligne
     * « service », et sa désignation est initialisée avec le nom du service catalogue.
     * En mode libre, aucun service n'est requis mais la désignation reste obligatoire.
     */
    protected function normalizeExamItems(Request $request): void
    {
        $items = $request->input('exam_items');

        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $items[$index] = $this->normalizeExamItem($item);
        }

        $request->merge(['exam_items' => $items]);
    }

    protected function normalizeGroupedExamItems(Request $request): void
    {
        $assureds = $request->input('assureds');

        if (! is_array($assureds)) {
            return;
        }

        foreach ($assureds as $entryIndex => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $items = $entry['exam_items'] ?? null;
            if (! is_array($items)) {
                continue;
            }

            $normalized = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $item = $this->normalizeExamItem($item);

                // Une ligne laissée entièrement vide est ignorée.
                if (empty($item['service_id']) && trim((string) ($item['description'] ?? '')) === '') {
                    continue;
                }

                $normalized[] = $item;
            }

            $assureds[$entryIndex]['exam_items'] = array_values($normalized);
        }

        $request->merge(['assureds' => $assureds]);
    }

    protected function normalizeExamItem(array $item): array
    {
        $serviceId = $item['service_id'] ?? null;
        $mode = $item['designation_mode'] ?? (empty($serviceId) ? 'libre' : 'service');
        $mode = in_array($mode, ['service', 'libre'], true) ? $mode : 'service';
        $item['designation_mode'] = $mode;

        if (empty(trim((string) ($item['description'] ?? '')))) {
            $item['description'] = $mode === 'service' && $serviceId
                ? (Service::find($serviceId)?->name ?? '')
                : '';
        }

        if ($mode === 'libre') {
            $item['service_id'] = null;
        }

        return $item;
    }

    protected function normalizeDiscount(array &$validated): void
    {
        $value = (float) ($validated['discount_value'] ?? 0);
        $validated['discount_type'] = $value > 0 ? 'pourcentage' : 'aucun';
        $validated['discount_value'] = $value;
    }

    protected function agentsBelongToClient(array $agentIds, int $clientId): bool
    {
        $ids = array_values(array_unique(array_map('intval', $agentIds)));

        return Agent::where('client_id', $clientId)->whereIn('id', $ids)->count() === count($ids);
    }

    protected function normalizeAgents(array &$validated, array $agentIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $agentIds)));

        $validated['agent_id'] = $ids[0] ?? null;
        unset($validated['agent_ids']);
    }

    protected function syncAgents(Visit $visit, array $agentIds): void
    {
        $ids = array_unique(array_map('intval', $agentIds));

        if (! $ids) {
            $visit->agents()->sync([]);

            return;
        }

        if ($visit->exists) {
            $visit->agents()->sync($ids);
        }
    }

    protected function syncExamLines(Visit $visit, array $examItems): void
    {
        if (! $examItems) {
            if ($visit->exists) {
                $visit->examLines()->delete();
            }

            return;
        }

        $rows = array_map(function ($item) {
            $estConforme = $item['est_conforme'] ?? null;

            if ($estConforme === '' || $estConforme === null) {
                $estConforme = null;
            } else {
                $estConforme = filter_var($estConforme, FILTER_VALIDATE_BOOLEAN);
            }

            $designationMode = $item['designation_mode'] ?? ($item['service_id'] ? 'service' : 'libre');

            return [
                'service_id' => $designationMode === 'libre' ? null : ($item['service_id'] ?? null),
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_type' => $item['discount_type'] ?? 'aucun',
                'discount_value' => $item['discount_value'] ?? 0,
                'result' => $item['result'] ?? null,
                'resultat_valeur' => $item['resultat_valeur'] ?? null,
                'unite_mesure' => $item['unite_mesure'] ?? null,
                'valeur_limite' => $item['valeur_limite'] ?? null,
                'est_conforme' => $estConforme,
                'item_type' => $designationMode === 'libre' ? 'libre' : 'service',
            ];
        }, array_values($examItems));

        if ($visit->exists) {
            $visit->examLines()->delete();
            foreach ($rows as $row) {
                $visit->examLines()->create($row);
            }
        }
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
