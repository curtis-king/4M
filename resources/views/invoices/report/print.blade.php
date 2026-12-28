@php
    $recipient = $report['recipient'];
    $totals = $report['totals'];
    $money = fn ($value) => number_format((float) $value, 0, ',', ' ');
    $fmtRate = fn ($value) => $value !== null
        ? rtrim(rtrim(number_format((float) $value, 2, ',', ' '), '0'), ',')
        : null;
    $chosen = fn (string $list, string $selected) => collect($report[$list])->only($report[$selected])->pluck('label')->implode(', ');
    $unbilledCount = (int) ($totals['unbilled_count'] ?? 0);
    $isStatementOnly = ! $invoice && $totals['count'] > 0 && $unbilledCount === 0;
    $template ??= $invoice
        ? \App\Support\InvoiceTemplate::forInvoice($invoice)
        : \App\Support\InvoiceTemplate::for($isStatementOnly
            ? 'releve'
            : (['assureur' => 'assureur', 'entreprise' => 'entreprise'][$recipient->type] ?? 'patient'));
    $documentTitle = $template->label('title');
    // Colonnes affichées : avant les montants, puis après « Montant ».
    $leadSpan = 2 + (int) $template->shows('col_date');
    $amountSpan = 2 + (int) $template->shows('col_rate') + (int) $template->shows('col_deposit');
    $documentSubtitle = $invoice
        ? $invoice->number
        : ($isStatementOnly
            ? 'Prestations déjà facturées'
            : ($totals['count'] === 0
                ? 'Aucune prestation sur la période'
                : 'Aperçu — '.$unbilledCount.' prestation(s) non facturée(s) à générer pour certification'));
    $discountAmount = $invoice ? (float) $invoice->discount_amount : 0.0;
    $grandTotal = $invoice ? (float) $invoice->total : (float) $totals['net'];
    $coverageDiscount = (float) $totals['coverage_discount'];
    $coverageRate = $fmtRate($totals['coverage_rate']);
    $coverageDiscountRate = $fmtRate($totals['coverage_discount_rate']);
    $ticketLabels = [
        'payee' => 'TICKET PAYÉ',
        'partiel' => 'PARTIEL',
        'impaye' => 'IMPAYÉ',
        'sans_objet' => 'SANS OBJET',
    ];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $documentTitle }} {{ $invoice?->number ?: '' }} — {{ $recipient->name }}</title>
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
        .iso-9001 { max-height: 68px; max-width: 170px; object-fit: contain; display: block; margin-bottom: 5px; }
        .company-name { margin: 0 0 3px; color: #14532d; font-size: 16px; letter-spacing: .2px; text-transform: uppercase; }
        .company-details { color: #4b5563; font-size: 8.5px; }
        .document-title { border: 1px solid #14532d; text-align: center; padding: 8px 6px; color: #14532d; font-size: 14px; font-weight: 800; }
        .document-title small { display: block; margin-top: 3px; color: #374151; font-size: 8px; font-weight: normal; }
        .meta { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; margin-top: 10px; border: 1px solid #94a3b8; }
        .meta > div { padding: 7px 9px; }
        .meta > div + div { border-left: 1px solid #94a3b8; }
        .label { display: block; color: #475569; font-size: 8px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .value { display: block; margin-top: 2px; font-size: 10px; font-weight: 700; }
        .muted { color: #64748b; }
        .payment-status { display: inline-block; padding: 2px 7px; border-radius: 3px; font-size: 9px; font-weight: bold; text-transform: uppercase; }
        .payment-status--payee, .payment-status--paye { color: #14532d; background: #dcfce7; border: 1px solid #86efac; }
        .payment-status--acompte, .payment-status--partiel { color: #92400e; background: #fef3c7; border: 1px solid #fcd34d; }
        .payment-status--a_credit, .payment-status--impaye { color: #b91c1c; background: #fee2e2; border: 1px solid #fca5a5; }
        .payment-status--annulee { color: #4b5563; background: #f1f5f9; border: 1px solid #cbd5e1; }
        .ticket-status { display: inline-block; margin-top: 3px; padding: 1px 4px; border-radius: 2px; font-size: 7.5px; font-weight: bold; letter-spacing: .2px; }
        .ticket-status--payee { color: #14532d; background: #dcfce7; border: 1px solid #86efac; }
        .ticket-status--partiel { color: #92400e; background: #fef3c7; border: 1px solid #fcd34d; }
        .ticket-status--impaye { color: #b91c1c; background: #fee2e2; border: 1px solid #fca5a5; }
        .ticket-status--sans_objet { color: #4b5563; background: #f1f5f9; border: 1px solid #cbd5e1; }
        .ticket-detail { margin-top: 2px; font-size: 7.5px; color: #475569; font-weight: normal; white-space: normal; }
        .info-grid { display: grid; grid-template-columns: 1.25fr 1fr; gap: 10px; margin: 10px 0; }
        .box { border: 1px solid #94a3b8; }
        .box-title { padding: 5px 8px; color: #fff; background: #14532d; font-size: 8px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .box-content { min-height: 52px; padding: 7px 8px; }
        .recipient { font-size: 11px; font-weight: bold; }
        .mission-line { margin: 8px 0; padding: 6px 9px; border: 1px solid #94a3b8; font-size: 9.5px; color: #334155; }
        .mission-line .label { display: inline; color: #14532d; font-size: 8px; font-weight: bold; letter-spacing: .3px; text-transform: uppercase; }
        .company-list .company-name { display: inline-block; margin: 2px 8px 2px 0; padding: 1px 6px; color: #14532d; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 3px; font-size: 9px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        .items { margin-top: 10px; border: 1px solid #64748b; }
        .items th { padding: 6px 5px; color: #fff; background: #14532d; border: 1px solid #64748b; font-size: 8px; letter-spacing: .25px; text-align: left; text-transform: uppercase; }
        .items td { padding: 6px 5px; border: 1px solid #cbd5e1; vertical-align: top; }
        .items .right { text-align: right; white-space: nowrap; }
        .items .center { text-align: center; }
        .items tbody tr:nth-child(even) { background: #f8fafc; }
        .items tr.company-group td { background: #dcfce7; color: #14532d; font-weight: bold; font-size: 9px; letter-spacing: .3px; text-transform: uppercase; }
        .items tr.beneficiary-subtotal td { background: #f1f5f9; font-weight: bold; }
        .items tfoot td { padding: 6px 5px; background: #f1f5f9; border-top: 1px solid #64748b; font-weight: bold; }
        .items tfoot tr.subtotal td { color: #14532d; background: #e8f0ea; font-size: 9.5px; }
        .items tfoot tr.subtotal-detail td { background: #f8faf5; font-size: 8.5px; color: #334155; font-weight: normal; }
        .statement-company { margin-top: 12px; }
        .statement-company-title { margin-bottom: 4px; color: #14532d; font-size: 10px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .statement-company-title .muted { font-weight: normal; }
        .totals { width: 290px; margin: 12px 0 0 auto; border: 1px solid #64748b; }
        .totals td { padding: 5px 8px; border-bottom: 1px solid #cbd5e1; }
        .totals td:last-child { text-align: right; font-weight: bold; }
        .totals .due td { color: #fff; background: #14532d; border: 0; font-size: 11px; font-weight: bold; }
        .pending-sfec { margin-top: 10px; border: 1px solid #d97706; background: #fffbeb; padding: 6px 9px; color: #92400e; font-size: 9px; font-weight: bold; text-align: center; }
        .footer { display: grid; grid-template-columns: 1fr 150px; gap: 14px; align-items: end; margin-top: 18px; border-top: 1px solid #94a3b8; padding-top: 8px; color: #475569; font-size: 8px; }
        .payment { border: 1px solid #94a3b8; padding: 6px; }
        .signature { height: 45px; padding-top: 5px; border-top: 1px solid #94a3b8; text-align: center; }
        .sfec { display: grid; grid-template-columns: 96px 1fr; gap: 12px; align-items: center; margin-top: 14px; border: 1px solid #14532d; background: #f8faf5; padding: 10px 12px; }
        .sfec-qr { width: 88px; height: 88px; display: flex; align-items: center; justify-content: center; padding: 3px; background: #fff; border: 1px solid #cbd5e1; }
        .sfec-qr img { width: 100%; height: 100%; object-fit: contain; }
        .sfec-title { color: #14532d; font-size: 10px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .sfec-info { color: #334155; font-size: 9px; line-height: 1.55; }
        .sfec-info .v { font-weight: bold; color: #0f172a; }
        @media print { .toolbar { display: none; } .sheet { max-width: none; } }

        /* Design.md § 7 : filet rouge caducée sous l'en-tête, en-têtes de tableau répétés, lignes non coupées. */
        .brand { box-shadow: 0 1.5pt 0 #C8102E; }
        thead { display: table-header-group; } tr { break-inside: avoid; page-break-inside: avoid; }
        /* La cellule d'un patient couvre toutes ses lignes : le tableau se coupe entre deux lignes, jamais dedans. */
        tr:has(> td[rowspan]) { break-inside: auto; page-break-inside: auto; } td:not([rowspan]) { break-inside: avoid; page-break-inside: avoid; }
        @media print { * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Imprimer / Enregistrer en PDF</button>@if($printIp)<span style="margin-left:12px;">Adresse IP : {{ $printIp }}</span>@endif</div>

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
            <div class="document-title">{{ $documentTitle }}<small>{{ $documentSubtitle }}</small></div>
            <div>@if ($template->shows('badge'))<img src="{{ asset('img/ROUGE.png') }}" alt="" class="logo-badge">@endif</div>
        </header>

    @foreach ($template->blocks() as $block)
    @if ($block['type'] === 'meta')
        <section class="meta">
            <div>
                <span class="label">{{ $template->label('date') }}</span>
                <span class="value">{{ $invoice?->date?->format('d/m/Y') ?? now()->format('d/m/Y') }}</span>
            </div>
            @if ($template->shows('voucher'))
            <div>
                <span class="label">{{ $template->label('voucher') }}</span>
                <span class="value">{{ $invoice?->voucher_number ?: '—' }}</span>
            </div>
            @endif
            @if ($template->shows('payment_state'))
            <div>
                <span class="label">{{ $template->label('payment_state') }}</span>
                <span class="value">
                    @if ($invoice)
                        <span class="payment-status payment-status--{{ $invoice->payment_status }}">{{ $invoice->payment_status_label }}</span>
                    @elseif ($isStatementOnly)
                        <span class="muted">Déjà facturé</span>
                    @else
                        <span class="muted">À générer</span>
                    @endif
                </span>
            </div>
            @endif
        </section>
    @endif

    @if ($block['type'] === 'parties')
        <section class="info-grid">
            <div class="box">
                <div class="box-title">{{ ucfirst($recipient->type) }}</div>
                <div class="box-content">
                    <div class="recipient">{{ $recipient->name }}</div>
                    <div class="muted">{{ $recipient->display_type }} @if ($recipient->phone) · {{ $recipient->phone }} @endif</div>
                    @if ($recipient->address)<div class="muted">{{ $recipient->address }}</div>@endif
                </div>
            </div>
            <div class="box">
                <div class="box-title">{{ $template->label('references') }}</div>
                <div class="box-content">
                    <span class="label">{{ $template->label('number') }}</span>
                    <span class="value">
                        @if ($invoice)
                            {{ $invoice->number }}
                        @elseif ($isStatementOnly)
                            Voir les factures ci-dessous
                        @else
                            Attribué à la génération
                        @endif
                    </span>
                    <span class="muted">Période : du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}</span>
                    @if ($invoice?->pec_number)<br><span class="muted">PEC : {{ $invoice->pec_number }}</span>@endif
                    @if ($invoice?->due_date)<br><span class="muted">Échéance : {{ $invoice->due_date->format('d/m/Y') }}</span>@endif
                    @if ($report['selected_companies'])<br><span class="muted">Clients : {{ $chosen('companies', 'selected_companies') }}</span>@endif
                    @if ($report['selected_beneficiaries'])<br><span class="muted">{{ $recipient->type === 'assureur' ? 'Assurés' : 'Employés' }} : {{ $chosen('beneficiaries', 'selected_beneficiaries') }}</span>@endif
                </div>
            </div>
        </section>
    @endif

    @if ($block['type'] === 'object')
        <div class="mission-line company-list">
            <span class="label">{{ $template->label('object', 'Objet / prestation de services :') }}</span>
            @if ($isStatementOnly)
                Relevé des prestations du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}
            @else
                Facture de prestations de services du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}
            @endif
            @foreach ($report['groups'] as $entreprise)
                <span class="company-name">{{ $entreprise['name'] }} · {{ $entreprise['totals']['count'] }}</span>
            @endforeach
        </div>
    @endif

    @if ($block['type'] === 'items')
        @foreach ($report['groups'] as $companyGroup)
            <div class="statement-company">
                <div class="statement-company-title">{{ $companyGroup['name'] }} <span class="muted">· {{ $companyGroup['totals']['count'] }} {{ $template->label('unit') }}</span></div>
                <table class="items">
                    <thead>
                        <tr>
                            <th style="width: 105px;">{{ $template->label('col_assured') }}</th>
                            <th>{{ $template->label('col_service') }}</th>
                            @if ($template->shows('col_date'))<th class="center" style="width: 48px;">{{ $template->label('col_date') }}</th>@endif
                            <th class="right" style="width: 65px;">{{ $template->label('col_amount') }}</th>
                            @if ($template->shows('col_rate'))<th class="center" style="width: 40px;">{{ $template->label('col_rate') }}</th>@endif
                            @if ($template->shows('col_deposit'))<th class="right" style="width: 75px;">{{ $template->label('col_deposit') }}</th>@endif
                            <th class="right" style="width: 65px;">{{ $template->label('col_net') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($companyGroup['beneficiaries'] as $beneficiary)
                            @foreach ($beneficiary['rows'] as $row)
                                <tr>
                                    @if ($loop->first)
                                        <td rowspan="{{ count($beneficiary['rows']) }}" style="vertical-align: top;"><strong>{{ $beneficiary['name'] }}</strong></td>
                                    @endif
                                    <td>
                                        <strong>{{ $row['label'] }}</strong>
                                        @if ($row['exams'])<br><span class="muted">{{ $row['exams'] }}</span>@endif
                                        @if ($row['beneficiary']->collective)<br><span class="muted">Prestation collective : {{ $row['assured_name'] }}</span>@endif
                                        @if ($row['billed_by'])<br><span class="muted">Facture : {{ $row['billed_by'] }}</span>@endif
                                    </td>
                                    @if ($template->shows('col_date'))<td class="center">{{ $row['date']->format('d/m/Y') }}</td>@endif
                                    <td class="right">{{ $money($row['total']) }}</td>
                                    @if ($template->shows('col_rate'))<td class="center">{{ $fmtRate($row['coverage_rate']) !== null ? $fmtRate($row['coverage_rate']).'%' : '—' }}</td>@endif
                                    @if ($template->shows('col_deposit'))
                                    <td class="right">
                                        @if ($row['insured'] && $row['patient_part'] > 0)
                                            -{{ $money($row['patient_part']) }}
                                            @if ($fmtRate($row['coverage_discount_rate']) !== null)
                                                <div class="muted">{{ $fmtRate($row['coverage_discount_rate']) }}%</div>
                                            @endif
                                            @if ($template->shows('ticket_status'))
                                            <div class="ticket-status ticket-status--{{ $row['ticket_status'] }}">{{ $ticketLabels[$row['ticket_status']] }}</div>
                                            <div class="ticket-detail">
                                                Encaissé {{ $money($row['ticket_paid']) }} · Reste {{ $money($row['ticket_remaining']) }} FCFA
                                                @if ($row['ticket_status'] === 'payee' && $row['ticket_payment_date'])
                                                    <br>le {{ $row['ticket_payment_date']->format('d/m/Y') }}
                                                    @if ($row['ticket_payment_method']) · {{ \App\Support\Ui::label($row['ticket_payment_method']) }} @endif
                                                @endif
                                            </div>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    @endif
                                    <td class="right"><strong>{{ $money($row['insured'] ? $row['insurer_part'] : $row['total']) }}</strong></td>
                                </tr>
                            @endforeach
                            <tr class="beneficiary-subtotal">
                                <td colspan="{{ $leadSpan }}">{{ $template->label('subtotal') }} {{ $beneficiary['name'] }} — {{ count($beneficiary['rows']) }} {{ $template->label('unit') }}</td>
                                <td class="right">{{ $money($beneficiary['totals']['total']) }}</td>
                                @if ($template->shows('col_rate'))<td class="center">{{ $fmtRate($beneficiary['totals']['coverage_rate']) !== null ? $fmtRate($beneficiary['totals']['coverage_rate']).'%' : '—' }}</td>@endif
                                @if ($template->shows('col_deposit'))<td class="right">{{ $beneficiary['totals']['coverage_discount'] > 0 ? '-'.$money($beneficiary['totals']['coverage_discount']) : '—' }}</td>@endif
                                <td class="right">{{ $money($beneficiary['totals']['net']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="subtotal">
                            <td colspan="{{ $leadSpan }}">{{ $template->label('subtotal') }} {{ $companyGroup['name'] }} — {{ $companyGroup['totals']['count'] }} {{ $template->label('unit') }}</td>
                            <td class="right">{{ $money($companyGroup['totals']['total']) }}</td>
                            @if ($template->shows('col_rate'))<td class="center">{{ $fmtRate($companyGroup['totals']['coverage_rate']) !== null ? $fmtRate($companyGroup['totals']['coverage_rate']).'%' : '—' }}</td>@endif
                            @if ($template->shows('col_deposit'))<td class="right">{{ $companyGroup['totals']['coverage_discount'] > 0 ? '-'.$money($companyGroup['totals']['coverage_discount']) : '—' }}</td>@endif
                            <td class="right">{{ $money($companyGroup['totals']['net']) }}</td>
                        </tr>
                        @if ($template->shows('deposit_line'))
                        <tr class="subtotal-detail">
                            <td colspan="{{ $leadSpan }}">{{ $template->label('col_deposit') }}</td>
                            <td colspan="{{ $amountSpan }}" class="right">
                                <strong>{{ $money($companyGroup['totals']['coverage_discount']) }} FCFA</strong>
                                @if ($fmtRate($companyGroup['totals']['coverage_discount_rate']) !== null)
                                    — Taux : {{ $fmtRate($companyGroup['totals']['coverage_discount_rate']) }}%
                                @endif
                                @if ($fmtRate($companyGroup['totals']['coverage_rate']) !== null)
                                    <span class="muted">(Taux de couverture : {{ $fmtRate($companyGroup['totals']['coverage_rate']) }}%)</span>
                                @endif
                            </td>
                        </tr>
                        @endif
                    </tfoot>
                </table>
            </div>
        @endforeach

        @if ($report['totals']['count'] === 0)
            <p class="muted" style="text-align:center; margin:20px 0;">Aucune prestation de services ne correspond à ces choix.</p>
        @endif
    @endif

    @if ($block['type'] === 'totals')
        <table class="totals">
            <tr>
                <td>{{ $template->label('total_amount') }}</td>
                <td>{{ $money($totals['total']) }}</td>
            </tr>
            @if ($coverageDiscount > 0)
                <tr>
                    <td>{{ $template->label('total_deposit') }}@if ($coverageDiscountRate !== null) — {{ $coverageDiscountRate }}%@endif</td>
                    <td>- {{ $money($coverageDiscount) }}</td>
                </tr>
            @endif
            <tr>
                <td>{{ $template->label('total_insurer') }}</td>
                <td>{{ $money($totals['insurer_part']) }}</td>
            </tr>
            @if ($discountAmount > 0)
                <tr>
                    <td>{{ $template->label('total_negotiated') }}</td>
                    <td>- {{ $money($discountAmount) }}</td>
                </tr>
            @endif
            @if ($invoice && $invoice->paid_amount > 0)
                <tr>
                    <td>{{ $template->label('total_paid') }}</td>
                    <td>{{ $money($invoice->paid_amount) }}</td>
                </tr>
            @endif
            <tr class="due">
                <td>{{ $template->label('total_due', $isStatementOnly ? 'TOTAL DÉJÀ FACTURÉ' : 'NET À PAYER') }}</td>
                <td>{{ $money($grandTotal) }} {{ \App\Support\Ui::currency($invoice?->currency ?: 'XAF') }}</td>
            </tr>
        </table>
    @endif

    @if ($block['type'] === 'sfec')
        {{-- CERTIFICATION SFEC --}}
        @if ($invoice?->sfec_certified)
            <section class="sfec">
                <div class="sfec-qr">
                    @if ($invoice->sfec_qr_code)
                        <img src="data:image/png;base64,{{ $invoice->sfec_qr_code }}" alt="QR code SFEC">
                    @else
                        <span class="muted">QR indisponible</span>
                    @endif
                </div>
                <div class="sfec-info">
                    <div class="sfec-title">Facture certifiée SFEC</div>
                    <div>N° de certification : <span class="v">{{ $invoice->sfec_certification_number }}</span></div>
                    @if ($invoice->sfec_short_signature)
                        <div>Signature : <span class="v">{{ $invoice->sfec_short_signature }}</span></div>
                    @endif
                    <div>Date et heure de certification : <span class="v">{{ $invoice->sfec_certification_date?->format('d/m/Y H:i') }}</span></div>
                </div>
            </section>
        @elseif ($invoice)
            <div class="pending-sfec">Facture en attente de certification SFEC — à certifier avant remise à l'assureur.</div>
        @endif
    @endif

    @if ($block['type'] === 'footer')
        <footer class="footer">
            <div>
                @if ($template->shows('iso'))<img src="{{ asset('img/iso 9001.jpg') }}" alt="Certifié ISO 9001" class="iso-9001">@endif
                @if ($template->shows('payment'))
                <div class="payment">
                    <strong>{{ $template->label('payment_title') }}</strong> {{ $template->label('payment_text') }}
                    @if ($company->bank_name) Banque : {{ $company->bank_name }}@if ($company->bank_rib) — RIB : {{ $company->bank_rib }}@endif @endif
                </div>
                @endif
                <div class="muted" style="margin-top:5px;">
                    @if ($template->shows('notice')) {{ $template->label('notice') }} @endif
                    @if ($report['has_collective']) Une prestation collective est reprise en entier : son montant ne peut pas être réparti entre les assurés. @endif
                </div>
                @if ($excluded['count'] > 0)
                    <div class="muted" style="margin-top:3px;">
                        {{ $excluded['count'] }} prestation(s) de la période déjà facturée(s), non reprise(s) ici : {{ implode(', ', $excluded['numbers']) }}.
                    </div>
                @endif
                @if ($isStatementOnly)
                    <div class="muted" style="margin-top:3px;">
                        Relevé des prestations déjà facturées : les documents certifiables SFEC sont les factures numérotées reprises ci-dessus.
                    </div>
                @endif
                @if ($invoice?->notes && $template->shows('notes'))
                    <div style="margin-top:5px;"><strong>{{ $template->label('notes') }}</strong> {{ $invoice->notes }}</div>
                @endif
                @if ($printIp && $template->shows('print_ip'))<div class="muted" style="margin-top:4px;">Imprimé depuis l'adresse IP : <strong>{{ $printIp }}</strong></div>@endif
            </div>
            @if ($template->shows('signature'))<div class="signature">{{ $template->label('signature_by') }}<br><br>{{ $template->label('signature_text') }}</div>@endif
        </footer>
    @endif

    @if ($block['type'] === 'ticket')
    @include('invoices._ticket_summary', ['rows' => $report['groups'], 'total' => $totals])
    @endif

    @include('invoices._template_block')
    @endforeach

    </main>
    @if (request()->boolean('auto'))
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
    @endif
</body>
</html>
