@props(['id', 'label' => null])
<input type="checkbox" class="rounded border-ink-200 text-primary-600 focus:ring-primary-500"
    aria-label="{{ $label ? 'Sélectionner '.$label : 'Sélectionner la ligne' }}"
    :checked="isSelected({{ (int) $id }})" @click="toggle({{ (int) $id }}, $event)">
