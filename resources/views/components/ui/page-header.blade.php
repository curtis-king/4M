@props(['title', 'subtitle' => null])
<div class="flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <h1 class="text-[22px] font-semibold leading-tight text-ink-900">{{ $title }}</h1>
        @if ($subtitle || isset($meta))
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-600">
                @if ($subtitle)<span>{{ $subtitle }}</span>@endif
                {{ $meta ?? '' }}
            </div>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
