@props([
    'ordered' => 0,
    'delivered' => 0,
    'unit' => 'buc',
    'compact' => false,
])

@php
    $ordered = (float) $ordered;
    $delivered = (float) $delivered;
    $rest = max(0, $ordered - $delivered);
    $pct = $ordered > 0 ? min(100, round($delivered / $ordered * 100)) : 0;
    $over = $delivered > $ordered;
    $fmt = fn ($n) => rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    $bar = $over ? 'bg-red-500' : ($pct >= 100 ? 'bg-green-500' : ($pct > 0 ? 'bg-brand-500' : 'bg-gray-300'));
@endphp

{{-- Bara Comandat / Livrat / Rest, folosită în situații și dashboard-ul de șantier --}}
<div {{ $attributes->merge(['class' => 'w-full']) }}>
    <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full rounded-full {{ $bar }}" style="width: {{ $pct }}%"></div>
    </div>

    @unless ($compact)
        <div class="mt-1.5 flex flex-wrap justify-between gap-x-3 text-xs tabular-nums text-ink-muted">
            <span>Comandat <strong class="font-medium text-ink">{{ $fmt($ordered) }}</strong></span>
            <span>Livrat <strong class="font-medium text-ink">{{ $fmt($delivered) }}</strong></span>
            <span>
                @if ($over)
                    <strong class="font-medium text-red-600">+{{ $fmt($delivered - $ordered) }} peste</strong>
                @else
                    Rest <strong @class(['font-medium', 'text-green-600' => $rest == 0, 'text-ink' => $rest > 0])>{{ $fmt($rest) }}</strong>
                @endif
                {{ $unit }}
            </span>
        </div>
    @endunless
</div>
