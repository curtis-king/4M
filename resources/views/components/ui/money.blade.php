@props(['amount', 'currency' => 'XAF', 'unit' => true])
<span {{ $attributes->merge(['class' => 'whitespace-nowrap tabular-nums']) }}>{{ \App\Support\Ui::money($amount) }}@if ($unit) <span class="text-[0.85em] font-normal text-ink-600">{{ \App\Support\Ui::currency($currency) }}</span>@endif</span>
