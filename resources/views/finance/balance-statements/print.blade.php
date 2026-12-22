<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Balance client — {{ $statement['client']->name }}</title>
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
        .items tbody tr:nth-child(even) { background: #f8fafc; }
        .items .opening { background: #f1f5f9; font-weight: bold; }
        .items tfoot td { padding: 6px 5px; background: #f1f5f9; border-top: 1px solid #64748b; font-weight: bold; }
        .badge { display: inline-block; margin-left: 4px; padding: 1px 4px; border: 1px solid #cbd5e1; border-radius: 3px; color: #475569; font-size: 7.5px; font-weight: normal; text-transform: uppercase; }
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
    @php
        $client = $statement['client'];
        $closing = (float) $statement['closing_balance'];
        $closingLabel = $closing > 0 ? 'SOLDE DÛ' : ($closing < 0 ? 'CRÉDIT CLIENT' : 'SOLDE SOLDÉ');
    @endphp

    <div class="toolbar"><button onclick="window.print()">Imprimer / Enregistrer en PDF</button>@if($printIp)<span style="margin-left:12px;">Adresse IP : {{ $printIp }}</span>@endif</div>

    <main class="sheet">
        <header class="brand">
            <div><img src="{{ $company->logo ?: asset('img/logo.png') }}" alt="Logo {{ $company->name }}" class="logo"></div>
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
            <div class="document-title">RELEVÉ DE COMPTE<small>BALANCE CLIENT — mouvements de facturation</small></div>
            <div><img src="{{ asset('img/ROUGE.png') }}" alt="Logo {{ $company->name }}" class="logo-badge"></div>
        </header>

        <section class="meta">
            <div>
                <span class="label">Client</span>
                <span class="value">{{ $client->name }}</span>
                <span class="muted">
                    {{ $client->display_type }}
                    @if ($client->phone) · {{ $client->phone }} @endif
                    @if ($client->email) · {{ $client->email }} @endif
                </span>
                @if ($client->address)
                    <span class="muted">{{ $client->address }}</span>
                @endif
                @if ($client->niu)
                    <span class="muted">NIU : {{ $client->niu }}</span>
                @endif
            </div>
            <div>
                <span class="label">Période</span>
                <span class="value">Du {{ $statement['from']->format('d/m/Y') }} au {{ $statement['to']->format('d/m/Y') }}</span>
                <span class="muted">Éditée le {{ now()->format('d/m/Y à H:i') }}</span>
                <span class="muted">{{ $statement['invoice_count'] }} facture(s) · {{ $statement['payment_count'] }} encaissement(s)</span>
            </div>
        </section>

        <table class="items">
            <thead>
                <tr>
                    <th style="width: 62px;">Date</th>
                    <th style="width: 95px;">Pièce</th>
                    <th>Libellé</th>
                    <th class="right" style="width: 72px;">Débit</th>
                    <th class="right" style="width: 72px;">Crédit</th>
                    <th class="right" style="width: 82px;">Solde</th>
                </tr>
            </thead>
            <tbody>
                <tr class="opening">
                    <td>{{ $statement['from']->copy()->subDay()->format('d/m/Y') }}</td>
                    <td colspan="2">Solde reporté</td>
                    <td class="right">—</td>
                    <td class="right">—</td>
                    <td class="right">{{ number_format($statement['opening_balance'], 0, ',', ' ') }}</td>
                </tr>
                @forelse ($statement['movements'] as $movement)
                    <tr>
                        <td>{{ $movement['date']->format('d/m/Y') }}</td>
                        <td>{{ $movement['piece'] }}</td>
                        <td>
                            {{ $movement['label'] }}
                            @if ($movement['type'] === 'invoice' && $movement['status'])
                                <span class="badge">{{ $movement['status'] }}</span>
                            @endif
                            @if ($movement['due_date'])
                                <span class="muted"> — échéance {{ $movement['due_date']->format('d/m/Y') }}</span>
                            @endif
                        </td>
                        <td class="right">{{ $movement['debit'] > 0 ? number_format($movement['debit'], 0, ',', ' ') : '—' }}</td>
                        <td class="right">{{ $movement['credit'] > 0 ? number_format($movement['credit'], 0, ',', ' ') : '—' }}</td>
                        <td class="right">{{ number_format($movement['balance'], 0, ',', ' ') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; color: #64748b;">Aucun mouvement sur la période.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="right">Totaux de la période</td>
                    <td class="right">{{ number_format($statement['total_debit'], 0, ',', ' ') }}</td>
                    <td class="right">{{ number_format($statement['total_credit'], 0, ',', ' ') }}</td>
                    <td class="right">{{ number_format($closing, 0, ',', ' ') }}</td>
                </tr>
            </tfoot>
        </table>

        <table class="summary">
            <tr><td>Solde reporté</td><td>{{ number_format($statement['opening_balance'], 0, ',', ' ') }} FCFA</td></tr>
            <tr><td>Total facturé</td><td>{{ number_format($statement['total_debit'], 0, ',', ' ') }} FCFA</td></tr>
            <tr><td>Total encaissé</td><td>{{ number_format($statement['total_credit'], 0, ',', ' ') }} FCFA</td></tr>
            <tr class="due"><td>{{ $closingLabel }}</td><td>{{ number_format(abs($closing), 0, ',', ' ') }} FCFA</td></tr>
        </table>

        <footer class="footer">
            <div>
                <strong>Arrêtée la présente balance à la date du {{ $statement['to']->format('d/m/Y') }}.</strong>
                <div class="muted" style="margin-top: 4px;">
                    Débit = factures émises (hors factures annulées). Crédit = encaissements enregistrés.
                </div>
                @if($printIp)
                    <div class="muted" style="margin-top: 4px;">
                        Imprimé depuis l'adresse IP : <strong>{{ $printIp }}</strong>
                    </div>
                @endif
            </div>
            <div class="signature">Le service comptabilité<br><br>Signature et cachet</div>
        </footer>
    </main>
</body>
</html>
