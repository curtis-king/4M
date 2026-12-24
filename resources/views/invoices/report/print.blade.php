@php
    $recipient = $report['recipient'];
    $totals = $report['totals'];
    $money = fn ($value) => number_format((float) $value, 0, ',', ' ');
    $amountLabel = ['assureur' => 'part assureur', 'particulier' => 'part patient'][$recipient->type] ?? 'montant complet';
    $chosen = fn (string $list, string $selected) => collect($report[$list])->only($report[$selected])->pluck('label')->implode(', ');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Relevé détaillé — {{ $recipient->name }}</title>
    <style>
        @page { size: A4; margin: 11mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #172033; font: 10px/1.35 Arial, Helvetica, sans-serif; }
        .sheet { width: 100%; max-width: 190mm; margin: 0 auto; }
        .toolbar { padding: 16px; text-align: center; background: #f3f4f6; }
        .toolbar button { border: 0; border-radius: 6px; padding: 9px 18px; color: #fff; background: #17854F; font-weight: bold; cursor: pointer; }
        .brand { display: grid; grid-template-columns: 125px 1fr 145px 55px; gap: 12px; align-items: center; border-bottom: 2px solid #14532d; padding: 0 0 10px; }
        .logo { max-height: 55px; max-width: 115px; object-fit: contain; }
        .logo-badge { max-height: 48px; max-width: 50px; object-fit: contain; }
        .company-name { margin: 0 0 3px; color: #14532d; font-size: 16px; letter-spacing: .2px; text-transform: uppercase; }
        .company-details { color: #4b5563; font-size: 8.5px; }
        .document-title { border: 1px solid #14532d; text-align: center; padding: 8px 6px; color: #14532d; font-size: 14px; font-weight: 800; }
        .document-title small { display: block; margin-top: 3px; color: #374151; font-size: 8px; font-weight: normal; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; margin-top: 10px; border: 1px solid #94a3b8; }
        .meta > div { padding: 7px 9px; }
        .meta > div + div { border-left: 1px solid #94a3b8; }
        .label { display: block; color: #475569; font-size: 8px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .value { display: block; margin-top: 2px; font-size: 10px; font-weight: 700; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        .items { margin-top: 12px; border: 1px solid #64748b; }
        .items th { padding: 6px 5px; color: #fff; background: #14532d; border: 1px solid #64748b; font-size: 8px; letter-spacing: .25px; text-align: left; text-transform: uppercase; }
        .items td { padding: 6px 5px; border: 1px solid #cbd5e1; vertical-align: top; }
        .items .right { text-align: right; white-space: nowrap; }
        .items .opening { background: #f1f5f9; font-weight: bold; }
        .items tfoot td { padding: 6px 5px; background: #f1f5f9; border-top: 1px solid #64748b; font-weight: bold; }
        .badge { display: inline-block; margin-left: 4px; padding: 1px 4px; border: 1px solid #cbd5e1; border-radius: 3px; color: #475569; font-size: 7.5px; font-weight: normal; text-transform: uppercase; }
        .notice { margin-top: 10px; border: 1px solid #C8102E; padding: 6px 9px; color: #C8102E; font-weight: bold; text-align: center; }
        .items .company td { background: #dcfce7; font-weight: bold; }
        .items .beneficiary td { background: #f1f5f9; font-weight: bold; }
        .summary { width: 280px; margin: 12px 0 0 auto; border: 1px solid #64748b; }
        .summary td { padding: 5px 8px; border-bottom: 1px solid #cbd5e1; }
        .summary td:last-child { text-align: right; font-weight: bold; }
        .summary .due td { color: #fff; background: #14532d; border: 0; font-size: 11px; font-weight: bold; }
        .footer { display: grid; grid-template-columns: 1fr 170px; gap: 14px; align-items: end; margin-top: 20px; border-top: 1px solid #94a3b8; padding-top: 8px; color: #475569; font-size: 8px; }
        .signature { height: 55px; padding-top: 5px; border-top: 1px solid #94a3b8; text-align: center; }
        @media print { .toolbar { display: none; } .sheet { max-width: none; } }
    
        /* Design.md § 7 : filet rouge caducée sous l'en-tête, en-têtes de tableau répétés, lignes non coupées. */
        .brand { box-shadow: 0 1.5pt 0 #C8102E; }
        thead { display: table-header-group; } tr { break-inside: avoid; page-break-inside: avoid; }
        @media print { * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Imprimer / Enregistrer en PDF</button></div>

    <main class="sheet">
        <header class="brand">
            <div><img src="{{ $company->logoUrl() }}" alt="Logo {{ $company->name }}" class="logo"></div>
            <div>
                <h1 class="company-name">{{ $company->name }}</h1>
                <div class="company-details">
                    {{ $company->address }}<br>
                    Tél. {{ $company->phone }} @if ($company->email) · {{ $company->email }} @endif<br>
                    @if ($company->niu) NIU : {{ $company->niu }} @endif
                    @if ($company->nif) · NIF : {{ $company->nif }} @endif
                    @if ($company->rc) · RC : {{ $company->rc }} @endif
                </div>
            </div>
            <div class="document-title">RELEVÉ DÉTAILLÉ<small>Visites réalisées</small></div>
            <div><img src="{{ asset('img/ROUGE.png') }}" alt="" class="logo-badge"></div>
        </header>

        <div class="notice">Relevé d'information — ce document n'est pas une facture</div>

        <section class="meta">
            <div>
                <span class="label">Destinataire</span>
                <span class="value">{{ $recipient->name }}</span>
                <span class="muted">{{ $recipient->display_type }} @if ($recipient->phone) · {{ $recipient->phone }} @endif</span>
            </div>
            <div>
                <span class="label">Période et choix</span>
                <span class="value">Du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}</span>
                <span class="muted">
                    {{ ['all' => 'Toutes les visites, facturées ou non', 'billed' => 'Visites déjà facturées', 'unbilled' => 'Visites pas encore facturées'][$report['billing']] }}
                    @if ($report['selected_companies'])<br>Clients : {{ $chosen('companies', 'selected_companies') }}@endif
                    @if ($report['selected_beneficiaries'])<br>{{ $recipient->type === 'assureur' ? 'Assurés' : 'Employés' }} : {{ $chosen('beneficiaries', 'selected_beneficiaries') }}@endif
                    <br>Édité le {{ now()->format('d/m/Y à H:i') }}
                </span>
            </div>
        </section>

        <table class="items">
            <thead>
                <tr>
                    <th style="width: 58px;">Date</th>
                    <th>Prestation</th>
                    <th style="width: 138px;">Facture</th>
                    <th class="right" style="width: 68px;">Montant complet</th>
                    <th class="right" style="width: 68px;">Part assureur</th>
                    <th class="right" style="width: 68px;">Part patient</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['groups'] as $company)
                    @if ($recipient->type === 'assureur')
                        <tr class="company">
                            <td colspan="3">{{ $company['name'] }} — {{ $company['totals']['count'] }} visite(s)</td>
                            <td class="right">{{ $money($company['totals']['total']) }}</td>
                            <td class="right">{{ $money($company['totals']['insurer_part']) }}</td>
                            <td class="right">{{ $money($company['totals']['patient_part']) }}</td>
                        </tr>
                    @endif
                    @foreach ($company['beneficiaries'] as $beneficiary)
                        <tr class="beneficiary">
                            <td colspan="3">{{ $beneficiary['name'] }}</td>
                            <td class="right">{{ $money($beneficiary['totals']['total']) }}</td>
                            <td class="right">{{ $money($beneficiary['totals']['insurer_part']) }}</td>
                            <td class="right">{{ $money($beneficiary['totals']['patient_part']) }}</td>
                        </tr>
                        @foreach ($beneficiary['rows'] as $row)
                            <tr>
                                <td>{{ $row['date']->format('d/m/Y') }}</td>
                                <td>
                                    {{ $row['label'] }}
                                    @if ($row['exams'])<br><span class="muted">{{ $row['exams'] }}</span>@endif
                                    @if ($row['beneficiary']->collective)<br><span class="muted">Visite collective : {{ $row['assured_name'] }}</span>@endif
                                </td>
                                <td>{{ $row['billed_by'] ?? 'Non facturée' }}</td>
                                <td class="right">{{ $money($row['total']) }}</td>
                                <td class="right">{{ $money($row['insurer_part']) }}</td>
                                <td class="right">{{ $money($row['patient_part']) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                @empty
                    <tr><td colspan="6" style="text-align: center; color: #64748b;">Aucune visite réalisée ne correspond à ces choix.</td></tr>
                @endforelse
                <tr class="beneficiary">
                    <td colspan="3">Total — {{ $totals['count'] }} visite(s)</td>
                    <td class="right">{{ $money($totals['total']) }}</td>
                    <td class="right">{{ $money($totals['insurer_part']) }}</td>
                    <td class="right">{{ $money($totals['patient_part']) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="summary">
            <tr><td>Déjà facturé ({{ $amountLabel }})</td><td>{{ $money($totals['billed']) }} FCFA</td></tr>
            <tr><td>Pas encore facturé ({{ $amountLabel }})</td><td>{{ $money($totals['unbilled']) }} FCFA</td></tr>
            <tr class="due"><td>Total ({{ $amountLabel }})</td><td>{{ $money($totals['amount']) }} FCFA</td></tr>
        </table>

        <footer class="footer">
            <div>
                <div class="muted">
                    Montants des visites, avant la remise négociée appliquée au total d'une facture périodique et sans tenir compte des règlements.
                    @if ($report['has_collective']) Une visite collective est reprise en entier : son montant ne peut pas être réparti entre les employés. @endif
                </div>
                @if ($printIp)<div class="muted" style="margin-top: 4px;">Imprimé depuis l'adresse IP : <strong>{{ $printIp }}</strong></div>@endif
            </div>
            <div class="signature">Cachet du centre</div>
        </footer>
    </main>
</body>
</html>
