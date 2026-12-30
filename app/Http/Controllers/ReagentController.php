<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Reagent;
use App\Support\Bulk\Lists\ReagentBulkList;
use Illuminate\Http\Request;

class ReagentController extends Controller
{
    public function index(Request $request)
    {
        $query = Reagent::query();

        $bulkList = app(ReagentBulkList::class);
        $bulkList->applyFilters($query, $request->query());

        $reagents = $query->orderBy('name')->paginate(20);
        $lowStockCount = Reagent::whereColumn('quantity', '<=', 'min_quantity')->count();
        $lastAudits = AuditLog::query()
            ->where('auditable_type', Reagent::class)
            ->whereIn('auditable_id', $reagents->getCollection()->pluck('id'))
            ->whereIn('event', ['created', 'updated'])
            ->latest('id')
            ->get()
            ->unique('auditable_id')
            ->keyBy('auditable_id');

        $bulk = [
            'list' => $bulkList->key(),
            'actions' => $bulkList->actionsFor($request->user()),
            'filters' => $bulkList->currentFilters($request->query()),
            'total' => $reagents->total(),
        ];

        return view('reagents.index', compact('reagents', 'lowStockCount', 'lastAudits', 'bulk'));
    }

    public function create()
    {
        return view('reagents.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'reference' => 'nullable|string|max:100',
            'unit' => 'required|string|max:50',
            'quantity' => 'required|numeric|min:0',
            'min_quantity' => 'required|numeric|min:0',
            'max_quantity' => 'nullable|numeric|min:0',
        ]);

        Reagent::create($validated);

        return redirect()->route('reagents.index')->with('success', 'Réactif créé avec succès.');
    }

    public function edit(Reagent $reagent)
    {
        return view('reagents.edit', compact('reagent'));
    }

    public function update(Request $request, Reagent $reagent)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'reference' => 'nullable|string|max:100',
            'unit' => 'required|string|max:50',
            'quantity' => 'required|numeric|min:0',
            'min_quantity' => 'required|numeric|min:0',
            'max_quantity' => 'nullable|numeric|min:0',
        ]);

        $reagent->update($validated);

        return redirect()->route('reagents.index')->with('success', 'Réactif mis à jour.');
    }

    public function destroy(Reagent $reagent)
    {
        $reagent->delete();

        return redirect()->route('reagents.index')->with('success', 'Réactif supprimé.');
    }
}
