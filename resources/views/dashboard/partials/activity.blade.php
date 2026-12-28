@if (auth()->check() && auth()->user()->can('view audit log'))
    @php
        $recentAudit = \App\Models\AuditLog::query()->latest('id')->limit(8)->get();
    @endphp
    <section aria-labelledby="recent-activity-title" class="rounded-2xl bg-white shadow-card overflow-hidden">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
            <h2 id="recent-activity-title" class="text-sm font-semibold text-gray-800">Dernières modifications</h2>
            <a href="{{ route('activity.index') }}" class="text-xs font-medium text-primary-600 hover:text-primary-700">Journal d'activité →</a>
        </div>
        @if ($recentAudit->isEmpty())
            <p class="px-6 py-8 text-center text-sm text-gray-400">Aucune activité enregistrée.</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach ($recentAudit as $log)
                    @php
                        $summary = \App\Support\AuditFormatter::summary($log->changes, 2);
                        $url = \App\Support\AuditCatalog::urlFor($log);
                    @endphp
                    <li class="flex items-start gap-3 px-6 py-3">
                        <span class="mt-0.5 inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-medium {{ \App\Support\AuditFormatter::eventBadgeClasses($log->event) }}">
                            {{ \App\Support\AuditFormatter::eventLabel($log->event) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm text-gray-900">
                                @if ($url)
                                    <a href="{{ $url }}" class="font-medium text-primary-700 hover:underline">{{ $log->auditable_label ?: \App\Support\AuditCatalog::singular($log->auditable_type) }}</a>
                                @else
                                    <span class="font-medium">{{ $log->auditable_label ?: \App\Support\AuditCatalog::singular($log->auditable_type) }}</span>
                                @endif
                            </div>
                            <div class="text-xs text-gray-400">
                                {{ $log->created_at?->format('d/m/Y H:i') }} · {{ $log->causer_name ?? 'Système' }}
                            </div>
                            @if ($summary)
                                <div class="mt-0.5 text-xs text-gray-600">{{ $summary }}</div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
