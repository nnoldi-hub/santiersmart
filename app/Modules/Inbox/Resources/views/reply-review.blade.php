@use('App\Shared\Support\Format')
<div>
    <a href="{{ $back }}" wire:navigate class="mb-2 inline-block text-sm text-ink-muted hover:text-ink">← Înapoi la {{ $label }}</a>
    <x-page-header :title="'Răspuns de la '.($reply->supplier?->name ?? $reply->from_email ?? 'furnizor')" :subtitle="ucfirst($label).' · '.$reply->created_at->format('d.m.Y H:i').($reply->source === 'lipit' ? ' · text lipit' : ' · email')">
        <x-slot:actions>
            <x-status-badge :color="$reply->statusColor()">{{ $reply->statusLabel() }}</x-status-badge>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <x-card title="Ce a scris furnizorul" class="lg:col-span-1">
            @if ($reply->subject)<p class="mb-2 text-sm font-medium text-ink">{{ $reply->subject }}</p>@endif
            <div class="whitespace-pre-line rounded-lg bg-gray-50 p-3 text-sm text-ink">{{ $reply->body ?: '(fără text)' }}</div>
            @if ($reply->attachment_name)<p class="mt-2 text-sm text-ink-muted">Atașament citit: {{ $reply->attachment_name }}</p>@endif
            @if (! empty($reply->proposal['summary']))
                <p class="mt-3 text-sm"><span class="font-medium">Pe scurt:</span> {{ $reply->proposal['summary'] }}</p>
            @endif
            @if (! empty($reply->proposal['unmatched']))
                <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    <p class="font-medium">Nu se potrivește cu nicio linie:</p>
                    <ul class="mt-1 list-disc pl-5">@foreach ($reply->proposal['unmatched'] as $u)<li>{{ $u }}</li>@endforeach</ul>
                </div>
            @endif
            @if ($reply->status === 'eroare')
                <div class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">Nu l-am putut citi automat: {{ $reply->error }}</div>
            @endif
        </x-card>

        <x-card :padding="false" class="lg:col-span-2" title="Propunere – verifică și corectează" description="Rândurile marcate cu galben au fost citite cu mai puțină siguranță.">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-ink-muted">
                        <tr>
                            <th class="px-4 py-2.5">Material</th>
                            <th class="px-2 py-2.5 text-center">Are</th>
                            @if ($reply->kind === 'comanda')<th class="px-2 py-2.5">Cant. confirmată</th>@endif
                            <th class="px-2 py-2.5">Preț unitar</th>
                            <th class="px-2 py-2.5">Termen livrare</th>
                            <th class="px-2 py-2.5">Notă</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($lines as $line)
                            @php $conf = $reply->proposal['lines'][$line->id]['confidence'] ?? null; @endphp
                            <tr wire:key="rr-{{ $line->id }}" @class(['bg-amber-50/60' => $conf !== null && $conf < 0.7])>
                                <td class="px-4 py-2.5">
                                    <p class="font-medium text-ink">{{ $line->product?->name }}</p>
                                    <p class="text-xs text-ink-muted">{{ Format::qty($line->quantity) }} {{ $line->unit->label() }}@if ($line->needed_by) · necesar {{ $line->needed_by->format('d.m') }}@endif</p>
                                </td>
                                <td class="px-2 py-2.5 text-center"><input type="checkbox" wire:model="rows.{{ $line->id }}.available" @disabled(! $editable) class="size-4 rounded border-gray-300 text-brand-600"></td>
                                @if ($reply->kind === 'comanda')
                                    <td class="px-2 py-2.5"><input type="text" inputmode="decimal" wire:model="rows.{{ $line->id }}.quantity" @disabled(! $editable) class="form-control w-24 py-1.5" placeholder="{{ Format::qty($line->quantity) }}"></td>
                                @endif
                                <td class="px-2 py-2.5"><input type="text" inputmode="decimal" wire:model="rows.{{ $line->id }}.unit_price" @disabled(! $editable) class="form-control w-24 py-1.5" placeholder="lei"></td>
                                <td class="px-2 py-2.5"><input type="date" wire:model="rows.{{ $line->id }}.delivery_date" @disabled(! $editable) class="form-control w-36 py-1.5"></td>
                                <td class="px-2 py-2.5"><input type="text" wire:model="rows.{{ $line->id }}.note" @disabled(! $editable) class="form-control w-40 py-1.5"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col gap-3 border-t border-line p-4 sm:flex-row sm:items-end sm:justify-between">
                <label class="text-sm">Transport (lei)
                    <input type="text" inputmode="decimal" wire:model="transport" @disabled(! $editable) class="form-control mt-1 w-32 py-1.5">
                </label>
                @error('rows') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                @if ($editable)
                    <div class="flex flex-wrap gap-2">
                        <x-button variant="ghost" wire:click="ignore" wire:confirm="Ignori răspunsul? Nu se salvează nimic.">Ignoră</x-button>
                        <x-button variant="secondary" wire:click="retry" wire:loading.attr="disabled" wire:target="retry">Citește din nou</x-button>
                        <x-button icon="check-circle" wire:click="apply" wire:loading.attr="disabled" wire:target="apply">Aplică</x-button>
                    </div>
                @endif
            </div>
        </x-card>
    </div>
</div>
