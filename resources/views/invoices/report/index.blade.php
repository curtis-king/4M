@php
    $money = fn ($value) => number_format((float) $value, 0, ',', ' ');
    $type = $report['recipient']->type ?? null;
    $input = 'mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm';
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Relevé détaillé" subtitle="Visites facturées ou non, à imprimer. Ce document n'est pas une facture et ne change aucun solde.">
            @can('create invoice')
                <x-slot name="actions">
                    <x-ui.button variant="secondary" :href="route('invoices.statement.create', array_filter(['recipient_id' => $report['recipient']->id ?? null, 'start_date' => $start, 'end_date' => $end]))">Générer une facture</x-ui.button>
                </x-slot>
            @endcan
        </x-ui.page-header>
    </x-slot>

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl space-y-6">
            <x-flash />

            <form method="GET" action="{{ route('invoices.report.index') }}" class="space-y-5 rounded-2xl bg-white p-6 shadow-card">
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

                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <label for="billing" class="block text-sm font-medium text-gray-700">Visites</label>
                        <select name="billing" id="billing" class="{{ $input }}">
                            @foreach (['all' => 'Toutes', 'billed' => 'Déjà facturées', 'unbilled' => 'Pas encore facturées'] as $key => $label)
                                <option value="{{ $key }}" @selected(($report['billing'] ?? 'all') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit" variant="secondary">Afficher</x-ui.button>
                        @if ($report && $report['totals']['count'])
                            <button type="submit" formaction="{{ route('invoices.report.print') }}" formtarget="_blank" class="btn btn-primary">Imprimer le relevé</button>
                        @endif
                    </div>
                </div>
            </form>

            @if ($report)
                <section class="overflow-hidden rounded-2xl bg-white shadow-card">
                    @if ($report['totals']['count'] === 0)
                        <p class="px-6 py-8 text-center text-sm text-gray-500">Aucune visite réalisée ne correspond à ces choix.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                                    <tr>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Date</th>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Prestation</th>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">Facture</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Montant complet</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Part assureur</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Part patient</th>
                                    </tr>
                                </thead>
                                @foreach ($report['groups'] as $company)
                                    @foreach ($company['beneficiaries'] as $beneficiary)
                                        <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                                            <tr class="bg-gray-50">
                                                <th scope="rowgroup" colspan="3" class="px-4 py-2 text-left font-semibold text-gray-800">
                                                    @if ($type === 'assureur' && $company['name'] !== $beneficiary['name']){{ $company['name'] }} — @endif{{ $beneficiary['name'] }}
                                                </th>
                                                <td class="whitespace-nowrap px-4 py-2 text-right font-medium">{{ $money($beneficiary['totals']['total']) }}</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-right font-medium">{{ $money($beneficiary['totals']['insurer_part']) }}</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-right font-medium">{{ $money($beneficiary['totals']['patient_part']) }}</td>
                                            </tr>
                                            @foreach ($beneficiary['rows'] as $row)
                                                <tr>
                                                    <td class="whitespace-nowrap px-4 py-2">{{ $row['date']->format('d/m/Y') }}</td>
                                                    <td class="px-4 py-2">{{ $row['label'] }}@if ($row['beneficiary']->collective)<span class="block text-xs text-gray-500">{{ $row['assured_name'] }}</span>@endif</td>
                                                    <td class="whitespace-nowrap px-4 py-2">@if ($row['billed_by']){{ $row['billed_by'] }}@else<span class="badge badge-warning">Non facturée</span>@endif</td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-right">{{ $money($row['total']) }}</td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-right">{{ $money($row['insurer_part']) }}</td>
                                                    <td class="whitespace-nowrap px-4 py-2 text-right">{{ $money($row['patient_part']) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @endforeach
                                @endforeach
                                <tfoot class="border-t-2 border-gray-300 font-semibold">
                                    <tr>
                                        <th scope="row" colspan="3" class="px-4 py-3 text-left">Total — {{ $report['totals']['count'] }} visite(s)</th>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">{{ $money($report['totals']['total']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">{{ $money($report['totals']['insurer_part']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">{{ $money($report['totals']['patient_part']) }}</td>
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
