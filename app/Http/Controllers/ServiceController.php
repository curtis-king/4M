<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Visit;
use App\Support\Bulk\Lists\ServiceBulkList;
use App\Support\ServiceOptions;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $group = in_array($request->get('group'), ['medical', 'alimentaire'], true)
            ? $request->get('group')
            : null;

        $query = Service::with('category');

        $bulkList = app(ServiceBulkList::class);
        $bulkList->applyFilters($query, $request->query());

        $services = $query->orderBy('category_id')->orderBy('name')->get();
        $lastAudits = AuditLog::query()
            ->where('auditable_type', Service::class)
            ->whereIn('auditable_id', $services->pluck('id'))
            ->whereIn('event', ['created', 'updated'])
            ->latest('id')
            ->get()
            ->unique('auditable_id')
            ->keyBy('auditable_id');
        $grouped = $services->groupBy('category_id');
        $categories = ServiceCategory::ordered()->whereIn('id', $grouped->keys())->get();
        $allCategories = ServiceCategory::ordered()->get();

        $visits = collect();
        if ($group === 'alimentaire') {
            $visits = Visit::with('client')
                ->whereNotNull('produit_alimentaire')
                ->latest('visit_date')
                ->limit($request->get('limit', 20))
                ->get();
        }

        $bulk = [
            'list' => $bulkList->key(),
            'actions' => $bulkList->actionsFor($request->user()),
            'filters' => $bulkList->currentFilters($request->query()),
            'total' => $services->count(),
        ];

        return view('services.index', compact('services', 'grouped', 'categories', 'allCategories', 'group', 'visits', 'lastAudits', 'bulk'));
    }

    /**
     * Liste JSON utilisée pour rafraîchir les combos après modification d'un service.
     */
    public function options()
    {
        $services = Service::with('category')
            ->where('is_active', true)
            ->orderBy('category_id')
            ->orderBy('name')
            ->get();

        return response()->json(ServiceOptions::payload($services));
    }

    public function create()
    {
        $categories = ServiceCategory::ordered()->get();

        return view('services.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:service_categories,id',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'classification_code' => 'nullable|string|max:50',
            'price' => 'nullable|numeric|min:0',
            'comptant' => 'nullable|numeric|min:0',
            'credit' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $validated['price'] = $validated['price'] ?? 0;

        $validated['comptant'] = ($validated['comptant'] ?? 0) > 0
            ? $validated['comptant']
            : $validated['price'];

        $validated['credit'] = ($validated['credit'] ?? 0) > 0
        ? $validated['credit']
        : $validated['price'];

        $validated['is_active'] = $request->boolean('is_active');

        Service::create($validated);

        return redirect()->route('services.index')->with('success', 'Service créé avec succès.');
    }

    public function edit(Service $service)
    {
        $categories = ServiceCategory::ordered()->get();

        return view('services.edit', compact('service', 'categories'));
    }

    public function update(Request $request, Service $service)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:service_categories,id',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'classification_code' => 'nullable|string|max:50',
            'price' => 'nullable|numeric|min:0',
            'credit' => 'nullable|numeric|min:0',
            'comptant' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $validated['price'] = $validated['price'] ?? 0;
        $validated['comptant'] = ($validated['comptant'] ?? 0) > 0
            ? $validated['comptant']
            : $validated['price'];

        $validated['credit'] = ($validated['credit'] ?? 0) > 0
            ? $validated['credit']
            : $validated['price'];
        $validated['is_active'] = $request->boolean('is_active');

        $service->update($validated);

        if ($request->boolean('from_picker')) {
            // Ouvert depuis un combo de facture/devis : on revient sur la fiche
            // avec un drapeau qui prévient la fenêtre d'origine (postMessage).
            return redirect()->to(route('services.edit', $service).'?from_picker=1&updated=1')
                ->with('success', 'Service mis à jour — le document va être actualisé.');
        }

        return redirect()->route('services.index')->with('success', 'Service mis à jour.');
    }

    /**
     * Modification rapide depuis le combo d'un document (modal), sans quitter la page.
     */
    public function quickUpdate(Request $request, Service $service)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:service_categories,id',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'price' => 'nullable|numeric|min:0',
            'comptant' => 'nullable|numeric|min:0',
            'credit' => 'nullable|numeric|min:0',
        ]);

        $validated['price'] = $validated['price'] ?? 0;
        $validated['comptant'] = ($validated['comptant'] ?? 0) > 0
            ? $validated['comptant']
            : $validated['price'];
        $validated['credit'] = ($validated['credit'] ?? 0) > 0
            ? $validated['credit']
            : $validated['price'];

        $service->update($validated);

        $service->load('category');

        return response()->json(ServiceOptions::payloadOne($service));
    }

    public function destroy(Service $service)
    {
        if ($reason = $service->deletionBlocker()) {
            return redirect()->route('services.index')->with('error', "Impossible de supprimer « {$service->name} » : {$reason}.");
        }

        $service->delete();

        return redirect()->route('services.index')->with('success', 'Service supprimé.');
    }
}
