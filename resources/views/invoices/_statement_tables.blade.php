@php
    $canFin = auth()->user()->can('view financial data');
    $statementGroups = $invoice->items->groupBy(fn ($item) => $item->company_name ?: 'Divers');
@endphp

<div class="space-y-5">
    @foreach ($statementGroups as $company => $items)
        <div>
            <h4 class="text-sm font-semibold text-gray-700 mb-2">{{ $company }}</h4>
            <div class="overflow-x-auto border border-gray-200 rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Assuré</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Objet / prestation</th>
                            @if ($invoice->preauthorization_code)
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Code pré-auto</th>
                            @endif
                            @if ($canFin)
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Couv.</th>
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Acompte (part patient)</th>
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Net (part assureur)</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @php
                            $assuredGroups = $items
                                ->sortBy(fn ($item) => mb_strtolower($item->assured_name ?: 'zzz'))
                                ->groupBy(fn ($item) => $item->assured_name ?: '');
                        @endphp
                        @foreach ($assuredGroups as $assured => $assuredItems)
                            @foreach ($assuredItems as $item)
                                @php
                                    $lineFull = round((float) $item->quantity * (float) $item->unit_price, 2);
                                    $lineNet = ((float) $item->coverage_discount_amount > 0 || $item->coverage_discount_rate !== null)
                                        ? (float) $item->net_amount
                                        : ((float) $item->insurance_part > 0 ? (float) $item->insurance_part : (float) $item->net_amount);
                                    $lineCoverageDiscount = (float) $item->coverage_discount_amount > 0
                                        ? (float) $item->coverage_discount_amount
                                        : max(0, round($lineFull - (float) $item->discount_amount - $lineNet, 2));
                                @endphp
                                <tr class="hover:bg-gray-50">
                                    @if ($loop->first)
                                        <td rowspan="{{ $assuredItems->count() }}" class="px-4 py-2 align-top text-gray-900 whitespace-nowrap border-r border-gray-100">
                                            @if ($assured !== '')
                                                @php $firstVisit = $assuredItems->first()->sourceVisit; @endphp
                                                <a href="{{ $firstVisit?->id ? route('visits.show', $firstVisit) : '#' }}"
                                                    class="font-medium text-gray-900 hover:text-blue-600">{{ $assured }}</a>
                                            @else
                                                —
                                            @endif
                                        </td>
                                    @endif
                                    <td class="px-4 py-2">
                                        @php
                                            $sourceVisit = $item->sourceVisit;
                                            $designations = $sourceVisit?->examLines?->filter(fn ($l) => $l->designation !== '');
                                        @endphp
                                        @if ($sourceVisit?->objet)
                                            <div class="font-medium text-gray-900">{{ $sourceVisit->objet }}</div>
                                        @endif
                                        @if ($designations && $designations->isNotEmpty())
                                            <ul class="space-y-0.5">
                                                @foreach ($designations as $line)
                                                    <li class="text-gray-700">
                                                        {{ $line->designation }}
                                                        @if ($line->service?->code)<span class="text-xs text-gray-400">({{ $line->service->code }})</span>@endif
                                                        @if ((float) $line->quantity > 1)<span class="text-xs text-gray-400">× {{ number_format((float) $line->quantity, 0, ',', ' ') }}</span>@endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <div>{{ $item->description }}</div>
                                        @endif
                                        @if ($sourceVisit?->id && $sourceVisit->visit_date)
                                            <div class="text-xs text-gray-400">{{ $sourceVisit->visit_date->format('d/m/Y') }}</div>
                                        @endif
                                    </td>
                                    @if ($invoice->preauthorization_code)
                                        <td class="px-4 py-2 font-medium text-gray-900 whitespace-nowrap">{{ $invoice->preauthorization_code }}</td>
                                    @endif
                                    @if ($canFin)
                                        <td class="px-4 py-2 text-right text-gray-600">{{ number_format($lineFull, 0, ',', ' ') }}</td>
                                        <td class="px-4 py-2 text-right text-gray-600">{{ $item->coverage_rate !== null ? number_format((float) $item->coverage_rate, 0, ',', ' ').'%' : '—' }}</td>
                                        <td class="px-4 py-2 text-right text-blue-700">
                                            @if ($lineCoverageDiscount > 0)
                                                -{{ number_format($lineCoverageDiscount, 0, ',', ' ') }}
                                                @if ($item->coverage_discount_rate !== null)
                                                    <div class="text-xs text-gray-400">{{ rtrim(rtrim(number_format((float) $item->coverage_discount_rate, 2, ',', ' '), '0'), ',') }}%</div>
                                                @endif
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-right font-medium text-gray-900">{{ number_format($lineNet, 0, ',', ' ') }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                    <tfoot>
                        @php
                            $groupFull = 0.0;
                            $groupIns = 0.0;
                            $groupCoverage = 0.0;
                            foreach ($items as $item) {
                                $lineFull = round((float) $item->quantity * (float) $item->unit_price, 2);
                                $lineNet = ((float) $item->coverage_discount_amount > 0 || $item->coverage_discount_rate !== null)
                                    ? (float) $item->net_amount
                                    : ((float) $item->insurance_part > 0 ? (float) $item->insurance_part : (float) $item->net_amount);
                                $lineCoverageDiscount = (float) $item->coverage_discount_amount > 0
                                    ? (float) $item->coverage_discount_amount
                                    : max(0, round($lineFull - (float) $item->discount_amount - $lineNet, 2));
                                $groupFull += $lineFull;
                                $groupIns += $lineNet;
                                $groupCoverage += $lineCoverageDiscount;
                            }
                            $insRate = $groupFull > 0 ? round($groupIns / $groupFull * 100, 2) : null;
                            $coverageRate = $groupFull > 0 ? round($groupCoverage / $groupFull * 100, 2) : null;
                            $fmtRate = fn ($v) => $v !== null ? rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',') : null;
                        @endphp
                        <tr class="bg-gray-50">
                            <td colspan="{{ $invoice->preauthorization_code ? 3 : 2 }}" class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Sous-total {{ $company }}</td>
                            @if ($canFin)
                                <td class="px-4 py-2 text-right font-semibold text-gray-900">{{ number_format($groupFull, 0, ',', ' ') }}</td>
                                <td class="px-4 py-2"></td>
                                <td class="px-4 py-2 text-right font-semibold text-blue-700">{{ round($groupCoverage) > 0 ? '-'.number_format($groupCoverage, 0, ',', ' ') : '—' }}</td>
                                <td class="px-4 py-2 text-right font-semibold text-gray-900">{{ number_format($groupIns, 0, ',', ' ') }}</td>
                            @endif
                        </tr>
                        @if ($canFin)
                        <tr class="bg-amber-50/60">
                            <td colspan="{{ $invoice->preauthorization_code ? 3 : 2 }}" class="px-4 py-2 text-right text-xs font-medium text-amber-800 uppercase">Acompte (part patient)</td>
                            <td colspan="4" class="px-4 py-2 text-right text-sm font-semibold text-amber-800">
                                {{ number_format($groupCoverage, 0, ',', ' ') }} FCFA
                                @if ($coverageRate !== null)
                                    <span class="font-medium">— Taux : {{ $fmtRate($coverageRate) }}%</span>
                                @endif
                                @if ($insRate !== null)
                                    <span class="text-gray-600 font-normal">(Taux assurance : {{ $fmtRate($insRate) }}%)</span>
                                @endif
                            </td>
                        </tr>
                        @endif
                    </tfoot>
                </table>
            </div>
        </div>
    @endforeach
</div>
