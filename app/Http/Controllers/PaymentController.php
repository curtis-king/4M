<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PaymentRecorder;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = Payment::with(['invoice.client', 'invoice.insuranceContract.insurer'])
            ->whereHas('invoice');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('invoice', function ($q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                  ->orWhere('voucher_number', 'like', "%{$search}%")
                  ->orWhere('pec_number', 'like', "%{$search}%")
                  ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('date_from')) {
            $query->where('payment_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('payment_date', '<=', $request->date_to);
        }

        if ($request->filled('method')) {
            $query->where('method', $request->method);
        }

        if ($request->filled('payer')) {
            $query->where('payer', $request->payer);
        }

        if ($request->filled('client_id')) {
            $query->whereHas('invoice', fn ($q) => $q->where('client_id', $request->client_id));
        }

        if ($request->filled('status')) {
            $query->whereHas('invoice', fn ($q) => $q->where('status', $request->status));
        }

        $totalCollected = (float) $query->clone()->sum('amount');
        $nbPayments = $query->clone()->count();

        $byPayer = $query->clone()
            ->selectRaw('payer, SUM(amount) as total')
            ->groupBy('payer')
            ->pluck('total', 'payer')
            ->map(fn ($v) => (float) $v);

        $byMethod = $query->clone()
            ->selectRaw('method, COUNT(*) as nb, SUM(amount) as total')
            ->groupBy('method')
            ->orderBy('total', 'desc')
            ->get()
            ->keyBy('method')
            ->map(fn ($row) => ['nb' => $row->nb, 'total' => (float) $row->total])
            ->all();

        $chart = $this->chartSeries($query->clone(), $request->date_from, $request->date_to);

        $clients = Client::orderBy('name')->get(['id', 'name']);

        $payments = $query->latest('payment_date')->paginate(20)->withQueryString();

        // Factures non soldées (impayés), y compris sans aucun paiement
        $unpaidQuery = Invoice::query()
            ->with(['client', 'insuranceContract.insurer'])
            ->where('status', '!=', 'annulee')
            ->whereRaw('COALESCE(paid_amount, 0) < total');

        if ($request->filled('search')) {
            $search = $request->search;
            $unpaidQuery->where(function ($q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                  ->orWhere('voucher_number', 'like', "%{$search}%")
                  ->orWhere('pec_number', 'like', "%{$search}%")
                  ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('client_id')) {
            $unpaidQuery->where('client_id', $request->client_id);
        }

        if ($request->filled('status')) {
            $unpaidQuery->where('status', $request->status);
        }

        if ($request->filled('date_from')) {
            $unpaidQuery->where('due_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $unpaidQuery->where('due_date', '<=', $request->date_to);
        }

        $totalDue = (float) $unpaidQuery->clone()
            ->selectRaw('SUM(total - COALESCE(paid_amount, 0)) as due')
            ->value('due');

        $nbUnpaid = $unpaidQuery->clone()->count();

        $overdueTotal = (float) $unpaidQuery->clone()
            ->where('due_date', '<', now()->toDateString())
            ->selectRaw('SUM(total - COALESCE(paid_amount, 0)) as due')
            ->value('due');

        $byClient = $unpaidQuery->clone()
            ->selectRaw('client_id, SUM(total - COALESCE(paid_amount, 0)) as due')
            ->groupBy('client_id')
            ->orderByDesc('due')
            ->get()
            ->map(fn ($row) => ['client' => $row->client?->name ?? 'Client', 'due' => (float) $row->due]);

        $unpaidInvoices = $unpaidQuery
            ->orderByRaw('(total - COALESCE(paid_amount, 0)) desc')
            ->orderBy('due_date')
            ->paginate(20, ['*'], 'impayes_page')
            ->withQueryString();

        return view('payments.index', compact(
            'payments', 'totalCollected', 'nbPayments', 'byPayer', 'byMethod', 'chart', 'clients',
            'unpaidInvoices', 'totalDue', 'nbUnpaid', 'overdueTotal', 'byClient'
        ));
    }

    /**
     * Série du graphique des encaissements : par jour si la période couvre
     * 62 jours ou moins, par mois au-delà ; patients et assurances séparés.
     *
     * @return array{granularity: string, labels: array<int, string>, patient: array<int, float>, insurer: array<int, float>, byPayer: array<string, float>}
     */
    private function chartSeries($query, ?string $from, ?string $to): array
    {
        $rows = $query->get(['payment_date', 'amount', 'payer']);

        if ($rows->isEmpty()) {
            return ['granularity' => 'day', 'labels' => [], 'patient' => [], 'insurer' => [], 'byPayer' => []];
        }

        $start = $from ? Carbon::parse($from) : $rows->min('payment_date')->copy();
        $end = $to ? Carbon::parse($to) : $rows->max('payment_date')->copy();
        $daily = $start->diffInDays($end) <= 62;

        $key = fn ($date) => $daily ? $date->format('Y-m-d') : $date->format('Y-m');
        $buckets = [];
        $cursor = $start->copy()->startOfDay();
        while ($cursor <= $end && count($buckets) < 400) {
            $buckets[$key($cursor)] = ['patient' => 0.0, 'insurer' => 0.0];
            $daily ? $cursor->addDay() : $cursor->addMonthNoOverflow()->startOfMonth();
        }

        foreach ($rows as $payment) {
            $bucket = $key($payment->payment_date);
            $side = $payment->payer === 'assurance' ? 'insurer' : 'patient';
            $buckets[$bucket] ??= ['patient' => 0.0, 'insurer' => 0.0];
            $buckets[$bucket][$side] += (float) $payment->amount;
        }

        ksort($buckets);

        $labels = array_map(
            fn ($k) => $daily
                ? Carbon::createFromFormat('Y-m-d', $k)->locale('fr')->isoFormat('D MMM')
                : Carbon::createFromFormat('Y-m', $k)->locale('fr')->isoFormat('MMM YYYY'),
            array_keys($buckets)
        );

        return [
            'granularity' => $daily ? 'day' : 'month',
            'labels' => $labels,
            'patient' => array_column($buckets, 'patient'),
            'insurer' => array_column($buckets, 'insurer'),
            'byPayer' => [
                'Patients' => (float) $rows->where('payer', '!=', 'assurance')->sum('amount'),
                'Assurances' => (float) $rows->where('payer', 'assurance')->sum('amount'),
            ],
        ];
    }

    /**
     * Caisse du jour : encaissements d'une journée, totaux par mode et par
     * payeur, imprimable comme clôture de caisse.
     */
    public function daily(Request $request)
    {
        $validated = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = Carbon::parse($validated['date'] ?? now()->toDateString())->startOfDay();

        $payments = Payment::with(['invoice.client', 'invoice.visit.agent', 'invoice.visit.agents'])
            ->whereHas('invoice')
            ->whereDate('payment_date', $date)
            ->orderBy('created_at')
            ->get();

        $byMethod = $payments->groupBy('method')
            ->map(fn ($group) => ['count' => $group->count(), 'total' => (float) $group->sum('amount')])
            ->sortByDesc('total');

        $byPayer = $payments->groupBy('payer')->map(fn ($group) => (float) $group->sum('amount'));

        return view('payments.daily', [
            'date' => $date,
            'payments' => $payments,
            'byMethod' => $byMethod,
            'byPayer' => $byPayer,
            'total' => (float) $payments->sum('amount'),
            'printMode' => $request->boolean('imprimer'),
        ]);
    }

    public function store(Request $request, Invoice $invoice)
    {
        // Normalisation du montant saisi
        $amount = str_replace(
            [' ', "\u{00A0}"],
            '',
            trim((string) $request->input('amount'))
        );

        if (str_contains($amount, ',')) {
            $amount = str_replace('.', '', $amount);
            $amount = str_replace(',', '.', $amount);
        }

        $request->merge(['amount' => $amount]);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'method' => 'required|in:especes,virement,mobile_money,cheque,carte',
            'payer' => 'required|in:assurance,patient',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        app(PaymentRecorder::class)->record($invoice, $validated);

        return back()->with('success', 'Paiement enregistré avec succès.');
    }

    public function destroy(Invoice $invoice, Payment $payment)
    {
        $payment->delete();

        // Recalculer le montant réglé pour que l'état (payée / partielle / impayée) reste exact.
        $paidAmount = (float) $invoice->payments()->sum('amount');

        $invoice->paid_amount = $paidAmount;

        if ($paidAmount >= (float) $invoice->total - 0.01 && (float) $invoice->total > 0) {
            $invoice->status = 'payee';
            $invoice->payment_status = 'payee';
        } elseif ($paidAmount > 0) {
            $invoice->status = 'partiel';
            $invoice->payment_status = 'acompte';
        } elseif (in_array($invoice->status, ['payee', 'partiel'])) {
            $invoice->status = 'envoyee';
            $invoice->payment_status = 'a_credit';
        } else {
            $invoice->payment_status = 'a_credit';
        }

        $invoice->save();

        return back()->with('success', 'Paiement supprimé.');
    }
}
