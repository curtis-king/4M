<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Services\Finance\BalanceStatementService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BalanceStatementController extends Controller
{
    public function __construct(private BalanceStatementService $service) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $from = Carbon::parse($validated['date_from'] ?? now()->startOfYear()->toDateString())->startOfDay();
        $to = Carbon::parse($validated['date_to'] ?? now()->toDateString())->startOfDay();

        if ($to->lt($from)) {
            return back()
                ->withErrors(['date_to' => 'La date de fin doit être postérieure ou égale à la date de début.'])
                ->withInput();
        }

        $clients = Client::query()
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'company_name']);

        $selected = $request->filled('client_id')
            ? Client::findOrFail($validated['client_id'])
            : null;

        $statement = $selected
            ? $this->service->forClient($selected, $from->toDateString(), $to->toDateString())
            : null;

        $balances = $selected ? collect() : $this->service->clientBalances();

        return view('finance.balance-statements.index', [
            'clients' => $clients,
            'selected' => $selected,
            'statement' => $statement,
            'balances' => $balances,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function print(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $from = Carbon::parse($validated['date_from'] ?? now()->startOfYear()->toDateString())->startOfDay();
        $to = Carbon::parse($validated['date_to'] ?? now()->toDateString())->startOfDay();

        if ($to->lt($from)) {
            return redirect()
                ->route('finance.balance.index', $request->only(['client_id', 'date_from', 'date_to']))
                ->withErrors(['date_to' => 'La date de fin doit être postérieure ou égale à la date de début.']);
        }

        $client = Client::findOrFail($validated['client_id']);

        return view('finance.balance-statements.print', [
            'company' => CompanySetting::instance(),
            'statement' => $this->service->forClient($client, $from->toDateString(), $to->toDateString()),
            'printIp' => $request->ip(),
        ]);
    }
}
