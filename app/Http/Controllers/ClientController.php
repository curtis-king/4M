<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\InsuranceContract;
use App\Models\Insurer;
use App\Models\Visit;
use App\Rules\NiuRule;
use App\Services\FormDraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClientController extends Controller
{
    public function __construct(private readonly FormDraftService $drafts) {}

    public function index(Request $request)
    {
        $query = Client::withCount(['agents', 'invoices', 'insuranceContracts']);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('niu', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $clients = $query->latest()->paginate(15)->appends($request->query());

        return view('clients.index', compact('clients'));
    }

    public function create(Request $request)
    {
        $assureurs = Insurer::orderBy('name')->get();
        $selectedType = in_array($request->query('type'), ['particulier', 'entreprise', 'assureur'], true)
            ? $request->query('type')
            : null;

        $formKey = 'clients.create';
        $draftMeta = $this->drafts->metaFor($request->user(), $formKey);

        return view('clients.create', compact('assureurs', 'selectedType', 'formKey', 'draftMeta'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:assureur,entreprise,particulier',
            'recipient_type' => 'required|in:individual,business,government,foreign',
            'name' => 'required|string|max:255',
            'email' => 'required_unless:recipient_type,individual|nullable|email|max:255',
            'phone' => 'required_unless:recipient_type,individual|nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'company_name' => 'nullable|string|max:255',
            'company_nif' => 'nullable|string|max:50',
            'company_rcs' => 'nullable|string|max:50',
            'niu' => ['nullable', 'string', new NiuRule],
            'rccm' => 'nullable|string|max:50',
            'is_taxable' => 'boolean',
            'contact_name' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:20',
            'notes' => 'nullable|string',
            'link_type' => [
                'nullable',
                'in:assureur',
                Rule::prohibitedIf(fn () => $request->input('type') === 'assureur' && $request->filled('link_type')),
            ],
            'assureur_id' => ['nullable', 'required_if:link_type,assureur', Rule::exists('clients', 'id')->where('type', 'assureur')],
            'coverage_rate' => 'nullable|required_if:link_type,assureur|numeric|min:0|max:100',
        ], [
            'link_type.prohibited' => "Un assureur ne peut pas être rattaché à un contrat d'assurance.",
        ]);

        $validated['is_taxable'] = $request->boolean('is_taxable');

        if ($validated['type'] !== 'entreprise') {
            $validated['company_name'] = null;
            $validated['company_nif'] = null;
            $validated['company_rcs'] = null;
        }

        DB::transaction(function () use ($request, $validated) {
            $client = Client::create($validated);

            if ($request->input('link_type') === 'assureur' && $request->filled('assureur_id')) {
                $client->insuranceContracts()->create([
                    'insurer_id' => $request->input('assureur_id'),
                    'coverage_rate' => $request->input('coverage_rate'),
                    'is_active' => true,
                ]);
            }
        });

        $this->drafts->deleteFor($request->user(), 'clients.create');

        return redirect()->route('clients.index')
            ->with('success', 'Client créé avec succès.')
            ->with('draft_cleared', 'clients.create');
    }

    /**
     * Création rapide d'un client depuis un formulaire de facturation ou de visite.
     * Les champs sont volontairement minimaux pour éviter de changer de page.
     */
    public function quickStore(Request $request)
    {
        $type = (string) $request->input('type');

        if (! in_array($type, ['assureur', 'entreprise', 'particulier'], true)) {
            return response()->json([
                'message' => 'Type de client invalide.',
                'errors' => ['type' => ['Type de client invalide.']],
            ], 422);
        }

        $this->ensureCanQuickCreateClient($type);

        $validated = $request->validate([
            'type' => 'required|in:assureur,entreprise,particulier',
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:255',
            'niu' => ['nullable', 'string', new NiuRule],
            'rccm' => 'nullable|string|max:50',
            'discount_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $isIndividual = $validated['type'] === 'particulier';

        $client = Client::create([
            'type' => $validated['type'],
            'recipient_type' => $isIndividual ? 'individual' : 'business',
            'name' => trim($validated['name']),
            'phone' => trim($validated['phone']),
            'email' => $validated['email'] ?? null,
            'city' => $validated['city'] ?? null,
            'address' => $validated['address'] ?? null,
            'niu' => $isIndividual ? null : ($validated['niu'] ?? null),
            'rccm' => $validated['type'] === 'entreprise' ? ($validated['rccm'] ?? null) : null,
            'is_taxable' => ! $isIndividual,
            'discount_rate' => $validated['type'] === 'assureur'
                ? ($validated['discount_rate'] ?? null)
                : null,
        ]);

        return response()->json([
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'type' => $client->type,
                'recipient_type' => $client->recipient_type,
                'display_type' => $client->display_type,
                'discount_rate' => (float) ($client->discount_rate ?? 0),
            ],
        ], 201);
    }

    /**
     * Crée un contrat pour un client, avec création optionnelle de l'assureur
     * dans la même transaction (évite de quitter le formulaire de visite).
     */
    public function quickStoreContract(Request $request, Client $client)
    {
        if (! in_array($client->type, ['entreprise', 'particulier'], true)) {
            return response()->json([
                'message' => "Un contrat d'assurance ne peut être rattaché qu'à une entreprise ou un particulier.",
                'errors' => ['client' => ["Un contrat d'assurance ne peut être rattaché qu'à une entreprise ou un particulier."]],
            ], 422);
        }

        $validated = $request->validate([
            'insurer_id' => [
                'nullable',
                'required_without:new_insurer_name',
                Rule::exists('clients', 'id')->where('type', 'assureur'),
            ],
            'new_insurer_name' => 'nullable|required_without:insurer_id|string|max:255',
            'new_insurer_phone' => 'nullable|required_with:new_insurer_name|string|max:20',
            'new_insurer_email' => 'nullable|email|max:255',
            'new_insurer_discount_rate' => 'nullable|numeric|min:0|max:100',
            'coverage_rate' => 'required|numeric|min:0|max:100',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'boolean',
        ]);

        $creatingInsurer = empty($validated['insurer_id']);

        if ($creatingInsurer) {
            $user = auth()->user();
            abort_unless(
                $user && ($user->can('create client') || $user->can('manage insurers')),
                403
            );
        }

        [$insurer, $contract] = DB::transaction(function () use ($validated, $client) {
            if (! empty($validated['insurer_id'])) {
                $insurer = Insurer::findOrFail($validated['insurer_id']);
            } else {
                $insurer = Insurer::create([
                    'type' => 'assureur',
                    'recipient_type' => 'business',
                    'name' => trim($validated['new_insurer_name']),
                    'phone' => trim($validated['new_insurer_phone']),
                    'email' => $validated['new_insurer_email'] ?? null,
                    'is_taxable' => true,
                    'discount_rate' => $validated['new_insurer_discount_rate'] ?? null,
                ]);
            }

            $exists = InsuranceContract::where('client_id', $client->id)
                ->where('insurer_id', $insurer->id)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'insurer_id' => 'Un contrat existe déjà entre ce client et cet assureur.',
                ]);
            }

            $contract = $client->insuranceContracts()->create([
                'insurer_id' => $insurer->id,
                'coverage_rate' => $validated['coverage_rate'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'is_active' => (bool) ($validated['is_active'] ?? false),
            ]);

            return [$insurer, $contract];
        });

        return response()->json([
            'contract' => [
                'id' => $contract->id,
                'contract_number' => $contract->contract_number,
                'insurer_id' => $contract->insurer_id,
                'insurer' => $insurer->name,
                'coverage_rate' => (float) $contract->coverage_rate,
                'start_date' => $contract->start_date?->toDateString(),
                'end_date' => $contract->end_date?->toDateString(),
                'is_active' => (bool) $contract->is_active,
            ],
            'insurer' => [
                'id' => $insurer->id,
                'name' => $insurer->name,
            ],
        ], 201);
    }

    private function ensureCanQuickCreateClient(string $type): void
    {
        $user = auth()->user();

        if (! $user) {
            abort(403);
        }

        if ($type === 'assureur') {
            abort_unless($user->can('create client') || $user->can('manage insurers'), 403);

            return;
        }

        abort_unless($user->can('create client'), 403);
    }

    public function show(Client $client)
    {
        $client->load(['agents', 'sites', 'invoices.client', 'insuranceContracts.insurer']);
        $invoices = $client->invoices()->latest()->paginate(10, ['*'], 'invoices_page');
        $insurers = Insurer::orderBy('name')->get();
        $visits = $client->type === 'assureur' || ! request()->user()->can('view visits')
            ? null
            : Visit::with(['agent', 'agents', 'visitInvoice', 'statementItems.invoice'])
                ->where('client_id', $client->id)
                ->latest('visit_date')
                ->latest('id')
                ->paginate(10, ['*'], 'visits_page');
        $balanceDue = (float) $client->invoices()
            ->whereNotIn('status', ['annulee', 'brouillon'])
            ->selectRaw('SUM(total - COALESCE(paid_amount, 0)) as due')
            ->value('due');

        return view('clients.show', compact('client', 'invoices', 'insurers', 'visits', 'balanceDue'));
    }

    public function edit(Client $client)
    {
        $formKey = 'clients.edit.'.$client->id;
        $draftMeta = $this->drafts->metaFor(request()->user(), $formKey);

        return view('clients.edit', compact('client', 'formKey', 'draftMeta'));
    }

    public function update(Request $request, Client $client)
    {
        $validated = $request->validate([
            'type' => 'required|in:assureur,entreprise,particulier',
            'recipient_type' => 'required|in:individual,business,government,foreign',
            'name' => 'required|string|max:255',
            'email' => 'required_unless:recipient_type,individual|nullable|email|max:255',
            'phone' => 'required_unless:recipient_type,individual|nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'company_name' => 'nullable|string|max:255',
            'company_nif' => 'nullable|string|max:50',
            'company_rcs' => 'nullable|string|max:50',
            'niu' => ['nullable', 'string', new NiuRule],
            'rccm' => 'nullable|string|max:50',
            'is_taxable' => 'boolean',
            'contact_name' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:20',
            'notes' => 'nullable|string',
        ]);

        if ($validated['type'] !== 'entreprise') {
            $validated['company_name'] = null;
            $validated['company_nif'] = null;
            $validated['company_rcs'] = null;
        }

        $validated['is_taxable'] = $request->boolean('is_taxable');

        $client->update($validated);

        $this->drafts->deleteFor($request->user(), 'clients.edit.'.$client->id);

        return redirect()->route('clients.show', $client)
            ->with('success', 'Client mis à jour.')
            ->with('draft_cleared', 'clients.edit.'.$client->id);
    }

    public function destroy(Client $client)
    {
        $documents = [
            'facture(s)' => $client->invoices()->count(),
            'prestation(s)' => $client->visits()->count(),
            'devis' => $client->devis()->count(),
        ];

        $documents = array_filter($documents);

        if ($documents !== []) {
            $detail = collect($documents)
                ->map(fn ($count, $label) => "{$count} {$label}")
                ->implode(', ');

            return redirect()->route('clients.index')->with(
                'error',
                "Impossible de supprimer « {$client->name} » : ce client possède {$detail}. "
                .'Supprimez d\'abord ses documents ou conservez la fiche.'
            );
        }

        $client->delete();

        return redirect()->route('clients.index')->with('success', 'Client supprimé.');
    }

    public function storeAgent(Request $request, Client $client)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'matricule' => 'nullable|string|max:50',
        ]);

        $client->agents()->create($validated);

        return redirect()->route('clients.show', $client)->with('success', 'Agent ajouté.');
    }

    public function destroyAgent(Client $client, Agent $agent)
    {
        $agent->delete();

        return redirect()->route('clients.show', $client)->with('success', 'Agent supprimé.');
    }

    public function storeSite(Request $request, Client $client)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'city' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        $client->sites()->create($validated);

        return redirect()->route('clients.show', $client)->with('success', 'Site ajouté.');
    }

    public function updateSite(Request $request, Client $client, ClientSite $site)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'city' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        $site->update($validated);

        return redirect()->route('clients.show', $client)->with('success', 'Site mis à jour.');
    }

    public function destroySite(Client $client, ClientSite $site)
    {
        $site->delete();

        return redirect()->route('clients.show', $client)->with('success', 'Site supprimé.');
    }

    public function storeContract(Request $request, Client $client)
    {
        $validated = $request->validate([
            'insurer_id' => ['required', Rule::exists('clients', 'id')->where('type', 'assureur')],
            'coverage_rate' => 'required|numeric|min:0|max:100',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        $client->insuranceContracts()->create($validated);

        return redirect()->route('clients.show', $client)->with('success', 'Contrat d\'assurance ajouté.');
    }

    public function updateContract(Request $request, Client $client, InsuranceContract $contract)
    {
        $validated = $request->validate([
            'insurer_id' => ['required', Rule::exists('clients', 'id')->where('type', 'assureur')],
            'coverage_rate' => 'required|numeric|min:0|max:100',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        $contract->update($validated);

        return redirect()->route('clients.show', $client)->with('success', 'Contrat d\'assurance mis à jour.');
    }

    public function destroyContract(Client $client, InsuranceContract $contract)
    {
        $contract->delete();

        return redirect()->route('clients.show', $client)->with('success', 'Contrat d\'assurance supprimé.');
    }
}
