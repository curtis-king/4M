@php
    $label = ucfirst($date->locale('fr')->isoFormat('dddd D MMMM YYYY'));
    $previous = $date->copy()->subDay()->toDateString();
    $next = $date->copy()->addDay()->toDateString();
    $isToday = $date->isToday();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-ink-900">Caisse du jour</h2>
                <p class="mt-0.5 text-sm text-ink-600">{{ $label }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('payments.daily', ['date' => $previous]) }}" class="btn btn-secondary btn-sm" aria-label="Jour précédent">‹</a>
                <form method="GET">
                    <input type="date" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()" aria-label="Date de la caisse"
                        class="rounded-lg border-gray-300 py-1.5 text-sm shadow-sm">
                </form>
                @unless ($isToday)
                    <a href="{{ route('payments.daily', ['date' => $next]) }}" class="btn btn-secondary btn-sm" aria-label="Jour suivant">›</a>
                @endunless
                <button type="button" onclick="window.print()" class="btn btn-primary">Imprimer la clôture</button>
            </div>
        </div>
    </x-slot>

    <div class="py-6 print:py-0">
        <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">

            {{-- En-tête imprimé --}}
            <div class="hidden print:block">
                <h1 class="text-lg font-bold">Clôture de caisse — {{ $label }}</h1>
                <p class="text-sm">Centre 4M de Santé du Diagnostic et de l'Expertise · Imprimé le {{ now()->format('d/m/Y à H:i') }} par {{ auth()->user()->name }}</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-2xl bg-white p-5 shadow-card sm:col-span-1">
                    <p class="overline">Total encaissé</p>
                    <p class="mt-2 text-3xl font-bold tabular-nums text-ink-900">{{ \App\Support\Ui::money($total) }} <span class="text-base font-medium text-ink-400">FCFA</span></p>
                    <p class="mt-1 text-sm text-ink-600">{{ $payments->count() }} {{ $payments->count() > 1 ? 'encaissements' : 'encaissement' }}</p>
                </div>
                <div class="rounded-2xl bg-white p-5 shadow-card sm:col-span-2">
                    <p class="overline mb-3">Par mode de paiement</p>
                    @if ($byMethod->isEmpty())
                        <p class="text-sm text-ink-400">Aucun encaissement ce jour.</p>
                    @else
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
                            @foreach ($byMethod as $method => $row)
                                <div class="flex justify-between gap-3 border-b border-ink-100 pb-1">
                                    <dt class="text-ink-600">{{ \App\Support\Ui::label($method) }} <span class="text-ink-400">({{ $row['count'] }})</span></dt>
                                    <dd class="font-semibold tabular-nums">{{ \App\Support\Ui::money($row['total']) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="mt-3 text-xs text-ink-600">
                            Patients : {{ \App\Support\Ui::money($byPayer['patient'] ?? 0) }} FCFA ·
                            Assurances : {{ \App\Support\Ui::money($byPayer['assurance'] ?? 0) }} FCFA
                        </p>
                    @endif
                </div>
            </div>

            <section class="overflow-hidden rounded-2xl bg-white shadow-card">
                <header class="border-b border-ink-100 px-5 py-4">
                    <h3 class="text-base font-semibold text-ink-900">Détail des encaissements</h3>
                </header>
                @if ($payments->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-ink-400">Aucun encaissement enregistré ce jour.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-ink-25 text-left text-xs font-medium uppercase text-ink-600">
                                <tr>
                                    <th class="px-5 py-3">Heure</th>
                                    <th class="px-5 py-3">Facture</th>
                                    <th class="px-5 py-3">Client / patient</th>
                                    <th class="px-5 py-3">Mode</th>
                                    <th class="px-5 py-3 text-right">Montant</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100">
                                @foreach ($payments as $payment)
                                    <tr>
                                        <td class="px-5 py-2.5 tabular-nums text-ink-600">{{ $payment->created_at?->format('H:i') }}</td>
                                        <td class="px-5 py-2.5"><a href="{{ route('invoices.show', $payment->invoice) }}" class="link print:no-underline">{{ $payment->invoice->number }}</a></td>
                                        <td class="px-5 py-2.5 text-ink-600">
                                            {{ $payment->invoice->visit?->assured_name ?? $payment->invoice->recipient_name }}
                                            @if ($payment->payer === 'assurance')<span class="text-xs text-info">· assurance</span>@endif
                                        </td>
                                        <td class="px-5 py-2.5 text-ink-600">{{ \App\Support\Ui::label($payment->method) }}{{ $payment->reference ? ' · '.$payment->reference : '' }}</td>
                                        <td class="px-5 py-2.5 text-right font-medium tabular-nums {{ $payment->amount < 0 ? 'text-danger' : '' }}">
                                            @if ($payment->amount < 0)<span class="mr-1 text-xs font-normal">Remboursement</span>@endif
                                            {{ \App\Support\Ui::money($payment->amount) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="bg-ink-25 font-semibold">
                                    <td colspan="4" class="px-5 py-3 text-right">Total</td>
                                    <td class="px-5 py-3 text-right tabular-nums">{{ \App\Support\Ui::money($total) }} FCFA</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </section>

            <div class="hidden grid-cols-2 gap-12 pt-10 text-sm print:grid">
                <p class="border-t border-ink-400 pt-2">Caisse remise par :</p>
                <p class="border-t border-ink-400 pt-2">Reçue et vérifiée par :</p>
            </div>
        </div>
    </div>
</x-app-layout>
