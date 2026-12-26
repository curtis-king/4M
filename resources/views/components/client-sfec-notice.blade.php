@props(['issues' => 'sfecIssues()'])
{{-- Avertissement non bloquant, mis à jour pendant la saisie. --}}
<div role="status" aria-live="polite" {{ $attributes }}>
    <template x-if="{{ $issues }}.length">
        <div class="rounded-lg border border-amber-200 bg-warning-soft px-4 py-3 text-sm text-warning">
            <p class="font-medium">Fiche incomplète pour la facturation SFEC</p>
            <p class="mt-0.5"><span x-text="{{ $issues }}.join(', ')"></span>. Vous pouvez enregistrer ce client, mais ses factures ne pourront pas être certifiées avant d'avoir complété sa fiche.</p>
        </div>
    </template>
</div>
