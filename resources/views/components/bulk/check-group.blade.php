@props(['ids', 'label' => 'le groupe'])
@php $json = json_encode(array_values(array_map('intval', $ids))); @endphp
<input type="checkbox" class="rounded border-ink-200 text-primary-600 focus:ring-primary-500"
    aria-label="Tout sélectionner dans {{ $label }}"
    :checked="groupAll({{ $json }})" :indeterminate="groupSome({{ $json }})" @click.stop="toggleGroup({{ $json }})">
