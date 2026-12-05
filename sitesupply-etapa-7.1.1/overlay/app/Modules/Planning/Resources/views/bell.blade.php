@php $tones = ['red' => 'bg-red-500', 'brand' => 'bg-brand-500', 'green' => 'bg-green-500', 'blue' => 'bg-blue-500', 'amber' => 'bg-amber-500', 'gray' => 'bg-gray-400']; @endphp
<div x-data="{ open: false }" class="relative" wire:poll.120s.visible>
    <button type="button" x-on:click="open = !open" class="relative rounded-lg p-2 text-ink-muted hover:bg-gray-100 hover:text-ink" aria-label="Atenționări">
        <x-icon name="bell" class="size-6" />
        @if ($unread > 0)
            <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-semibold text-white">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>

    <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
         @class(['absolute z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-line bg-white shadow-xl', 'right-0' => $align === 'right', 'left-0' => $align !== 'right'])>
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <p class="text-sm font-semibold">Atenționări</p>
            @if ($unread > 0)<button type="button" wire:click="markAllRead" class="text-xs font-medium text-brand-700 hover:underline">Marchează citite</button>@endif
        </div>
        <ul class="max-h-96 divide-y divide-line overflow-y-auto">
            @forelse ($items as $n)
                <li wire:key="bn-{{ $n->id }}">
                    <button type="button" wire:click="open('{{ $n->id }}')" @class(['flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-gray-50', 'bg-brand-50/40' => ! $n->read_at])>
                        <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-gray-200' : ($tones[$n->data['color'] ?? 'gray'] ?? 'bg-gray-400') }}"></span>
                        <span class="min-w-0">
                            <span class="block text-sm font-medium text-ink">{{ $n->data['title'] ?? '' }}</span>
                            <span class="block truncate text-xs text-ink-muted">{{ $n->data['body'] ?? '' }}</span>
                            <span class="block text-[11px] text-ink-muted">{{ $n->created_at->diffForHumans() }}</span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-ink-muted">Nicio atenționare. Se verifică automat în fiecare dimineață.</li>
            @endforelse
        </ul>
        <a href="{{ route('notifications.index') }}" wire:navigate class="block border-t border-line px-4 py-2.5 text-center text-sm font-medium text-brand-700 hover:bg-gray-50">Toate atenționările</a>
    </div>
</div>
