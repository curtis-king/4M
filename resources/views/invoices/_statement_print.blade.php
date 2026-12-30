@php
    $statementGroups = $invoice->items->groupBy(fn ($item) => $item->company_name ?: 'Divers');
    $amountSpan = 2 + (int) $template->shows('col_rate') + (int) $template->shows('col_deposit');
@endphp

@foreach ($statementGroups as $company => $items)
    <div class="statement-company">
        <div class="statement-company-title">{{ $company }} <span class="muted">· {{ $items->count() }} prestation{{ $items->count() > 1 ? 's' : '' }}</span></div>
        <table class="items">
            <thead>
                <tr>
                    <th>{{ $template->label('col_assured') }}</th>
                    <th>{{ $template->label('col_service', 'Objet / prestation') }}</th>
                    @if ($invoice->preauthorization_code)
                        <th>Code pré-auto</th>
                    @endif
                    <th class="right">{{ $template->label('col_amount') }}</th>
                    @if ($template->shows('col_rate'))<th class="center">{{ $template->label('col_rate') }}</th>@endif
                    @if ($template->shows('col_deposit'))<th class="right">{{ $template->label('col_deposit') }}</th>@endif
                    <th class="right">{{ $template->label('col_net') }}</th>
                </tr>
            </thead>
            <tbody>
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
                        <tr>
                            @if ($loop->first)
                                <td rowspan="{{ $assuredItems->count() }}" style="vertical-align: top;">{{ $assured !== '' ? $assured : '—' }}</td>
                            @endif
                            <td>
                                @php
                                    $sourceVisit = $item->sourceVisit;
                                    $designations = $sourceVisit?->examLines?->filter(fn ($l) => $l->designation !== '');
                                @endphp
                                @if ($sourceVisit?->objet)
                                    <strong>{{ $sourceVisit->objet }}</strong><br>
                                @endif
                                @if ($designations && $designations->isNotEmpty())
                                    @foreach ($designations as $line)
                                        {{ $line->designation }} @if ($line->service?->code)<span class="muted">({{ $line->service->code }})</span>@endif @if ((float) $line->quantity > 1)<span class="muted">× {{ number_format((float) $line->quantity, 0, ',', ' ') }}</span>@endif<br>
                                    @endforeach
                                @else
                                    {{ $item->description }}<br>
                                @endif
                                @if ($sourceVisit?->id && $sourceVisit->visit_date && $template->shows('col_date'))
                                    <span class="muted">{{ $sourceVisit->visit_date->format('d/m/Y') }}</span>
                                @endif
                            </td>
                            @if ($invoice->preauthorization_code)
                                <td>{{ $invoice->preauthorization_code }}</td>
                            @endif
                            <td class="right">{{ number_format($lineFull, 0, ',', ' ') }}</td>
                            @if ($template->shows('col_rate'))<td class="center">{{ $item->coverage_rate !== null ? number_format((float) $item->coverage_rate, 0, ',', ' ').'%' : '—' }}</td>@endif
                            @if ($template->shows('col_deposit'))
                            <td class="right">
                                @if ($lineCoverageDiscount > 0)
                                    -{{ number_format($lineCoverageDiscount, 0, ',', ' ') }}
                                    @if ($item->coverage_discount_rate !== null)
                                        <div class="muted">{{ rtrim(rtrim(number_format((float) $item->coverage_discount_rate, 2, ',', ' '), '0'), ',') }}%</div>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            @endif
                            <td class="right"><strong>{{ number_format($lineNet, 0, ',', ' ') }}</strong></td>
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
                <tr>
                    <td colspan="{{ $invoice->preauthorization_code ? 3 : 2 }}">{{ $template->label('subtotal') }} {{ $company }}</td>
                    <td class="right">{{ number_format($groupFull, 0, ',', ' ') }}</td>
                    @if ($template->shows('col_rate'))<td></td>@endif
                    @if ($template->shows('col_deposit'))<td class="right">{{ round($groupCoverage) > 0 ? '-'.number_format($groupCoverage, 0, ',', ' ') : '—' }}</td>@endif
                    <td class="right">{{ number_format($groupIns, 0, ',', ' ') }}</td>
                </tr>
                @if ($template->shows('deposit_line'))
                <tr>
                    <td colspan="{{ $invoice->preauthorization_code ? 3 : 2 }}"><strong>{{ $template->label('col_deposit') }}</strong></td>
                    <td colspan="{{ $amountSpan }}" class="right">
                        <strong>{{ number_format($groupCoverage, 0, ',', ' ') }}</strong>
                        @if ($coverageRate !== null)
                            — Taux : {{ $fmtRate($coverageRate) }}%
                        @endif
                        @if ($insRate !== null)
                            <span class="muted">(Taux assurance : {{ $fmtRate($insRate) }}%)</span>
                        @endif
                    </td>
                </tr>
                @endif
            </tfoot>
        </table>
    </div>
@endforeach
