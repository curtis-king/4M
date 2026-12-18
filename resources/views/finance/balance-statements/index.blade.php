<x-app-layout>
    <x-slot name="header">
        <div class="flex items-start justify-between flex-wrap gap-3">
            <div class="leading-tight">
                <h1 class="text-base font-semibold text-gray-900 sm:text-lg">Balance client</h1>
                <p class="text-xs text-gray-400 sm:text-sm">Contrôle des mouvements de factures et d'encaissements</p>
            </div>
            <div class="flex items-center gap-2">
                @if ($selected && $statement)
                    <a href="{{ route('finance.balance.print', ['client_id' => $selected->id, 'date_from' => $from->toDateString(), 'date_to' => $to->toDateString()]) }}"
                        target="_blank"
                        class="inline-flex items-center gap-2 bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-3 py-2 rounded-lg transition">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0M6.34 18l.229 2.523a1.125 1.125 0 001.12 1.227h8.622a1.125 1.125 0 001.12-1.227L17.66 18M6.34 18H4.75A1.75 1.75 0 013 16.25v-4.875c0-1.036.84-1.875 1.875-1.875h14.25A1.875 1.875 0 0121 11.375v4.875A1.75 1.75 0 0119.25 18H17.66M6.34 18h11.32M6.75 7.5V4.875c0-.621.504-1.125 1.125-1.125h8.25c.621 0 1.125.504 1.125 1.125V7.5" />
                        </svg>
                        Imprimer / PDF
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="space-y-6 p-4 sm:p-6 lg:p-8">
        {{-- Filtres --}}
        <div class="rounded-2xl bg-white p-5 shadow-card">
            <form method="GET" action="{{ route('finance.balance.index') }}" class="flex flex-wrap items-end gap-3">
                <div class="min-w-[260px] flex-1">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Client</label>
                    <select name="client_id" class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                        <option value="">— Tous les clients (soldes) —</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected((string) request('client_id') === (string) $client->id)>
                                {{ $client->name }}@if ($client->company_name && $client->company_name !== $client->name) — {{ $client->company_name }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Du</label>
                    <input type="date" name="date_from" placeholder="Du jj/mm/aaaa" value="{{ $from->toDateString() }}" class="rounded-lg border-gray-300 shadow-sm text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Au</label>
                    <input type="date" name="date_to" placeholder="Au jj/mm/aaaa" value="{{ $to->toDateString() }}" class="rounded-lg border-gray-300 shadow-sm text-sm">
                </div>
                <button type="submit" class="inline-flex items-center gap-2 bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-5 py-2 rounded-lg transition">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                    Afficher
                </button>
                @if ($selected)
                    <a href="{{ route('finance.balance.index') }}" class="text-sm text-gray-500 hover:text-gray-800 px-2 py-2">Réinitialiser</a>
                @endif
            </form>

            @if ($errors->any())
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif
        </div>

        @if (! $selected)
            {{-- Vue d'ensemble : soldes de tous les clients --}}
            <div class="rounded-2xl bg-white shadow-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-6 py-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-800">Soldes par client</h3>
                        <p class="text-xs text-gray-400">Toutes périodes · factures non annulées · solde = facturé − encaissé</p>
                    </div>
                    <span class="text-xs text-gray-400">{{ $balances->count() }} client(s) avec activité</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Client</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Facturé</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Encaissé</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Solde</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($balances as $row)
                                @php
                                    $rowBalance = (float) $row['balance'];
                                    $balanceClass = $rowBalance > 0 ? 'text-rose-600' : ($rowBalance < 0 ? 'text-emerald-600' : 'text-gray-400');
                                @endphp
                                <tr class="transition hover:bg-gray-50/60">
                                    <td class="px-6 py-3">
                                        <a href="{{ route('finance.balance.index', ['client_id' => $row['client']->id, 'date_from' => $from->toDateString(), 'date_to' => $to->toDateString()]) }}"
                                            class="text-sm font-medium text-gray-900 hover:text-primary-600">
                                            {{ $row['client']->name }}
                                        </a>
                                        <div class="text-xs text-gray-400">
                                            {{ $row['client']->display_type }}
                                            · {{ $row['invoice_count'] }} facture(s)
                                            · {{ $row['payment_count'] }} encaissement(s)
                                        </div>
                                    </td>
                                    <td class="px-6 py-3 text-right text-sm text-gray-700">{{ number_format($row['invoiced'], 0, ',', ' ') }} FCFA</td>
                                    <td class="px-6 py-3 text-right text-sm text-emerald-600">{{ number_format($row['paid'], 0, ',', ' ') }} FCFA</td>
                                    <td class="px-6 py-3 text-right text-sm font-semibold {{ $balanceClass }}">{{ number_format($rowBalance, 0, ',', ' ') }} FCFA</td>
                                    <td class="px-6 py-3 text-right">
                                        <a href="{{ route('finance.balance.index', ['client_id' => $row['client']->id, 'date_from' => $from->toDateString(), 'date_to' => $to->toDateString()]) }}"
                                            class="inline-flex items-center gap-1 text-sm font-medium text-primary-600 hover:text-primary-700">
                                            Ouvrir
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                                            </svg>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-16 text-center text-sm text-gray-400">Aucun mouvement client enregistré.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            @php
                $opening = (float) $statement['opening_balance'];
                $closing = (float) $statement['closing_balance'];
                $openingClass = $opening > 0 ? 'text-rose-600' : ($opening < 0 ? 'text-emerald-600' : 'text-gray-500');
                $closingClass = $closing > 0 ? 'text-rose-600' : ($closing < 0 ? 'text-emerald-600' : 'text-gray-500');
                $closingLabel = $closing > 0 ? 'Solde dû' : ($closing < 0 ? 'Crédit client' : 'Solde soldé');
            @endphp

            {{-- En-tête client --}}
            <div class="flex flex-wrap items-center gap-4 rounded-2xl bg-white p-5 shadow-card">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-sm font-semibold text-primary-700">
                    {{ collect(explode(' ', $selected->name))->map(fn ($part) => strtoupper(substr($part, 0, 1)))->take(2)->implode('') }}
                </div>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-lg font-semibold text-gray-900">{{ $selected->name }}</h2>
                    <p class="text-sm text-gray-500">
                        {{ $selected->display_type }}
                        @if ($selected->phone) · {{ $selected->phone }} @endif
                        @if ($selected->email) · {{ $selected->email }} @endif
                    </p>
                    <p class="text-xs text-gray-400">Période du {{ $from->format('d/m/Y') }} au {{ $to->format('d/m/Y') }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ $closingLabel }}</p>
                    <p class="text-2xl font-bold {{ $closingClass }}">{{ number_format(abs($closing), 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></p>
                </div>
            </div>

            {{-- KPI --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl bg-white p-5 shadow-card">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Solde reporté</p>
                    <p class="mt-2 text-xl font-bold {{ $openingClass }}">{{ number_format($opening, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></p>
                    <p class="mt-1 text-xs text-gray-400">Au {{ $from->copy()->subDay()->format('d/m/Y') }}</p>
                </div>
                <div class="rounded-2xl bg-white p-5 shadow-card">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Total facturé</p>
                    <p class="mt-2 text-xl font-bold text-violet-600">{{ number_format($statement['total_debit'], 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></p>
                    <p class="mt-1 text-xs text-gray-400">{{ $statement['invoice_count'] }} facture(s) sur la période</p>
                </div>
                <div class="rounded-2xl bg-white p-5 shadow-card">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Total encaissé</p>
                    <p class="mt-2 text-xl font-bold text-emerald-600">{{ number_format($statement['total_credit'], 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></p>
                    <p class="mt-1 text-xs text-gray-400">{{ $statement['payment_count'] }} encaissement(s) sur la période</p>
                </div>
                <div class="rounded-2xl bg-white p-5 shadow-card">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ $closingLabel }}</p>
                    <p class="mt-2 text-xl font-bold {{ $closingClass }}">{{ number_format(abs($closing), 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></p>
                    <p class="mt-1 text-xs text-gray-400">Au {{ $to->format('d/m/Y') }}</p>
                </div>
            </div>

            {{-- Mouvements --}}
            <div class="rounded-2xl bg-white shadow-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-6 py-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-800">Mouvements du compte</h3>
                        <p class="text-xs text-gray-400">Débit = facture émise · Crédit = encaissement · Solde progressif</p>
                    </div>
                    @if ($statement['last_payment_at'])
                        <span class="text-xs text-gray-400">Dernier encaissement : {{ \Carbon\Carbon::parse($statement['last_payment_at'])->format('d/m/Y') }}</span>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Pièce</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Libellé</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Débit</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Crédit</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Solde</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr class="bg-gray-50/70">
                                <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-500">{{ $from->copy()->subDay()->format('d/m/Y') }}</td>
                                <td colspan="2" class="px-6 py-3 text-sm font-medium text-gray-700">Solde reporté</td>
                                <td class="px-6 py-3 text-right text-sm text-gray-300">—</td>
                                <td class="px-6 py-3 text-right text-sm text-gray-300">—</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-semibold {{ $openingClass }}">{{ number_format($opening, 0, ',', ' ') }}</td>
                            </tr>

                            @forelse ($statement['movements'] as $movement)
                                @php
                                    $movementBalance = (float) $movement['balance'];
                                @endphp
                                <tr class="transition hover:bg-gray-50/60">
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">{{ $movement['date']->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm">
                                        @if ($movement['url'])
                                            <a href="{{ $movement['url'] }}" target="_blank" class="font-medium text-primary-600 hover:text-primary-700">{{ $movement['piece'] }}</a>
                                        @else
                                            <span class="font-medium text-gray-700">{{ $movement['piece'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-3 text-sm text-gray-700">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span>{{ $movement['label'] }}</span>
                                            @if ($movement['type'] === 'invoice' && $movement['status'])
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium {{ $movement['status_badge'] }}">
                                                    {{ \App\Support\Ui::label($movement['status']) }}
                                                </span>
                                            @endif
                                            @if ($movement['type'] === 'payment')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">Encaissement</span>
                                            @endif
                                        </div>
                                        @if ($movement['due_date'])
                                            <div class="mt-0.5 text-xs text-gray-400">Échéance : {{ $movement['due_date']->format('d/m/Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-medium {{ $movement['debit'] > 0 ? 'text-rose-600' : 'text-gray-300' }}">
                                        {{ $movement['debit'] > 0 ? number_format($movement['debit'], 0, ',', ' ') : '—' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-medium {{ $movement['credit'] > 0 ? 'text-emerald-600' : 'text-gray-300' }}">
                                        {{ $movement['credit'] > 0 ? number_format($movement['credit'], 0, ',', ' ') : '—' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-semibold {{ $movementBalance < 0 ? 'text-emerald-600' : 'text-gray-900' }}">
                                        {{ number_format($movementBalance, 0, ',', ' ') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-14 text-center">
                                        <p class="text-sm text-gray-500">Aucun mouvement sur la période sélectionnée.</p>
                                        <p class="mt-1 text-xs text-gray-400">Le solde reporté reste inchangé.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-gray-50">
                            <tr class="font-semibold text-gray-900">
                                <td colspan="3" class="px-6 py-3 text-right text-sm">Totaux de la période</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-rose-600">{{ number_format($statement['total_debit'], 0, ',', ' ') }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-emerald-600">{{ number_format($statement['total_credit'], 0, ',', ' ') }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm {{ $closingClass }}">{{ number_format($closing, 0, ',', ' ') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
