@props(['value', 'label' => null])
@php
    $tone = \App\Support\Ui::tone($value);
@endphp
<span {{ $attributes->merge(['class' => 'badge badge-'.$tone]) }}>{{ $label ?? \App\Support\Ui::label($value) }}</span>
