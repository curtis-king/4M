@php
    use App\Support\Navigation;

    $identity = \App\Models\CompanySetting::current();
    $navGroups = Navigation::visibleGroups();
    $activeRoute = Navigation::activeRoute($navGroups);
    $initials = collect(explode(' ', Auth::user()->name))
        ->filter()
        ->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))
        ->take(2)
        ->implode('');
@endphp

{{-- Voile mobile --}}
<div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" x-transition.opacity
    class="fixed inset-0 z-30 bg-ink-900/40 lg:hidden"></div>

<aside x-cloak
    class="print:hidden fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full transform flex-col border-r border-ink-100 bg-white transition-all duration-150 ease-out lg:static lg:translate-x-0"
    :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-[4.5rem]' : 'lg:w-64']"
    aria-label="Menu principal">

    {{-- Identité --}}
    <div class="flex h-16 shrink-0 items-center gap-3 border-b border-ink-100 px-4" :class="collapsed && 'lg:justify-center lg:px-0'">
        <img src="{{ $identity->logoUrl() }}" alt="" class="h-9 w-9 shrink-0 rounded-lg object-contain" />
        <div class="min-w-0 flex-1 leading-tight" :class="collapsed && 'lg:hidden'">
            <p class="truncate text-sm font-semibold text-ink-900">{{ $identity->displayName() }}</p>
            <p class="truncate text-xs text-ink-600">{{ $identity->displayTagline() }}</p>
        </div>
        <button type="button" @click="sidebarOpen = false" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-25 hover:text-ink-900 lg:hidden" aria-label="Fermer le menu">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>
    </div>

    {{-- Entrées --}}
    <nav class="flex-1 overflow-y-auto px-3 py-4">
        @foreach ($navGroups as $group)
            <div class="{{ $loop->first ? '' : 'mt-5' }}">
                <p class="overline mb-1 px-3" :class="collapsed && 'lg:sr-only'">{{ $group['label'] }}</p>
                <ul class="space-y-0.5">
                    @foreach ($group['items'] as $item)
                        @php $active = $item['route'] === $activeRoute; @endphp
                        <li>
                            <a href="{{ route($item['route']) }}"
                                @if ($active) aria-current="page" @endif
                                :title="collapsed ? @js($item['label']) : null"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors {{ $active ? 'bg-brand-50 text-brand-800' : 'text-ink-600 hover:bg-ink-25 hover:text-ink-900' }}"
                                :class="collapsed && 'lg:justify-center lg:px-0'">
                                <svg class="h-5 w-5 shrink-0 {{ $active ? 'text-brand-600' : 'text-ink-400' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    @foreach (Navigation::ICONS[$item['icon']] as $d)
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $d }}" />
                                    @endforeach
                                </svg>
                                <span class="truncate" :class="collapsed && 'lg:sr-only'">{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    {{-- Replier / déplier (ordinateur) --}}
    <div class="hidden border-t border-ink-100 px-3 py-2 lg:block">
        <button type="button" @click="toggleCollapsed()"
            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-xs font-medium text-ink-600 hover:bg-ink-25 hover:text-ink-900"
            :class="collapsed && 'justify-center px-0'"
            :aria-label="collapsed ? 'Déplier le menu' : 'Replier le menu'">
            <svg class="h-4 w-4 shrink-0 transition-transform" :class="collapsed && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m18.75 4.5-7.5 7.5 7.5 7.5m-6-15L5.25 12l7.5 7.5" />
            </svg>
            <span x-show="!collapsed">Replier le menu</span>
        </button>
    </div>

    {{-- Profil --}}
    <div class="relative border-t border-ink-100 p-3" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <div x-show="open" x-cloak x-transition.opacity
            class="absolute bottom-full left-3 right-3 z-50 mb-2 min-w-[12rem] rounded-lg border border-ink-100 bg-white py-1 shadow-lg">
            <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm text-ink-900 hover:bg-ink-25">Mon profil</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-ink-900 hover:bg-ink-25">Se déconnecter</button>
            </form>
        </div>
        <button type="button" @click="open = !open" :aria-expanded="open.toString()"
            class="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left hover:bg-ink-25"
            :class="collapsed && 'lg:justify-center lg:px-0'">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-800">{{ $initials }}</span>
            <span class="min-w-0 flex-1 leading-tight" :class="collapsed && 'lg:hidden'">
                <span class="block truncate text-sm font-medium text-ink-900">{{ Auth::user()->name }}</span>
                <span class="block truncate text-xs text-ink-600">{{ Auth::user()->getRoleNames()->map(fn ($r) => ucfirst($r))->implode(', ') ?: Auth::user()->email }}</span>
            </span>
            <svg class="h-4 w-4 shrink-0 text-ink-400" :class="collapsed && 'lg:hidden'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 0 1-1.06-.02L10 8.832 6.29 12.77a.75.75 0 1 1-1.08-1.04l4.25-4.5a.75.75 0 0 1 1.08 0l4.25 4.5a.75.75 0 0 1-.02 1.06Z" clip-rule="evenodd" />
            </svg>
        </button>
    </div>
</aside>
