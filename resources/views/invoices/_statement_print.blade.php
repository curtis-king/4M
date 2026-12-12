@php
    $statementGroups = $invoice->items->groupBy(fn ($item) => $item->company_name ?: 'Divers');
@endphp

@foreach ($statementGroups as $company => $items)
    <div class="statement-company">
        <div class="statement-company-title">{{ $company }} <span class="muted">· {{ $items->count() }} prestation{{ $items->count() > 1 ? 's' : '' }}</span></div>
        <table class="items">
            <thead>
                <tr>
                    <th>Assuré</th>
                    <th>Objet / prestation</th>
                    @if ($invoice->preauthorization_code)
                        <th>Code pré-auto</th>
                    @endif
                    <th class="right">Montant complet</th>
                    <th class="center">Couv.</th>
                    <th class="right">Part assureur</th>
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
                                @if ($sourceVisit?->id && $sourceVisit->visit_date)
                                    <span class="muted">{{ $sourceVisit->visit_date->format('d/m/Y') }}</span>
                                @endif
                            </td>
                            @if ($invoice->preauthorization_code)
                                <td>{{ $invoice->preauthorization_code }}</td>
                            @endif
                            <td class="right">{{ number_format($item->net_amount, 0, ',', ' ') }}</td>
                            <td class="center">{{ $item->coverage_rate !== null ? number_format((float) $item->coverage_rate, 0, ',', ' ').'%' : '—' }}</td>
                            <td class="right"><strong>{{ number_format($item->insurance_part, 0, ',', ' ') }}</strong></td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
            <tfoot>
                @php
                    $groupNet = (float) $items->sum('net_amount');
                    $groupIns = (float) $items->sum('insurance_part');
                    $groupAcompte = $groupNet - $groupIns;
                    $insRate = $groupNet > 0 ? round($groupIns / $groupNet * 100, 2) : null;
                    $acompteRate = $groupNet > 0 ? round($groupAcompte / $groupNet * 100, 2) : null;
                    $fmtRate = fn ($v) => $v !== null ? rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',') : null;
                @endphp
                <tr>
                    <td colspan="{{ $invoice->preauthorization_code ? 3 : 2 }}">Sous-total {{ $company }}</td>
                    <td class="right">{{ number_format($groupNet, 0, ',', ' ') }}</td>
                    <td></td>
                    <td class="right">{{ number_format($groupIns, 0, ',', ' ') }}</td>
                </tr>
                <tr>
                    <td colspan="{{ $invoice->preauthorization_code ? 3 : 2 }}"><strong>Acompte client</strong></td>
                    <td colspan="3" class="right">
                        <strong>{{ number_format($groupAcompte, 0, ',', ' ') }}</strong>
                        @if ($acompteRate !== null)
                            — Taux acompte : {{ $fmtRate($acompteRate) }}%
                        @endif
                        @if ($insRate !== null)
                            <span class="muted">(Taux assurance : {{ $fmtRate($insRate) }}%)</span>
                        @endif
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
@endforeach