@php
    $previous = $month->copy()->subMonthNoOverflow()->format('Y-m');
    $next = $month->copy()->addMonthNoOverflow()->format('Y-m');
    $label = ucfirst($month->locale('fr')->isoFormat('MMMM YYYY'));
    $total = $insurers->sum('amount') + $companies->sum('amount');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-ink-900">À facturer — {{ $label }}</h2>
                <p class="mt-0.5 text-sm text-ink-500">Factures assureur / entreprise à préparer pour la période.</p>
            </div>
            <nav aria-label="Changer de mois" class="inline-flex items-center gap-1">
                <a href="{{ route('invoices.to-bill', ['month' => $previous]) }}" class="btn btn-secondary btn-sm" aria-label="Mois précédent">‹</a>
                <form method="GET" class="inline">
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()"
                        aria-label="Mois" class="rounded-lg border-gray-300 py-1.5 text-sm shadow-sm">
                </form>
                <a href="{{ route('invoices.to-bill', ['month' => $next]) }}" class="btn btn-secondary btn-sm" aria-label="Mois suivant">›</a>
            </nav>
        </div>
    </x-slot>

    <div class="py-6">
    <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
        @if ($unbilledVisits > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-warning/30 bg-warning-soft px-5 py-4 text-sm">
                <p class="text-ink-800">
                    <strong>{{ $unbilledVisits }} {{ $unbilledVisits > 1 ? 'visites réalisées n\'ont' : 'visite réalisée n\'a' }} pas encore de facture de visite</strong>
                    sur la période : elles n'apparaîtront ici qu'une fois facturées.
                </p>
                <a href="{{ route('visits.index', ['billing' => 'a_facturer', 'date_from' => $start, 'date_to' => $end]) }}" class="btn btn-secondary btn-sm">Voir ces visites</a>
            </div>
        @endif

        @foreach ([['Assureurs', 'Part assurance', $insurers, 'Aucun assureur à facturer sur la période.'], ['Entreprises non assurées', 'Montant', $companies, 'Aucune entreprise à facturer sur la période.']] as [$title, $amountLabel, $rows, $empty])
            <section class="overflow-hidden rounded-2xl bg-white shadow-card">
                <header class="flex items-center justify-between border-b border-ink-100 px-5 py-4">
                    <h3 class="text-base font-semibold text-ink-900">{{ $title }}</h3>
                    <span class="text-sm text-ink-500">{{ \App\Support\Ui::money($rows->sum('amount')) }} FCFA</span>
                </header>
                @if ($rows->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-ink-400">{{ $empty }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-ink-25 text-left text-xs font-medium uppercase text-ink-500">
                                <tr>
                                    <th class="px-5 py-3">Destinataire</th>
                                    <th class="px-5 py-3">Visites</th>
                                    <th class="hidden px-5 py-3 md:table-cell">Du — au</th>
                                    <th class="px-5 py-3 text-right">{{ $amountLabel }}</th>
                                    <th class="px-5 py-3"><span class="sr-only">Action</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100">
                                @foreach ($rows as $row)
                                    <tr>
                                        <td class="px-5 py-3 font-medium text-ink-900">{{ $row['recipient']->name }}</td>
                                        <td class="px-5 py-3 tabular-nums text-ink-700">{{ $row['count'] }}</td>
                                        <td class="hidden px-5 py-3 text-ink-500 md:table-cell">
                                            {{ \Carbon\Carbon::parse($row['first_date'])->format('d/m/Y') }} — {{ \Carbon\Carbon::parse($row['last_date'])->format('d/m/Y') }}
                                        </td>
                                        <td class="px-5 py-3 text-right font-semibold tabular-nums text-ink-900">{{ \App\Support\Ui::money($row['amount']) }} FCFA</td>
                                        <td class="px-5 py-3 text-right">
                                            <a href="{{ route('invoices.statement.create', ['recipient_id' => $row['recipient']->id, 'start_date' => $start, 'end_date' => $end, 'visit_invoice_ids' => $row['invoice_ids']]) }}"
                                                class="btn btn-primary btn-sm whitespace-nowrap">Préparer la facture</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach

        <p class="text-right text-sm text-ink-500">
            Total à facturer sur la période : <strong class="text-ink-900">{{ \App\Support\Ui::money($total) }} FCFA</strong>
        </p>
    </div>
    </div>
</x-app-layout>
