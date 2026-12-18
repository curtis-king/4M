@php $crumbs = \App\Support\Navigation::breadcrumb(); @endphp
@if ($crumbs)
    <nav aria-label="Fil d'Ariane" class="min-w-0">
        <ol class="flex min-w-0 items-center gap-1.5 text-sm">
            @foreach ($crumbs as $crumb)
                <li class="flex min-w-0 items-center gap-1.5 {{ $loop->last ? '' : 'hidden sm:flex' }}">
                    @unless ($loop->first)
                        <svg class="hidden h-4 w-4 shrink-0 text-ink-200 sm:block" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
                    @endunless
                    @if ($crumb['url'])
                        <a href="{{ $crumb['url'] }}" class="truncate text-ink-600 hover:text-brand-700">{{ $crumb['label'] }}</a>
                    @elseif ($loop->last)
                        <span class="truncate font-medium text-ink-900" aria-current="page">{{ $crumb['label'] }}</span>
                    @else
                        <span class="truncate text-ink-400">{{ $crumb['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
