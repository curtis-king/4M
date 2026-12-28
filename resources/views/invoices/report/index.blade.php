@php
    $money = fn ($value) => number_format((float) $value, 0, ',', ' ');
    $fmtRate = fn ($value) => $value !== null
        ? rtrim(rtrim(number_format((float) $value, 2, ',', ' '), '0'), ',')
        : null;
    $type = $report['recipient']->type ?? null;
    $ticketLabels = [
        'payee' => 'Payé',
        'partiel' => 'Partiel',
        'impaye' => 'Impayé',
        'sans_objet' => 'Sans objet',
    ];
    $input = 'mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm';
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Relevé des prestations" subtitle="Prestations de services d'un destinataire sur une période : factures déjà émises et génération de la facture des prestations non facturées.">
        </x-ui.page-header>
    </x-slot>

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl space-y-6">
            <x-flash />

            <div class="space-y-5 rounded-2xl bg-white p-6 shadow-card">
                <form id="report-filters" method="GET" action="{{ route('invoices.report.index') }}" class="space-y-5">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    <div class="md:col-span-2">
                        <label for="recipient_id" class="block text-sm font-medium text-gray-700">Destinataire *</label>
                        <select name="recipient_id" id="recipient_id" required class="{{ $input }}">
                            <option value="">— Sélectionner —</option>
                            @foreach (['assureur' => 'Assureurs', 'entreprise' => 'Entreprises', 'particulier' => 'Particuliers'] as $key => $label)
                                @if (isset($clients[$key]))
                                    <optgroup label="{{ $label }}">
                                        @foreach ($clients[$key] as $client)
                                            <option value="{{ $client->id }}" @selected((int) ($report['recipient']->id ?? 0) === $client->id)>{{ $client->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="report_start" class="block text-sm font-medium text-gray-700">Du *</label>
                        <input type="date" name="start_date" id="report_start" value="{{ $start }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label for="report_end" class="block text-sm font-medium text-gray-700">Au *</label>
                        <input type="date" name="end_date" id="report_end" value="{{ $end }}" required class="{{ $input }}">
                    </div>
                </div>
                <x-period-shortcuts start="report_start" end="report_end" />

                @if ($report)
                    @foreach ([
                        ['companies', 'Entreprises et clients assurés', $report['companies'], $report['selected_companies']],
                        ['beneficiaries', $type === 'assureur' ? 'Assurés' : 'Employés', $report['beneficiaries'], $report['selected_beneficiaries']],
                    ] as [$name, $legend, $options, $selected])
                        @if ($options)
                            <fieldset>
                                <legend class="text-sm font-medium text-gray-700">{{ $legend }} <span class="text-xs font-normal text-gray-400">— aucun choix : tous</span></legend>
                                <div class="mt-2 flex max-h-40 flex-wrap gap-2 overflow-y-auto">
                                    @foreach ($options as $key => $option)
                                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 py-1.5 text-sm">
                                            <input type="checkbox" name="{{ $name }}[]" value="{{ $key }}" @checked(in_array($key, $selected)) class="rounded border-gray-300">
                                            <span>{{ $option['label'] }}</span>
                                            <span class="text-xs text-gray-500">{{ $option['count'] }} · {{ $money($option['amount']) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                    @endforeach
                @endif

                <div>
                    <label for="billing" class="block text-sm font-medium text-gray-700">Prestations de services</label>
                    <select name="billing" id="billing" form="report-filters" class="{{ $input }}">
                        @foreach (['all' => 'Toutes', 'billed' => 'Déjà facturées', 'unbilled' => 'À facturer'] as $key => $label)
                            <option value="{{ $key }}" @selected(($report['billing'] ?? 'all') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </form>

            <div class="-mt-1 flex flex-wrap gap-2">
                <x-ui.button type="submit" form="report-filters" variant="secondary">Afficher</x-ui.button>
                @if ($report && $report['totals']['count'])
                    @if ($report['totals']['unbilled_count'] > 0)
                        @can('create invoice')
                            <form method="POST" action="{{ route('invoices.report.generate') }}" class="inline">
                                @csrf
                                <input type="hidden" name="recipient_id" value="{{ $report['recipient']->id }}">
                                <input type="hidden" name="start_date" value="{{ $start }}">
                                <input type="hidden" name="end_date" value="{{ $end }}">
                                <input type="hidden" name="billing" value="{{ $report['billing'] }}">
                                @foreach ($report['selected_companies'] as $companyId)
                                    <input type="hidden" name="companies[]" value="{{ $companyId }}">
                                @endforeach
                                @foreach ($report['selected_beneficiaries'] as $beneficiaryKey)
                                    <input type="hidden" name="beneficiaries[]" value="{{ $beneficiaryKey }}">
                                @endforeach
                                <button type="submit" class="btn btn-primary">Générer la facture ({{ $report['totals']['unbilled_count'] }})</button>
                            </form>
                        @endcan
                        <x-ui.button type="submit" form="report-filters" formaction="{{ route('invoices.report.print') }}" formtarget="_blank" variant="secondary">Imprimer l'aperçu</x-ui.button>
                    @else
                        <x-ui.button type="submit" form="report-filters" formaction="{{ route('invoices.report.print') }}" formtarget="_blank" variant="secondary">Imprimer le relevé</x-ui.button>
                    @endif
                @endif
            </div>

            @if ($report && $report['totals']['count'])
                @if ($report['totals']['unbilled_count'] > 0)
                    <p class="text-xs text-gray-500">
                        « Générer la facture » ne facture que les {{ $report['totals']['unbilled_count'] }} prestation(s) non facturée(s) affichée(s), soit {{ $money($report['totals']['unbilled']) }} FCFA ;
                        les prestations déjà facturées ne sont jamais reprises, ni dans la facture ni dans l'aperçu imprimé.
                    </p>
                @else
                    <p class="text-xs text-gray-500">
                        Toutes les prestations affichées sont déjà facturées : ce relevé permet de retrouver leurs factures et de l'imprimer.
                    </p>
                @endif
            @endif
        </div>

            @if ($report)
                <section class="overflow-hidden rounded-2xl bg-white shadow-card">
                    @if ($report['totals']['count'] === 0)
                        <p class="px-6 py-8 text-center text-sm text-gray-500">Aucune prestation de services ne correspond à ces choix.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                                    <tr>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Date</th>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Prestation de services</th>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Facture</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Montant</th>
                                        <th scope="col" class="px-4 py-2 text-center font-medium">Couv.</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Acompte (part patient)</th>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Ticket modérateur</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Net (part assureur)</th>
                                    </tr>
                                </thead>
                                @foreach ($report['groups'] as $company)
                                    @foreach ($company['beneficiaries'] as $beneficiary)
                                        <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                                            @foreach ($beneficiary['rows'] as $row)
                                                <tr>
                                                    <td class="whitespace-nowrap px-4 py-2">{{ $row['date']->format('d/m/Y') }}</td>
                                                    <td class="px-4 py-2">
                                                        {{ $row['label'] }}
                                                        @if ($row['beneficiary']->collective)<span class="block text-xs text-gray-500">{{ $row['assured_name'] }}</span>@endif
                                                    </td>
                                                    <td class="whitespace-nowrap px-4 py-2">
                                                        @if ($row['billed_by'])
                                                            <a href="{{ route('invoices.show', $row['billed_by_id']) }}" class="link">{{ $row['billed_by'] }}</a>
                                                            @if ($row['billed_by_certified'])
                                                                <span class="badge badge-success">Certifiée SFEC</span>
                                                            @else
                                                                <span class="badge badge-warning">À certifier</span>
                                                            @endif
                                                        @else
                                                            <span class="badge badge-warning">Non facturée</span>
                                                        @endif
                                                    </td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-right">{{ $money($row['total']) }}</td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-center">{{ $fmtRate($row['coverage_rate']) !== null ? $fmtRate($row['coverage_rate']).'%' : '—' }}</td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-right">{{ $row['insured'] && $row['patient_part'] > 0 ? '-'.$money($row['patient_part']) : '—' }}</td>
                                                    <td class="px-4 py-2">
                                                        @if ($row['insured'] && $row['patient_part'] > 0)
                                                            <span class="badge {{ $row['ticket_status'] === 'payee' ? 'badge-success' : ($row['ticket_status'] === 'partiel' ? 'badge-warning' : 'badge-danger') }}">{{ $ticketLabels[$row['ticket_status']] }}</span>
                                                            <span class="block text-xs text-gray-500">Encaissé {{ $money($row['ticket_paid']) }} · Reste {{ $money($row['ticket_remaining']) }} FCFA</span>
                                                            @if ($row['ticket_status'] === 'payee' && $row['ticket_payment_date'])
                                                                <span class="block text-xs text-gray-500">le {{ $row['ticket_payment_date']->format('d/m/Y') }}@if ($row['ticket_payment_method']) · {{ \App\Support\Ui::label($row['ticket_payment_method']) }}@endif</span>
                                                            @endif
                                                        @else
                                                            —
                                                        @endif
                                                    </td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-right font-medium">{{ $money($row['insured'] ? $row['insurer_part'] : $row['total']) }}</td>
                                                </tr>
                                            @endforeach
                                            <tr class="bg-gray-50 font-semibold">
                                                <th scope="rowgroup" colspan="3" class="px-4 py-2 text-left text-gray-800">
                                                    Sous-total {{ $type === 'assureur' && $company['name'] !== $beneficiary['name'] ? $company['name'].' — ' : '' }}{{ $beneficiary['name'] }}
                                                </th>
                                                <td class="whitespace-nowrap px-4 py-2 text-right">{{ $money($beneficiary['totals']['total']) }}</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-center">{{ $fmtRate($beneficiary['totals']['coverage_rate']) !== null ? $fmtRate($beneficiary['totals']['coverage_rate']).'%' : '—' }}</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-right">{{ $beneficiary['totals']['coverage_discount'] > 0 ? '-'.$money($beneficiary['totals']['coverage_discount']) : '—' }}</td>
                                                <td class="px-4 py-2 text-xs font-normal text-gray-600">
                                                    Dû {{ $money($beneficiary['totals']['ticket_due']) }} · Encaissé {{ $money($beneficiary['totals']['ticket_paid']) }} · Reste {{ $money($beneficiary['totals']['ticket_remaining']) }} FCFA
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-2 text-right">{{ $money($beneficiary['totals']['net']) }}</td>
                                            </tr>
                                        </tbody>
                                    @endforeach
                                @endforeach
                                <tfoot class="border-t-2 border-gray-300 font-semibold">
                                    <tr>
                                        <th scope="row" colspan="3" class="px-4 py-3 text-left">
                                            Total général — {{ $report['totals']['count'] }} prestation(s) de services
                                            <span class="block text-xs font-normal text-gray-600">
                                                {{ $report['totals']['billed_count'] }} facturée(s) : {{ $report['totals']['certified_count'] }} certifiée(s) SFEC · {{ $report['totals']['uncertified_count'] }} à certifier · {{ $report['totals']['unbilled_count'] }} non facturée(s)
                                            </span>
                                        </th>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">{{ $money($report['totals']['total']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-center">{{ $fmtRate($report['totals']['coverage_rate']) !== null ? $fmtRate($report['totals']['coverage_rate']).'%' : '—' }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">{{ $report['totals']['coverage_discount'] > 0 ? '-'.$money($report['totals']['coverage_discount']) : '—' }}</td>
                                        <td class="px-4 py-3 text-xs font-normal text-gray-600">
                                            Dû {{ $money($report['totals']['ticket_due']) }} · Encaissé {{ $money($report['totals']['ticket_paid']) }} · Reste {{ $money($report['totals']['ticket_remaining']) }} FCFA
                                            <span class="block">{{ $report['totals']['ticket_paid_count'] }} payé(s) · {{ $report['totals']['ticket_partial_count'] }} partiel(s) · {{ $report['totals']['ticket_unpaid_count'] }} impayé(s)</span>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">{{ $money($report['totals']['net']) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
