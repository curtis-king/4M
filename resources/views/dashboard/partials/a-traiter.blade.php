@php $todo = \App\Support\Todo::items(auth()->user()); @endphp
<section aria-labelledby="todo-title" class="rounded-2xl bg-white p-5 shadow-card">
    <div class="mb-3 flex items-center justify-between gap-3">
        <h2 id="todo-title" class="text-base font-semibold text-ink-900">À traiter</h2>
    </div>
    @if ($todo === [])
        <p class="flex items-center gap-2 text-sm text-success">
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/></svg>
            Rien en attente : tout est à jour.
        </p>
    @else
        @php
            $tones = [
                'danger' => 'border-danger/20 bg-danger-soft text-danger',
                'warning' => 'border-warning/30 bg-warning-soft text-ink-900',
                'info' => 'border-info/20 bg-info-soft text-info',
            ];
        @endphp
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($todo as $item)
                <li>
                    <a href="{{ $item['url'] }}" class="flex h-full items-center gap-3 rounded-xl border px-4 py-3 transition hover:shadow-sm {{ $tones[$item['tone']] ?? $tones['info'] }}">
                        <span class="text-2xl font-bold tabular-nums">{{ $item['count'] }}</span>
                        <span class="min-w-0 text-sm leading-snug text-ink-800">
                            {{ $item['label'] }}
                            @if ($item['detail'])
                                <span class="block font-semibold">{{ $item['detail'] }}</span>
                            @endif
                        </span>
                        <svg class="ml-auto h-4 w-4 shrink-0 opacity-60" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 011.06 0l4.25 4.25a.75.75 0 010 1.06l-4.25 4.25a.75.75 0 01-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 010-1.06z" clip-rule="evenodd"/></svg>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
