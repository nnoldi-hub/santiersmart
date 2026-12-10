@use('App\Modules\Quotes\Models\QuoteRequest')
<div>
    <x-page-header title="Cereri de ofertă" subtitle="Ceri prețuri la mai mulți furnizori, compari și transformi oferta câștigătoare în comenzi.">
        <x-slot:actions>
            <x-button icon="plus" :href="route('quotes.create')" wire:navigate>Cerere nouă</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach (['' => 'Toate'] + collect(QuoteRequest::STATUSES)->map(fn ($s) => $s[0])->all() as $key => $label)
            <button type="button" wire:click="$set('status', '{{ $key }}')"
                    @class(['rounded-full border px-3 py-1.5 font-medium', 'border-brand-400 bg-brand-50 text-brand-800' => $status === $key, 'border-line bg-white text-ink-muted' => $status !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    <x-card :padding="false">
        @if ($requests->isEmpty())
            <x-empty-state icon="document" title="Nicio cerere de ofertă" text="Pornește din necesarul unui șantier: bifezi materialele → „Solicită ofertă”." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($requests as $r)
                    <li wire:key="qr-{{ $r->id }}">
                        <a href="{{ route('quotes.show', $r->id) }}" wire:navigate class="flex flex-col gap-1 px-4 py-3 hover:bg-gray-50 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div class="min-w-0">
                                <p class="font-medium text-ink">{{ $r->number }} <span class="font-normal text-ink-muted">· {{ $r->site?->name }}</span></p>
                                <p class="text-sm text-ink-muted">{{ $r->lines_count }} {{ $r->lines_count === 1 ? 'material' : 'materiale' }} · {{ $r->answered_count }} din {{ $r->invitations_count }} furnizori au răspuns @if ($r->respond_by) · termen {{ $r->respond_by->format('d.m.Y') }} @endif</p>
                            </div>
                            <x-status-badge :color="$r->statusColor()">{{ $r->statusLabel() }}</x-status-badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
    @if ($requests->hasPages())<div class="mt-4">{{ $requests->links() }}</div>@endif
</div>
