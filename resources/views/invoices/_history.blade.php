{{-- Historique de la facture, reconstitué à partir des données existantes (aucune table d'audit). --}}
@php
    $events = collect();
    $events->push([
        'at' => $invoice->created_at,
        'tone' => 'neutral',
        'title' => 'Facture créée',
        'detail' => $invoice->creator ? 'par '.$invoice->creator->name : null,
        'url' => null,
    ]);
    if ($invoice->visit) {
        $events->push([
            'at' => $invoice->created_at,
            'tone' => 'info',
            'title' => 'Générée depuis la visite du '.$invoice->visit->visit_date->format('d/m/Y'),
            'detail' => $invoice->visit->assured_name,
            'url' => auth()->user()->can('view visits') ? route('visits.show', $invoice->visit) : null,
        ]);
    }
    foreach ($invoice->payments as $payment) {
        $events->push([
            'at' => $payment->created_at ?? $payment->payment_date,
            'tone' => 'success',
            'title' => 'Paiement de '.\App\Support\Ui::money($payment->amount).' FCFA',
            'detail' => collect([\App\Support\Ui::label($payment->method), $payment->payer === 'assurance' ? 'payé par l\'assurance' : 'payé par le patient', 'le '.$payment->payment_date->format('d/m/Y')])->implode(' · '),
            'url' => null,
        ]);
    }
    if ($invoice->sfec_certified) {
        $events->push([
            'at' => $invoice->sfec_certification_date ?? $invoice->updated_at,
            'tone' => 'success',
            'title' => 'Certifiée SFEC',
            'detail' => $invoice->sfec_certification_number ? 'N° '.\Illuminate\Support\Str::limit($invoice->sfec_certification_number, 24) : null,
            'url' => null,
        ]);
    }
    $inclusion = $invoice->periodicInclusion?->periodicInvoice;
    if ($inclusion) {
        $events->push([
            'at' => $invoice->periodicInclusion->created_at ?? $inclusion->created_at,
            'tone' => 'info',
            'title' => 'Reprise dans la facture assureur / entreprise '.$inclusion->number,
            'detail' => $inclusion->client?->name,
            'url' => route('invoices.show', $inclusion),
        ]);
    }
    if ($invoice->status === 'annulee') {
        $events->push([
            'at' => $invoice->updated_at,
            'tone' => 'danger',
            'title' => 'Facture annulée',
            'detail' => null,
            'url' => null,
        ]);
    }
    $events = $events->sortBy(fn ($e) => $e['at']?->timestamp ?? 0)->values();
    $dot = [
        'neutral' => 'bg-gray-400',
        'info' => 'bg-info',
        'success' => 'bg-success',
        'danger' => 'bg-danger',
    ];
@endphp

<section class="rounded-2xl bg-white p-6 shadow-card" aria-labelledby="invoice-history-title">
    <h3 id="invoice-history-title" class="mb-4 text-lg font-semibold text-gray-800">Historique</h3>
    <ol class="relative space-y-4 border-l border-ink-100 pl-5">
        @foreach ($events as $event)
            <li class="relative">
                <span class="absolute -left-[25px] top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-white {{ $dot[$event['tone']] }}" aria-hidden="true"></span>
                <p class="text-sm font-medium text-ink-900">
                    @if ($event['url'])
                        <a href="{{ $event['url'] }}" class="link">{{ $event['title'] }}</a>
                    @else
                        {{ $event['title'] }}
                    @endif
                </p>
                <p class="text-xs text-ink-600">
                    {{ $event['at']?->format('d/m/Y H:i') }}@if ($event['detail']) · {{ $event['detail'] }}@endif
                </p>
            </li>
        @endforeach
    </ol>
</section>
