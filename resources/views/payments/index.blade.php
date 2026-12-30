<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center gap-3 flex-wrap">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Encaissements</h2>
            <div class="flex items-center gap-2">
                @can('export financial data')
                <a href="{{ route('finance.exports') }}" class="btn btn-secondary">
                    Export Sage
                </a>
                @endcan
                <a href="{{ route('invoices.index') }}" class="btn btn-secondary">
                    Factures
                </a>
            </div>
        </div>
    </x-slot>

    @php
        $methodLabels = [
            'especes' => 'Espèces',
            'virement' => 'Virement',
            'mobile_money' => 'Mobile Money',
            'cheque' => 'Chèque',
            'carte' => 'Carte',
        ];
        $payerLabels = ['assurance' => 'Assurance', 'patient' => 'Patient'];
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash class="mb-4" />

            {{-- KPIs --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="text-2xl font-bold text-gray-900">{{ number_format($totalCollected, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></div>
                    <div class="mt-1 text-sm text-gray-500">Total encaissé</div>
                    <div class="mt-1 text-xs text-gray-400">{{ $nbPayments }} paiement(s)</div>
                </div>
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="text-2xl font-bold text-info">{{ number_format(($byPayer['assurance'] ?? 0), 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></div>
                    <div class="mt-1 text-sm text-gray-500">Part assurance</div>
                    <div class="mt-1 text-xs text-gray-400">Mouvements de l'assurance</div>
                </div>
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="text-2xl font-bold text-patient">{{ number_format(($byPayer['patient'] ?? 0), 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></div>
                    <div class="mt-1 text-sm text-gray-500">Part patient</div>
                    <div class="mt-1 text-xs text-gray-400">Ticket modérateur</div>
                </div>
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="text-2xl font-bold text-brand-700">{{ number_format($nbPayments > 0 ? $totalCollected / $nbPayments : 0, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></div>
                    <div class="mt-1 text-sm text-gray-500">Montant moyen / paiement</div>
                    <div class="mt-1 text-xs text-gray-400">Sur la période filtrée</div>
                </div>
            </div>

            {{-- Filtres --}}
            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <form method="GET" class="flex flex-wrap gap-3">
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="N° facture, bon, client..."
                            class="flex-1 min-w-[200px] rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        <input type="date" name="date_from" placeholder="Du jj/mm/aaaa" value="{{ request('date_from') }}" class="rounded-lg border-gray-300 shadow-sm text-sm" title="Date début">
                        <input type="date" name="date_to" placeholder="Au jj/mm/aaaa" value="{{ request('date_to') }}" class="rounded-lg border-gray-300 shadow-sm text-sm" title="Date fin">
                        <select name="method" class="rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">Tous les moyens</option>
                            @foreach ($methodLabels as $val => $label)
                                <option value="{{ $val }}" {{ request('method') === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="payer" class="rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">Payé par tous</option>
                            @foreach ($payerLabels as $val => $label)
                                <option value="{{ $val }}" {{ request('payer') === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="status" aria-label="Statut de la facture" class="rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">Tous les statuts de facture</option>
                            @foreach (['brouillon' => 'Brouillon', 'envoyee' => 'Envoyée', 'payee' => 'Payée', 'partiel' => 'Partiel', 'annulee' => 'Annulée'] as $val => $label)
                                <option value="{{ $val }}" {{ request('status') === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="client_id" class="rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">Tous les clients</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}" {{ request('client_id') == $client->id ? 'selected' : '' }}>{{ $client->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary">Filtrer</button>
                        @if (request()->hasAny(['search', 'date_from', 'date_to', 'method', 'payer', 'status', 'client_id']))
                            <a href="{{ route('payments.index') }}" class="btn btn-ghost">Réinitialiser</a>
                        @endif
                    </form>
                </div>
            </div>

            {{-- Stats --}}
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                <div class="rounded-2xl bg-white p-6 shadow-card xl:col-span-2">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-ink-900">Évolution des encaissements</h3>
                            <p class="text-xs text-gray-400">{{ $chart['granularity'] === 'day' ? 'Jour par jour' : 'Mois par mois' }} (période filtrée)</p>
                        </div>
                        @if ($chart['labels'])
                            <div class="flex items-center gap-3 text-xs text-ink-600">
                                <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-sm" style="background:#17854F"></span>Patients</span>
                                <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-sm" style="background:#2F6FB5"></span>Assurances</span>
                            </div>
                        @endif
                    </div>
                    @if ($chart['labels'])
                        <div class="mt-4 h-56">
                            <canvas id="paymentsChart" role="img" aria-label="Encaissements {{ $chart['granularity'] === 'day' ? 'par jour' : 'par mois' }}, patients et assurances"></canvas>
                        </div>
                    @else
                        <div class="mt-4 flex h-56 items-center justify-center rounded-xl bg-ink-25 text-sm text-ink-600">
                            Aucun encaissement sur cette période.
                        </div>
                    @endif
                </div>
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <h3 class="text-sm font-semibold text-ink-900">Répartition par payeur</h3>
                    <p class="text-xs text-gray-400">Période filtrée</p>
                    @php $payerTotal = array_sum($chart['byPayer']); @endphp
                    @if ($payerTotal > 0)
                        <div class="mt-3 flex h-3 overflow-hidden rounded-full bg-ink-100" role="img"
                            aria-label="Patients {{ round($chart['byPayer']['Patients'] / $payerTotal * 100) }} %, assurances {{ round($chart['byPayer']['Assurances'] / $payerTotal * 100) }} %">
                            <div style="width: {{ $chart['byPayer']['Patients'] / $payerTotal * 100 }}%; background:#17854F"></div>
                            <div style="width: {{ $chart['byPayer']['Assurances'] / $payerTotal * 100 }}%; background:#2F6FB5"></div>
                        </div>
                        <div class="mt-2 space-y-1 text-sm">
                            @foreach ($chart['byPayer'] as $label => $amount)
                                <div class="flex items-center justify-between">
                                    <span class="inline-flex items-center gap-1.5 text-gray-600"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $label === 'Patients' ? '#17854F' : '#2F6FB5' }}"></span>{{ $label }}</span>
                                    <span class="font-medium text-gray-900">{{ number_format($amount, 0, ',', ' ') }} FCFA <span class="text-xs text-gray-400">({{ round($amount / $payerTotal * 100) }} %)</span></span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-4 text-sm text-gray-400">Aucun encaissement.</p>
                    @endif

                    <h3 class="mt-6 text-sm font-semibold text-ink-900">Répartition par moyen</h3>
                    @if ($byMethod)
                    <div class="mt-4 space-y-2">
                        @foreach ($byMethod as $key => $m)
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-gray-600">{{ $methodLabels[$key] ?? $key }}</span>
                                <span class="font-medium text-gray-900">
                                    {{ $m['nb'] }} · {{ number_format($m['total'], 0, ',', ' ') }} FCFA
                                </span>
                            </div>
                        @endforeach
                    </div>
                    @else
                        <p class="mt-4 text-sm text-gray-400">Aucun encaissement.</p>
                    @endif
                </div>
            </div>

            {{-- Tableau --}}
            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-100">
                        <thead class="bg-ink-25">
                            <tr>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Date</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">N° Facture</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Client</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Moyen</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Payé par</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Référence</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Montant</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Reste facture</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-ink-100">
                            @forelse ($payments as $payment)
                                @php $invoice = $payment->invoice; @endphp
                                <tr class="hover:bg-ink-25">
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-900 font-medium">{{ $payment->payment_date->format('d/m/Y') }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="link text-sm">{{ $invoice->number }}</a>
                                        @if ($invoice->is_statement)
                                            <span class="badge badge-neutral ml-1">Mensuelle</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-ink-600">{{ $invoice->recipient_name }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-600">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-teal-50 text-teal-700">
                                            {{ $methodLabels[$payment->method] ?? $payment->method }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-600">{{ $payerLabels[$payment->payer] ?? $payment->payer }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-600">{{ $payment->reference ?? '—' }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-right font-medium {{ $payment->amount < 0 ? 'text-danger' : 'text-success' }}">
                                        @if ($payment->amount < 0)<span class="block text-xs font-normal">Remboursement</span>@endif
                                        {{ number_format($payment->amount, 0, ',', ' ') }}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-right {{ $invoice->amountDue > 0 ? 'text-danger' : 'text-gray-400' }}">
                                        {{ number_format(max(0, $invoice->amountDue), 0, ',', ' ') }}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-right text-sm">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="link">Voir</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-6 py-12 text-center text-gray-500">Aucun paiement trouvé.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-4">{{ $payments->links() }}</div>
            </div>

            {{-- Factures non soldées --}}
            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-ink-900">Factures non soldées (restes à payer)</h3>
                    <span class="text-xs text-gray-400">Inclut les factures sans aucun paiement enregistré</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-100">
                        <thead class="bg-ink-25">
                            <tr>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">N° Facture</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Client</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Statut</th>
                                <th class="px-3 py-3 text-left text-xs font-medium text-ink-600 uppercase">Échéance</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Total</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Payé</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Reste</th>
                                <th class="px-3 py-3 text-right text-xs font-medium text-ink-600 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-ink-100">
                            @forelse ($unpaidInvoices as $invoice)
                                <tr class="hover:bg-ink-25">
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="link text-sm">{{ $invoice->number }}</a>
                                        @if ($invoice->is_statement)
                                            <span class="badge badge-neutral ml-1">Mensuelle</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-ink-600">{{ $invoice->recipient_name }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm">
                                        <x-ui.status :value="$invoice->status" />
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm {{ $invoice->due_date?->lt(now()->startOfDay()) ? 'text-danger font-medium' : 'text-gray-600' }}">
                                        {{ $invoice->due_date?->format('d/m/Y') }}
                                        @if ($invoice->due_date?->lt(now()->startOfDay()))
                                            <span class="ml-1 text-xs">Échue</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-right text-gray-600">{{ number_format($invoice->total, 0, ',', ' ') }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-right text-gray-500">{{ number_format($invoice->paid_amount, 0, ',', ' ') }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-right font-semibold text-danger">{{ number_format($invoice->amountDue, 0, ',', ' ') }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-right text-sm">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="link">Voir</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-12 text-center text-gray-500">Aucune facture non soldée.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-4">{{ $unpaidInvoices->links() }}</div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const chart = @json($chart);
            const canvas = document.getElementById('paymentsChart');
            if (!canvas || !chart.labels.length) return;
            const fmt = (v) => Number(v).toLocaleString('fr-FR');
            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: chart.labels,
                    datasets: [
                        { label: 'Patients', data: chart.patient, backgroundColor: '#17854F', borderRadius: 3, maxBarThickness: 36 },
                        { label: 'Assurances', data: chart.insurer, backgroundColor: '#2F6FB5', borderRadius: 3, maxBarThickness: 36 },
                    ],
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: (c) => c.dataset.label + ' : ' + fmt(c.parsed.y) + ' FCFA' } },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false }, ticks: { color: '#5E6661', autoSkip: true, maxRotation: 0 } },
                        y: { stacked: true, beginAtZero: true, grid: { color: '#ECEEEC' }, ticks: { color: '#5E6661', callback: fmt } },
                    },
                },
            });
        });
    </script>
</x-app-layout>