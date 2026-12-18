@props(['current' => 'individuelle'])
{{-- Bascule entre visite individuelle et visite de groupe : un seul point d'entrée « Nouvelle visite ». --}}
<nav aria-label="Type de visite" class="inline-flex rounded-xl bg-ink-100 p-1 text-sm font-medium">
    @foreach (['individuelle' => ['Visite individuelle', route('visits.create')], 'groupe' => ['Visite de groupe (entreprise)', route('visits.grouped.create')]] as $mode => [$label, $url])
        <a href="{{ $url }}"
            @if ($mode === $current) aria-current="page" @endif
            class="rounded-lg px-3 py-1.5 transition {{ $mode === $current ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800' }}">
            {{ $label }}
        </a>
    @endforeach
</nav>
