@use('App\Modules\Inbox\Models\InboxItem')
<div>
    <x-page-header title="Inbox documente" subtitle="Ce trimit furnizorii pe email: facturile intră singure, avizele devin ciorne de recepție, confirmările le preiei cu un click." />

    @if (! $enabled)
        <x-card class="mb-5 border-amber-200 bg-amber-50/50">
            <p class="text-sm text-amber-900">Inboxul automat nu e pornit. Se pornește pe server, din fișierul .env (adresa de email și parola căsuței) – vezi DEPLOY-HOSTICO.md, secțiunea „Inbox automat”.</p>
        </x-card>
    @else
        <p class="mb-4 text-sm text-ink-muted">Adresa la care furnizorii trimit documentele: <strong class="text-ink">{{ $address }}</strong>. Se verifică la câteva minute.</p>
    @endif

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach (['nou' => 'De rezolvat', 'procesat' => 'Preluate', 'eroare' => 'Erori', 'ignorat' => 'Ignorate', 'toate' => 'Toate'] as $key => $label)
            <button type="button" wire:click="$set('status', '{{ $key }}')"
                    @class(['rounded-full border px-3 py-1.5 font-medium', 'border-brand-400 bg-brand-50 text-brand-800' => $status === $key, 'border-line bg-white text-ink-muted' => $status !== $key])>
                {{ $label }}@if ($key !== 'toate' && ($counts[$key] ?? 0)) <span class="ml-1 tabular-nums">{{ $counts[$key] }}</span>@endif
            </button>
        @endforeach
    </div>

    <x-card :padding="false">
        @if ($items->isEmpty())
            <x-empty-state icon="inbox" title="Nimic aici" text="Documentele primite pe email apar aici." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($items as $item)
                    <li wire:key="in-{{ $item->id }}" class="flex flex-col gap-3 px-4 py-3 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-ink">
                                <a href="{{ route('inbox.file', $item->id) }}" target="_blank" class="hover:underline">{{ $item->filename }}</a>
                                <span class="ml-1 text-xs font-normal text-ink-muted">{{ InboxItem::KINDS[$item->kind] ?? $item->kind }}</span>
                            </p>
                            <p class="truncate text-sm text-ink-muted">{{ $item->from_name ?: $item->from_email }} · {{ $item->subject ?: '(fără subiect)' }} · {{ $item->received_at?->format('d.m H:i') }}</p>
                            <p class="truncate text-xs text-ink-muted">
                                {{ collect([$item->supplier?->name, $item->order ? 'comanda '.$item->order->number : null, $item->site?->name])->filter()->implode(' · ') }}
                                @if ($item->note) · {{ $item->note }} @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            @if ($item->result_url)
                                <x-button size="sm" variant="secondary" :href="$item->result_url" wire:navigate>Deschide</x-button>
                            @endif
                            @if ($item->status === 'nou' || $item->status === 'eroare')
                                @if ($item->kind === 'aviz')
                                    <select wire:model="choice.{{ $item->id }}" class="form-control w-48 py-1.5 text-sm">
                                        <option value="">Șantierul…</option>
                                        @foreach ($sites as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                    </select>
                                    <x-button size="sm" wire:click="createDraft({{ $item->id }})">Ciornă recepție</x-button>
                                @elseif ($item->kind === 'excel')
                                    <select wire:model="choice.{{ $item->id }}" class="form-control w-56 py-1.5 text-sm">
                                        <option value="">{{ $item->order ? 'Comanda '.$item->order->number : 'Comanda…' }}</option>
                                        @foreach ($orders as $o)<option value="{{ $o->id }}">{{ $o->number }} · {{ $o->supplier?->name }}</option>@endforeach
                                    </select>
                                    <x-button size="sm" wire:click="importConfirmation({{ $item->id }})">Confirmare</x-button>
                                    <x-button size="sm" variant="secondary" wire:click="importOrder({{ $item->id }})">Comandă nouă</x-button>
                                @endif
                                <x-button size="sm" variant="ghost" wire:click="setStatus({{ $item->id }}, 'ignorat')">Ignoră</x-button>
                            @elseif ($item->status === 'ignorat')
                                <x-button size="sm" variant="ghost" wire:click="setStatus({{ $item->id }}, 'nou')">Readu</x-button>
                            @endif
                        </div>
                        @error('choice.'.$item->id) <p class="text-xs text-red-600 lg:basis-full">{{ $message }}</p> @enderror
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
    @if ($items->hasPages())<div class="mt-4">{{ $items->links() }}</div>@endif
</div>
