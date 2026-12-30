@php $template ??= \App\Support\InvoiceTemplate::forInvoice($invoice); @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->isCreditNote() ? 'Avoir' : 'Facture' }} {{ $invoice->number }} — {{ $company->name }}</title>
    <style>
        @page { size: A4; margin: 11mm; } * { box-sizing: border-box; }
        body { margin: 0; color: #172033; font: 10px/1.35 Arial, Helvetica, sans-serif; }
        .sheet { width: 100%; max-width: 190mm; margin: 0 auto; } .toolbar { padding: 16px; text-align: center; background: #f3f4f6; }
        .toolbar button { border: 0; border-radius: 6px; padding: 9px 18px; color: #fff; background: #17854F; font-weight: bold; cursor: pointer; }
        .brand { display: grid; grid-template-columns: 125px 1fr 145px 55px; gap: 12px; align-items: center; border-bottom: 2px solid #14532d; padding: 0 0 10px; }
        .logo { max-height: 55px; max-width: 115px; object-fit: contain; } .logo-badge { max-height: 48px; max-width: 50px; object-fit: contain; } .iso-9001 { max-height: 68px; max-width: 170px; object-fit: contain; display: block; margin-bottom: 5px; } .company-name { margin: 0 0 3px; color: #14532d; font-size: 16px; letter-spacing: .2px; text-transform: uppercase; }
        .company-details { color: #4b5563; font-size: 8.5px; } .document-title { border: 1px solid #14532d; text-align: center; padding: 8px 6px; color: #14532d; font-size: 14px; font-weight: 800; }
        .document-title small { display: block; margin-top: 3px; color: #374151; font-size: 8px; font-weight: normal; }
        .meta { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; margin-top: 10px; border: 1px solid #94a3b8; } .meta > div { padding: 7px 9px; } .meta > div + div { border-left: 1px solid #94a3b8; }
        .payment-status { display: inline-block; padding: 2px 7px; border-radius: 3px; font-size: 9px; font-weight: bold; text-transform: uppercase; }
        .payment-status--payee, .payment-status--paye { color: #14532d; background: #dcfce7; border: 1px solid #86efac; }
        .payment-status--acompte, .payment-status--partiel { color: #92400e; background: #fef3c7; border: 1px solid #fcd34d; }
        .payment-status--a_credit, .payment-status--impaye { color: #b91c1c; background: #fee2e2; border: 1px solid #fca5a5; }
        .payment-status--annulee { color: #4b5563; background: #f1f5f9; border: 1px solid #cbd5e1; }
        .label { display: block; color: #475569; font-size: 8px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; } .value { display: block; margin-top: 2px; font-size: 10px; font-weight: 700; }
        .info-grid { display: grid; grid-template-columns: 1.25fr 1fr; gap: 10px; margin: 10px 0; } .box { border: 1px solid #94a3b8; } .box-title { padding: 5px 8px; color: #fff; background: #14532d; font-size: 8px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .box-content { min-height: 52px; padding: 7px 8px; } .recipient { font-size: 11px; font-weight: bold; } .muted { color: #64748b; }
        .mission-line { margin: 8px 0; padding: 6px 9px; border: 1px solid #94a3b8; font-size: 9.5px; color: #334155; }
        .mission-line .label { display: inline; color: #14532d; font-size: 8px; font-weight: bold; letter-spacing: .3px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; } .items { margin-top: 10px; border: 1px solid #64748b; } .items th { padding: 6px 5px; color: #fff; background: #14532d; border: 1px solid #64748b; font-size: 8px; letter-spacing: .25px; text-align: left; text-transform: uppercase; }
        .items td { padding: 6px 5px; border: 1px solid #cbd5e1; vertical-align: top; } .items .center { text-align: center; } .items .right { text-align: right; white-space: nowrap; } .items tbody tr:nth-child(even) { background: #f8fafc; }
        .items tbody tr.category-row td { padding: 5px; color: #14532d; background: #e8f0ea; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; font-size: 9px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; }
        .items tbody tr.item-row td:first-child { padding-left: 12px; }
        .items tbody tr.item-row td:first-child::before { content: "• "; color: #14532d; font-weight: bold; }
        .items tfoot td { padding: 6px 5px; background: #f1f5f9; border-top: 1px solid #64748b; font-weight: 600; }
        .statement-company { margin-top: 12px; } .statement-company-title { margin-bottom: 4px; color: #14532d; font-size: 10px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; } .statement-company-title .muted { font-weight: normal; }
        .company-list { display: block; } .company-list .label { margin-top: 4px; } .company-list .company-name { display: inline-block; margin: 2px 8px 2px 0; padding: 1px 6px; color: #14532d; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 3px; font-size: 9px; font-weight: bold; }
        .totals { width: 250px; margin: 12px 0 0 auto; border: 1px solid #64748b; } .totals td { padding: 4px 7px; border-bottom: 1px solid #cbd5e1; } .totals td:last-child { text-align: right; font-weight: bold; }
        .totals .due td { color: #fff; background: #14532d; border: 0; font-size: 11px; font-weight: bold; } .footer { display: grid; grid-template-columns: 1fr 150px; gap: 14px; align-items: end; margin-top: 18px; border-top: 1px solid #94a3b8; padding-top: 8px; color: #475569; font-size: 8px; }
        .payment { border: 1px solid #94a3b8; padding: 6px; } .signature { height: 45px; padding-top: 5px; border-top: 1px solid #94a3b8; text-align: center; }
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
    @php $statementGroups = $invoice->items->groupBy(fn ($item) => $item->company_name ?: 'Divers'); @endphp
    <div class="toolbar"><button onclick="window.print()">Imprimer / Enregistrer en PDF</button>@if($printIp)<span style="margin-left:12px;">Adresse IP : {{ $printIp }}</span>@endif</div>

<main class="sheet">

    <header class="brand">
        <div>
            <img src="{{ $company->logoUrl() }}"
                 alt="Logo {{ $company->name }}" class="logo">
        </div>

        <div>
            <h1 class="company-name">{{ $company->name }}</h1>
            <div class="company-details">
                {{ $company->address }}<br>
                Tél. {{ $company->phone }}
                @if($company->email) · {{ $company->email }} @endif
                <br>
                @if($company->niu) NIU : {{ $company->niu }} @endif
                @if($company->nif) · NIF : {{ $company->nif }} @endif
                @if($company->rc) · RC : {{ $company->rc }} @endif
            </div>
        </div>

        <div class="document-title">
            @if ($invoice->isCreditNote())
                AVOIR
            @elseif ($invoice->is_statement)
                {{ $template->label('title') }}
            @elseif ($invoice->is_controle_alimentaire)
                {{ $template->label('title_food') }}
            @else
                {{ $template->label('title') }}
            @endif
            <small>{{ $invoice->number }}</small>
        </div>

        <div>
            @if ($template->shows('badge'))
            <img src="{{ asset('img/ROUGE.png') }}"
                 alt="Logo {{ $company->name }}" class="logo-badge">
            @endif
        </div>
    </header>

    @if ($invoice->isCreditNote() && $invoice->creditedInvoice)
    {{-- Avoir (doc/avoirs.md) : référence obligatoire à la facture annulée. --}}
    <div class="box" style="margin-top: 10px; padding: 6px 8px; font-size: 9px;">
        <strong>Avoir sur la facture n° {{ $invoice->creditedInvoice->number }}</strong>
        du {{ $invoice->creditedInvoice->date?->format('d/m/Y') }}
        @if ($invoice->creditedInvoice->sfec_certification_number)
            — n° SFEC {{ $invoice->creditedInvoice->sfec_certification_number }}
        @endif
        <br>Motif : {{ $invoice->credit_reason_label }}@if ($invoice->credit_reason_detail) — {{ $invoice->credit_reason_detail }}@endif
    </div>
    @endif

    @foreach ($template->blocks() as $block)
    @if ($block['type'] === 'meta')
    {{-- DATE ET RÉFÉRENCE --}}
    <section class="meta">
        <div>
            <span class="label">{{ $template->label('date') }}</span>
            <span class="value">{{ $invoice->date->format('d/m/Y') }}</span>
        </div>

        @if ($template->shows('voucher'))
        <div>
            <span class="label">{{ $template->label('voucher') }}</span>
            <span class="value">{{ $invoice->voucher_number ?: '—' }}</span>
        </div>
        @endif

        @if ($template->shows('payment_state'))
        <div>
            <span class="label">{{ $template->label('payment_state') }}</span>
            <span class="value">
                <span class="payment-status payment-status--{{ $invoice->payment_status }}">
                    {{ $invoice->payment_status_label }}
                </span>
            </span>
        </div>
        @endif
    </section>
    @endif

    @if ($block['type'] === 'parties')
    {{-- INFORMATIONS CLIENT --}}
   
{{-- INFORMATIONS CLIENT SELON LE TYPE --}}

@php
    $client = $invoice->client;

    $clientType = $client?->type;

    $clientName = match ($clientType) {
        'entreprise' => $client->company_name ?: $client->name,
        'assureur' => $client->name,
        'particulier' => $client->name,
        default => $invoice->recipient_name,
    };
@endphp

{{-- CLIENT : TYPE AUTOMATIQUE --}}
<section class="info-grid">

    <div class="box">

        <div class="box-title">
            @if($invoice->client)
                @switch($invoice->client->type)
                    @case('particulier')
                        Particulier
                        @break

                    @case('entreprise')
                        Entreprise
                        @break

                    @case('assureur')
                        Assureur
                        @break

                    @default
                        Client
                @endswitch
            @else
                Client
            @endif
        </div>

        <div class="box-content">

            @if($invoice->client)

                <div class="recipient">
                    @if($invoice->client->type === 'entreprise')
                        {{ $invoice->client->company_name ?: $invoice->client->name }}
                    @else
                        {{ $invoice->client->name }}
                    @endif
                </div>

                <div class="muted">
                    {{ $invoice->client->address ?: $invoice->client->city }}
                </div>

                <div class="muted">
                    {{ $invoice->client->phone }}
                    @if($invoice->client->email)
                        · {{ $invoice->client->email }}
                    @endif
                </div>

            @else

                <div class="recipient">
                    {{ $invoice->recipient_name }}
                </div>

            @endif

            @if($invoice->company_site)
                <div class="muted">
                    Site : {{ $invoice->company_site }}
                </div>
            @endif

        </div>
    </div>

    <div class="box">
        <div class="box-title">{{ $template->label('references') }}</div>

        <div class="box-content">

            <span class="label">{{ $template->label('number') }}</span>
            <span class="value">{{ $invoice->number }}</span>

            @if ($invoice->pec_number)
                <span class="muted">
                    PEC : {{ $invoice->pec_number }}
                </span>
            @endif

            @if ($invoice->due_date)
                <br>
                <span class="muted">
                    Échéance :
                    {{ $invoice->due_date->format('d/m/Y') }}
                </span>
            @endif

        </div>
    </div>

</section>
    @endif

    @if ($block['type'] === 'object')
    {{-- FACTURE MENSUELLE --}}
    @if ($invoice->is_statement)

        <div class="mission-line company-list">

            <span class="label">{{ $template->label('object', 'Objet / prestation :') }}</span>

            Facture périodique du
            {{ $invoice->statement_start_date?->format('d/m/Y') }}
            au
            {{ $invoice->statement_end_date?->format('d/m/Y') }}

            @foreach ($statementGroups as $entreprise => $entrepriseItems)
                <span class="company-name">
                    {{ $entreprise }} · {{ $entrepriseItems->count() }}
                </span>
            @endforeach

        </div>

    @endif

    {{-- OBJET ET ÉCHANTILLONS --}}
    @if ($invoice->subject || $invoice->sample_nature)

        <div class="mission-line">

            @if ($invoice->subject)
                <span class="label">{{ $invoice->is_statement ? 'Objet :' : $template->label('object') }}</span>
                {{ $invoice->subject }}
            @endif

            @if ($invoice->sample_nature)
                &nbsp;&nbsp;·&nbsp;&nbsp;
                <span class="label">Échantillons :</span>
                {{ $invoice->sample_nature }}
            @endif

        </div>

    @endif

    {{-- PRIX TOTAL (P.T) — le code de pré-autorisation n'apparaît pas sur l'impression --}}
    @if ($invoice->preauthorization_total)

        <div class="mission-line">
            <span class="label">Prix total (P.T) :</span>
            {{ number_format((float) $invoice->preauthorization_total, 0, ',', ' ') }} FCFA
        </div>

    @endif
    @endif

    @if ($block['type'] === 'items')
    {{-- DÉTAILS DES PRESTATIONS --}}
    @if ($invoice->is_statement)

        @include('invoices._statement_print')

    @else

       
    <table class="items">
        <thead>
            <tr>
                <th style="width: 42%;">{{ $template->label('col_designation') }}</th>
                <th class="center" style="width: 8%;">{{ $template->label('col_quantity') }}</th>
                <th class="right" style="width: 12%;">{{ $template->label('col_unit_price') }}</th>
                @if ($template->shows('col_discount'))<th class="right" style="width: 11%;">{{ $template->label('col_discount') }}</th>@endif
                @if ($template->shows('col_coverage'))<th class="right" style="width: 13%;">{{ $template->label('col_coverage') }}</th>@endif
                <th class="right" style="width: 14%;">{{ $template->label('col_total') }}</th>
            </tr>
        </thead>

        <tbody>
            @php
                $groupedItems = \App\Support\ItemGrouper::byCategory($invoice->items);
            @endphp
            @forelse ($groupedItems as $category => $categoryItems)
                {{-- CATÉGORIE DE SERVICES --}}
                <tr class="category-row">
                    <td colspan="{{ 4 + (int) $template->shows('col_discount') + (int) $template->shows('col_coverage') }}">{{ $category }}</td>
                </tr>

                @foreach ($categoryItems as $item)
                    <tr class="item-row">
                        {{-- DÉSIGNATION (EXAMEN) --}}
                        <td>
                            @if ($item->service)
                                <strong>{{ $item->service->name }}</strong>

                                @if ($item->service->code)
                                    <div class="muted">
                                        Code : {{ $item->service->code }}
                                    </div>
                                @endif
                            @else
                                {{ $item->description ?: '—' }}
                            @endif
                        </td>

                        {{-- QUANTITÉ --}}
                        <td class="center">
                            {{ number_format($item->quantity) }}
                        </td>

                        {{-- PRIX UNITAIRE --}}
                        <td class="right">
                            {{ number_format($item->unit_price, 0, ',', ' ') }}
                        </td>

                        {{-- REMISE COMMERCIALE --}}
                        @if ($template->shows('col_discount'))
                        <td class="right">
                            @if ($item->discount_amount > 0)
                                <span style="color: #dc2626;">
                                    - {{ number_format($item->discount_amount, 0, ',', ' ') }}
                                </span>
                            @else
                                —
                            @endif
                        </td>

                        @endif

                        {{-- REMISE DE PRISE EN CHARGE --}}
                        @if ($template->shows('col_coverage'))
                        <td class="right">
                            @if ($item->coverage_discount_amount > 0)
                                <span style="color: #1d4ed8;">
                                    - {{ number_format($item->coverage_discount_amount, 0, ',', ' ') }}
                                </span>
                                @if ($item->coverage_discount_rate !== null)
                                    <div class="muted">
                                        {{ rtrim(rtrim(number_format((float) $item->coverage_discount_rate, 2, ',', ' '), '0'), ',') }}%
                                    </div>
                                @endif
                            @else
                                —
                            @endif
                        </td>

                        @endif

                        {{-- TOTAL --}}
                        <td class="right">
                            <strong>
                                {{ number_format($item->net_amount, 0, ',', ' ') }}
                            </strong>
                        </td>
                    </tr>
                @endforeach
            @empty
                <tr>
                    <td colspan="{{ 4 + (int) $template->shows('col_discount') + (int) $template->shows('col_coverage') }}" class="center muted">
                        Aucune prestation enregistrée.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>


    @endif
    @endif

    @if ($block['type'] === 'totals')
    {{-- TOTAUX --}}
    @php $coverageDiscountTotal = (float) $invoice->items->sum('coverage_discount_amount'); @endphp
    <table class="totals">

        @if ($invoice->is_statement)

            <tr>
                <td>{{ $template->label('total_amount') }}</td>
                <td>{{ number_format($invoice->subtotal, 0, ',', ' ') }}</td>
            </tr>

            @if ($coverageDiscountTotal > 0)
                <tr>
                    <td>{{ $template->label('total_deposit') }}</td>
                    <td>- {{ number_format($coverageDiscountTotal, 0, ',', ' ') }}</td>
                </tr>
            @endif

            <tr>
                <td>{{ $template->label('total_insurer') }}</td>
                <td>{{ number_format($invoice->insurance_covered, 0, ',', ' ') }}</td>
            </tr>

            @if ($invoice->discount_amount > 0)
                <tr>
                    <td>{{ $template->label('total_negotiated') }}</td>
                    <td>- {{ number_format($invoice->discount_amount, 0, ',', ' ') }}</td>
                </tr>
            @endif

        @else

            <tr>
                <td>{{ $template->label('total_subtotal') }}</td>
                <td>{{ number_format($invoice->subtotal, 0, ',', ' ') }}</td>
            </tr>

            @if ($coverageDiscountTotal > 0)
                <tr>
                    <td>{{ $template->label('total_coverage') }}</td>
                    <td>- {{ number_format($coverageDiscountTotal, 0, ',', ' ') }}</td>
                </tr>
            @endif

            @if ($invoice->discount_amount > 0)
                <tr>
                    <td>{{ $template->label('total_discount') }}</td>
                    <td>
                        - {{ number_format($invoice->discount_amount, 0, ',', ' ') }}
                    </td>
                </tr>
            @endif

            <tr>
                <td>{{ $template->label('total_tax') }} ({{ $invoice->tax_rate }}%)</td>
                <td>{{ number_format($invoice->tax_amount, 0, ',', ' ') }}</td>
            </tr>

        @endif

        @if (! $invoice->is_statement && $invoice->insurance_covered > 0)
            <tr>
                <td>{{ $template->label('total_insurance') }}</td>
                <td>{{ number_format($invoice->insurance_covered, 0, ',', ' ') }}</td>
            </tr>

            <tr>
                <td>{{ $template->label('total_patient') }}</td>
                <td>{{ number_format($invoice->patient_amount, 0, ',', ' ') }}</td>
            </tr>
        @endif

        @if ($invoice->paid_amount > 0 || (! $invoice->is_statement && $invoice->insurance_covered > 0))
            <tr>
                <td>{{ $template->label('total_paid') }}</td>
                <td>{{ number_format($invoice->paid_amount, 0, ',', ' ') }}</td>
            </tr>
        @endif

        @if (!in_array($invoice->payment_status, ['payee', 'paye', 'annulee'], true))
            <tr>
                <td>{{ $template->label('total_remaining') }}</td>
                <td>{{ number_format(max(0, $invoice->amountDue), 0, ',', ' ') }}</td>
            </tr>
        @endif

        <tr class="due">
            <td>
                {{ $template->label('total_due') }}
            </td>
            <td>
                {{ number_format($invoice->total, 0, ',', ' ') }}
                {{ \App\Support\Ui::currency($invoice->currency) }}
            </td>
        </tr>

    </table>
    @endif

    @if ($block['type'] === 'sfec')
    {{-- CERTIFICATION SFEC --}}
    @if ($invoice->sfec_certified)

        <section class="sfec">

            <div class="sfec-qr">
                @if ($invoice->sfec_qr_code)
                    <img src="data:image/png;base64,{{ $invoice->sfec_qr_code }}"
                         alt="QR code SFEC">
                @else
                    <span class="muted">QR indisponible</span>
                @endif
            </div>

            <div class="sfec-info">

                <div class="sfec-title">
                    Facture certifiée SFEC
                </div>

                <div>
                    N° de certification :
                    <span class="v">{{ $invoice->sfec_certification_number }}</span>
                </div>

                @if ($invoice->sfec_short_signature)
                    <div>
                        Signature :
                        <span class="v">{{ $invoice->sfec_short_signature }}</span>
                    </div>
                @endif

                <div>
                    Date et heure de certification :
                    <span class="v">
                        {{ $invoice->sfec_certification_date?->format('d/m/Y H:i') }}
                    </span>
                </div>

            </div>

        </section>

    @endif
    @endif

    @if ($block['type'] === 'footer')
    {{-- PIED DE PAGE --}}
    <footer class="footer">

        <div>

            @if ($template->shows('iso'))
            <img src="{{ asset('img/iso 9001.jpg') }}"
                 alt="Certifié ISO 9001" class="iso-9001">
            @endif

            @if ($template->shows('payment'))
            <div class="payment">
                <strong>{{ $template->label('payment_title') }}</strong>
                {{ $template->label('payment_text') }}

                @if($company->bank_name)
                    Banque : {{ $company->bank_name }}

                    @if($company->bank_rib)
                        — RIB : {{ $company->bank_rib }}
                    @endif
                @endif
            </div>

            @endif

            @if($invoice->notes && $template->shows('notes'))
                <div style="margin-top:5px;">
                    <strong>{{ $template->label('notes') }}</strong>
                    {{ $invoice->notes }}
                </div>
            @endif

            @if($printIp && $template->shows('print_ip'))
                <div style="margin-top:5px;">
                    Imprimé depuis l'adresse IP : <strong>{{ $printIp }}</strong>
                </div>
            @endif

        </div>

        @if ($template->shows('signature'))
        <div class="signature">
            {{ $template->label('signature_by') }}
            <br><br>
            {{ $template->label('signature_text') }}
        </div>
        @endif

    </footer>
    @endif

    @if ($block['type'] === 'ticket')
    @php $ticket = app(\App\Services\VisitReportService::class)->ticketSummary($invoice); @endphp
    @if ($ticket['total']['count'] > 0)
        @include('invoices._ticket_summary', ['rows' => $ticket['rows'], 'total' => $ticket['total']])
    @endif
    @endif

    @include('invoices._template_block')
    @endforeach

</main>
@if (request()->boolean('auto'))
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endif
</body>
</html>
