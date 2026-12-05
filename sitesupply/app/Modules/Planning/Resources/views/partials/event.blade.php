@use('App\Shared\Support\Format')
@php
    $icons = ['comanda' => 'document', 'livrare' => 'truck', 'necesar' => 'building', 'memento' => 'clipboard'];
    $tones = [
        'red' => 'bg-red-50 text-red-600', 'brand' => 'bg-brand-50 text-brand-600', 'green' => 'bg-green-50 text-green-600',
        'blue' => 'bg-blue-50 text-blue-600', 'amber' => 'bg-amber-50 text-amber-600', 'gray' => 'bg-gray-100 text-gray-500',
    ];
@endphp
<div class="flex items-start gap-3 px-4 py-3 sm:px-5">
    <span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg {{ $tones[$event['color']] ?? $tones['gray'] }}">
        <x-icon :name="$icons[$event['type']] ?? 'dots'" class="size-5" />
    </span>
    <a href="{{ $event['url'] }}" wire:navigate class="min-w-0 flex-1">
        <p class="font-medium text-ink">{{ $event['title'] }}</p>
        <p class="text-sm text-ink-muted">{{ $event['subtitle'] }}</p>
    </a>
    <div class="shrink-0 text-right">
        <p @class(['text-sm font-medium tabular-nums', 'text-red-600' => $event['overdue'], 'text-ink' => ! $event['overdue']])>{{ $event['date']->format('d.m') }}</p>
        @if ($event['overdue'])<p class="text-xs text-red-600">{{ (int) $event['date']->diffInDays(today()) }} zile</p>@endif
        @if (! empty($event['reminder_id']))
            <div class="mt-1 flex justify-end gap-1">
                <button type="button" wire:click="completeReminder({{ $event['reminder_id'] }})" class="rounded-md p-1 text-ink-muted hover:bg-green-50 hover:text-green-600" title="Rezolvat"><x-icon name="check" class="size-4" /></button>
                <button type="button" wire:click="editReminder({{ $event['reminder_id'] }})" class="rounded-md p-1 text-ink-muted hover:bg-gray-100 hover:text-ink" title="Editează"><x-icon name="pencil" class="size-4" /></button>
            </div>
        @endif
    </div>
</div>
