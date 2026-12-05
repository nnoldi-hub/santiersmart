@use('App\Shared\Support\Format')
<div>
    <x-page-header title="Stoc și consum" subtitle="Bonuri de consum, mutări, retururi și inventare pe toate șantierele. Stocul fiecărui șantier e în pagina lui, tabul „Stoc”.">
        <x-slot:actions>
            <x-button variant="secondary" icon="download" :href="$exportUrl">Export Excel</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <select wire:model.live="site" class="form-control"><option value="">Toate șantierele</option>@foreach ($sites as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        <select wire:model.live="type" class="form-control"><option value="">Toate documentele</option>@foreach ($types as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        <select wire:model.live="category" class="form-control"><option value="">Toate lucrările</option>@foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select>
        <input type="date" wire:model.live="from" class="form-control" title="De la">
        <input type="date" wire:model.live="to" class="form-control" title="Până la">
    </div>

    @if ($byCategory->isNotEmpty())
        <div class="mb-4 flex flex-wrap gap-2">
            @foreach ($byCategory as $c)
                <button type="button" wire:click="$set('category', @js($c->cat === 'Fără lucrare' ? '' : $c->cat))"
                        class="rounded-full border border-line bg-white px-3 py-1.5 text-sm hover:border-brand-300">
                    <span class="font-medium">{{ $c->cat }}</span> <span class="text-ink-muted">· {{ $c->docs }} bonuri, {{ $c->lines }} materiale</span>
                </button>
            @endforeach
        </div>
    @endif

    <x-card :padding="false">
        @if ($movements->isEmpty())
            <x-empty-state icon="cube" title="Nicio mișcare de stoc" text="Bonurile de consum se fac din pagina șantierului, tabul „Stoc”." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($movements as $m)
                    <li wire:key="mv-{{ $m->id }}" class="flex items-start justify-between gap-3 px-4 py-3 sm:px-5">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-ink">{{ $m->product?->name }}</p>
                            <p class="truncate text-sm text-ink-muted">
                                {{ $m->document }} · {{ $m->typeLabel() }} · {{ $m->site?->name }}
                                {{ collect([$m->work_category, $m->zone, $m->otherSite?->name, $m->supplier?->name])->filter()->map(fn ($x) => '· '.$x)->implode(' ') }}
                            </p>
                            <p class="text-xs text-ink-muted">{{ Format::date($m->moved_on) }} · {{ $m->user?->name }}</p>
                        </div>
                        <p @class(['shrink-0 text-right font-semibold tabular-nums', 'text-red-600' => (float) $m->quantity < 0, 'text-green-700' => (float) $m->quantity > 0])>
                            {{ (float) $m->quantity > 0 ? '+' : '−' }}{{ Format::qty(abs((float) $m->quantity)) }}
                            <span class="block text-xs font-normal text-ink-muted">{{ $m->unit->label() }}</span>
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
    @if ($movements->hasPages())<div class="mt-4">{{ $movements->links() }}</div>@endif
</div>
