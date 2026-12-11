@props(['values' => [], 'color' => 'brand'])
{{-- Grafic mic cu bare (ex. ultimele 6 luni); ultima bară = luna curentă, evidențiată. values: [['label' => 'dec', 'value' => 123.4], …] --}}
@php
    $max = max(1, ...array_map(fn ($v) => (float) $v['value'], $values ?: [['value' => 0]]));
    $n = max(1, count($values));
    $tones = ['brand' => ['#fdba74', '#ea580c'], 'green' => ['#86efac', '#16a34a'], 'blue' => ['#93c5fd', '#2563eb']][$color] ?? ['#d1d5db', '#4b5563'];
@endphp
<div {{ $attributes->merge(['class' => 'flex items-end gap-1.5']) }} aria-hidden="true">
    @foreach ($values as $i => $v)
        <div class="flex min-w-0 flex-1 flex-col items-center gap-1" title="{{ $v['label'] }}: {{ \App\Shared\Support\Format::money($v['value']) }}">
            <div class="flex h-10 w-full items-end">
                @if ((float) $v['value'] > 0)
                    <div class="w-full rounded-sm" style="height: {{ max(6, round($v['value'] / $max * 100)) }}%; background: {{ $i === $n - 1 ? $tones[1] : $tones[0] }}"></div>
                @else
                    <div class="h-px w-full bg-gray-200"></div>
                @endif
            </div>
            <span class="text-[10px] leading-none text-ink-muted">{{ $v['label'] }}</span>
        </div>
    @endforeach
</div>
