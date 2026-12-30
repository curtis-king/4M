@php
    $hasSuccess = session()->has('success');
    $hasError = session()->has('error');
    $hasValidation = isset($errors) && $errors->any();
    $bulkIgnored = session('bulk_ignored', []);
    $bulkLinks = session('bulk_links', []);
    $bulkDone = session()->has('bulk_ignored');
@endphp

@if ($hasSuccess || $hasError || $hasValidation || $bulkIgnored)
    <div {{ $attributes->merge(['class' => 'space-y-3']) }}>
        @if ($hasSuccess)
            <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                <svg class="w-4 h-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                {{ session('success') }}
            </div>
        @endif

        @if ($hasError)
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                <svg class="w-4 h-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
                {{ session('error') }}
            </div>
        @endif

        @if ($bulkDone)
            <span data-bulk-done hidden></span>
        @endif

        @if ($bulkLinks)
            <div class="flex flex-wrap gap-3 text-sm">
                @foreach ($bulkLinks as $link)
                    <a href="{{ $link['url'] }}" class="link font-medium">{{ $link['label'] }} →</a>
                @endforeach
            </div>
        @endif

        @if ($bulkIgnored)
            <details class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" open>
                <summary class="cursor-pointer font-medium">
                    {{ count($bulkIgnored) }} {{ count($bulkIgnored) > 1 ? 'éléments ignorés' : 'élément ignoré' }}
                </summary>
                <ul class="mt-2 list-disc space-y-0.5 pl-5">
                    @foreach (array_slice($bulkIgnored, 0, 50) as $item)
                        <li><span class="font-medium">{{ $item['label'] }}</span> — {{ $item['reason'] }}</li>
                    @endforeach
                    @if (count($bulkIgnored) > 50)
                        <li>… et {{ count($bulkIgnored) - 50 }} autres.</li>
                    @endif
                </ul>
            </details>
        @endif

        @if ($hasValidation)
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg text-sm">
                <p class="font-medium">Veuillez corriger les erreurs suivantes :</p>
                <ul class="mt-1 list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif
