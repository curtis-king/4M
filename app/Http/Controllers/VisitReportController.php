<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Services\VisitReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Relevé détaillé des visites, sans valeur de facture (doc/facturation-flexible.md). */
class VisitReportController extends Controller
{
    public function __construct(private VisitReportService $reports) {}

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

        return view('invoices.report.print', [
            'company' => CompanySetting::instance(),
            'start' => Carbon::parse($filters['start_date']),
            'end' => Carbon::parse($filters['end_date']),
            'report' => $report,
            'printIp' => $request->ip(),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: ?array<string, mixed>} */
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
}
