@props(['subject', 'limit' => 8, 'title' => 'Historique des modifications'])

@if (auth()->check() && auth()->user()->can('view audit log'))
    @php
        $logs = \App\Models\AuditLog::query()
            ->forSubject($subject)
            ->latest('id')
            ->limit((int) $limit)
            ->get();
        $historyUrl = route('activity.index', [
            'type' => $subject->getMorphClass(),
            'entity_id' => $subject->getKey(),
        ]);
        $dots = [
            'success' => 'bg-success',
            'danger' => 'bg-danger',
            'info' => 'bg-info',
            'neutral' => 'bg-gray-400',
        ];
    @endphp

    <section class="rounded-2xl bg-white p-6 shadow-card" aria-labelledby="audit-timeline-title">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h3 id="audit-timeline-title" class="text-lg font-semibold text-gray-800">{{ $title }}</h3>
            <a href="{{ $historyUrl }}" class="text-xs font-medium text-primary-700 hover:underline">Tout l'historique →</a>
        </div>

        @if ($logs->isEmpty())
            <p class="text-sm text-gray-500">Aucune modification enregistrée pour le moment.</p>
        @else
            <ol class="relative space-y-4 border-l border-ink-100 pl-5">
                @foreach ($logs as $log)
                    @php
                        $summary = \App\Support\AuditFormatter::summary($log->changes, 3);
                        $tone = \App\Support\AuditFormatter::eventTone($log->event);
                    @endphp
                    <li class="relative">
                        <span class="absolute -left-[25px] top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-white {{ $dots[$tone] ?? $dots['neutral'] }}" aria-hidden="true"></span>
                        <p class="text-sm font-medium text-ink-900">
                            {{ \App\Support\AuditFormatter::eventLabel($log->event) }}
                            <span class="font-normal text-ink-600">par {{ $log->causer_name ?? 'Système' }}</span>
                        </p>
                        <p class="text-xs text-ink-600">{{ $log->created_at?->format('d/m/Y H:i') }}</p>
                        @if ($summary)
                            <p class="mt-0.5 text-xs text-ink-600">{{ $summary }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
@endif
