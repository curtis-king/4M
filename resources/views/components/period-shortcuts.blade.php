@props(['start', 'end'])
{{-- Raccourcis de période : remplissent les champs date dont les identifiants sont donnés. --}}
@php
    $today = now()->startOfDay();
    $periods = [
        'Ce mois' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        'Mois dernier' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
        'Ce trimestre' => [$today->copy()->startOfQuarter(), $today->copy()->endOfQuarter()],
        'Trimestre dernier' => [$today->copy()->subQuarterNoOverflow()->startOfQuarter(), $today->copy()->subQuarterNoOverflow()->endOfQuarter()],
        'Cette année' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }} role="group" aria-label="Raccourcis de période">
    @foreach ($periods as $label => [$from, $to])
        <button type="button" class="rounded-full bg-ink-100 px-3 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-200"
            data-period-start="{{ $from->toDateString() }}" data-period-end="{{ $to->toDateString() }}"
            onclick="applyPeriodShortcut(this, '{{ $start }}', '{{ $end }}')">{{ $label }}</button>
    @endforeach
</div>
@once
    <script>
        function applyPeriodShortcut(button, startId, endId) {
            const start = document.getElementById(startId);
            const end = document.getElementById(endId);
            start.value = button.dataset.periodStart;
            end.value = button.dataset.periodEnd;
            // Les deux dates sont posées avant de prévenir l'écran, une seule fois.
            start.dispatchEvent(new Event('input', { bubbles: true }));
            end.dispatchEvent(new Event('input', { bubbles: true }));
            end.dispatchEvent(new Event('change', { bubbles: true }));
        }
    </script>
@endonce
