@props(['label' => '', 'disabled' => false, 'invalid' => false, 'placeholder' => 'Caută material după denumire sau cod…'])

{{--
    Alegere material cu căutare. Necesită pe pagină: <x-product-list :products="$products" />
    Utilizare: <x-product-picker wire:model.live="lines.0.product_id" :label="$etichetaCurenta" />
--}}
<div class="relative"
     x-data="ssProductPicker({ value: @entangle($attributes->wire('model')).live, label: @js($label) })"
     x-on:click.outside="close()"
     x-on:keydown.escape="close()">
    <div class="relative">
        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" />
        <input type="text" autocomplete="off"
               x-model="query"
               x-on:focus="show(); $event.target.select()"
               x-on:input="show()"
               x-on:keydown.down.prevent="move(1)"
               x-on:keydown.up.prevent="move(-1)"
               x-on:keydown.enter.prevent="choose(results[highlighted])"
               @disabled($disabled)
               placeholder="{{ $placeholder }}"
               @class(['form-control pl-9', 'form-control-error' => $invalid])>
    </div>

    <ul x-show="open" x-cloak x-ref="list"
        class="absolute z-40 mt-1 max-h-72 w-full min-w-72 overflow-y-auto rounded-xl border border-line bg-white p-1 shadow-lg">
        <template x-for="(p, i) in results" :key="p.id">
            <li>
                <button type="button" x-on:click="choose(p)" x-on:mouseenter="highlighted = i"
                        :class="i === highlighted ? 'bg-brand-50' : ''"
                        class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm">
                    <span class="min-w-0">
                        <span class="block truncate font-medium text-ink" x-text="p.name"></span>
                        <span class="block truncate text-xs text-ink-muted" x-text="[p.code, p.category].filter(Boolean).join(' · ')"></span>
                    </span>
                    <span class="shrink-0 text-xs text-ink-muted" x-text="p.unit_label + (p.price ? ' · ' + p.price + ' lei' : '')"></span>
                </button>
            </li>
        </template>
        <li x-show="results.length === 0" class="px-3 py-3 text-sm text-ink-muted">Niciun material găsit. Folosește „+” ca să adaugi unul nou.</li>
    </ul>
</div>
