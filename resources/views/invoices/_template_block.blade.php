{{-- Bloc ajouté par l'administrateur : texte libre (toujours échappé) ou séparation. --}}
@if ($block['type'] === 'separator')
    <hr style="margin: 12px 0; border: 0; border-top: 1px solid #94a3b8;">
@elseif ($block['type'] === 'text' && ($block['title'] !== '' || $block['body'] !== ''))
    <div style="margin: 10px 0; text-align: {{ $block['align'] }}; break-inside: avoid;@if ($block['boxed']) border: 1px solid #94a3b8; padding: 6px 9px;@endif">
        @if ($block['title'] !== '')<div style="color: #14532d; font-weight: bold;">{{ $block['title'] }}</div>@endif
        @if ($block['body'] !== ''){!! nl2br(e($block['body'])) !!}@endif
    </div>
@endif
