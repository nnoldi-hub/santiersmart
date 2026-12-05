@use('App\Shared\Help\HelpContent')
@php
    $user = auth()->user();
    $role = $user->role->value;
    $sections = HelpContent::sections();
    // pentru căutare: textul fiecărui articol, fără diacritice
    $plain = fn (string $t) => \Illuminate\Support\Str::of(\Illuminate\Support\Str::ascii($t))->lower()->squish()->toString();
@endphp
@component('layouts.app', ['title' => 'Ajutor'])
    <div x-data="{ q: '', section: '', norm: (t) => (t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(),
                   matches(text) { const q = this.norm(this.q); return !q || q.split(/\s+/).every(t => text.includes(t)); } }">
        <x-page-header title="Ajutor" :subtitle="'Ghiduri pas cu pas. Ești conectat ca '.$user->role->label().' – articolele marcate „pentru tine” țin de rolul tău.'" />

        <div class="mb-5 space-y-3">
            <div class="relative max-w-xl">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                <input type="search" x-model="q" placeholder="Ce vrei să faci? ex. „recepție fără comandă”, „import Excel”, „memento”"
                       class="form-control pl-10 text-base">
            </div>
            <div class="flex flex-wrap gap-2 text-sm">
                <button type="button" x-on:click="section = ''" :class="section === '' ? 'border-brand-400 bg-brand-50 text-brand-800' : 'bg-white'"
                        class="rounded-full border border-line px-3 py-1.5 font-medium">Toate</button>
                @foreach ($sections as $s)
                    <button type="button" x-on:click="section = section === @js($s['key']) ? '' : @js($s['key'])"
                            :class="section === @js($s['key']) ? 'border-brand-400 bg-brand-50 text-brand-800' : 'bg-white'"
                            class="flex items-center gap-1.5 rounded-full border border-line px-3 py-1.5 font-medium">
                        <x-icon :name="$s['icon']" class="size-4" /> {{ $s['title'] }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="space-y-5">
            @foreach ($sections as $s)
                @php
                    $texts = collect($s['articles'])->map(fn ($a) => $plain($s['title'].' '.$a['title'].' '.implode(' ', $a['steps']).' '.implode(' ', $a['tips'] ?? [])));
                @endphp
                <section x-show="(section === '' || section === @js($s['key'])) && {{ $texts->map(fn ($t) => 'matches('.\Illuminate\Support\Js::from($t).')')->implode(' || ') }}" x-cloak>
                    <h2 class="mb-2 flex items-center gap-2 text-base font-semibold text-ink">
                        <x-icon :name="$s['icon']" class="size-5 text-brand-600" /> {{ $s['title'] }}
                    </h2>
                    <div class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-surface shadow-xs">
                        @foreach ($s['articles'] as $i => $a)
                            @php $forMe = empty($a['roles']) || in_array($role, $a['roles'], true); @endphp
                            <details x-show="matches({{ \Illuminate\Support\Js::from($texts[$i]) }})" class="group" :open="norm(q).length > 2">
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50 sm:px-5">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="font-medium text-ink">{{ $a['title'] }}</span>
                                        @if (! empty($a['roles']) && $forMe)
                                            <span class="shrink-0 rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-medium text-green-800">pentru tine</span>
                                        @elseif (! $forMe)
                                            <span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600">alt rol</span>
                                        @endif
                                    </span>
                                    <x-icon name="chevron-down" class="size-5 shrink-0 text-ink-muted transition group-open:rotate-180" />
                                </summary>
                                <div class="px-4 pb-4 sm:px-5">
                                    <ol class="list-decimal space-y-1.5 pl-5 text-sm text-ink">
                                        @foreach ($a['steps'] as $step)<li>{{ $step }}</li>@endforeach
                                    </ol>
                                    @foreach ($a['tips'] ?? [] as $tip)
                                        <p class="mt-3 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-900">💡 {{ $tip }}</p>
                                    @endforeach
                                    @if (! $forMe)
                                        <p class="mt-3 text-xs text-ink-muted">Rolul tău nu are acces la această acțiune – o poate face un coleg cu rol de {{ collect($a['roles'])->map(fn ($r) => \App\Modules\Tenancy\Enums\Role::from($r)->label())->implode(' sau ') }}.</p>
                                    @elseif (! empty($a['route']) && \Illuminate\Support\Facades\Route::has($a['route']))
                                        <a href="{{ route($a['route']) }}" wire:navigate class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline">Deschide ecranul →</a>
                                    @endif
                                </div>
                            </details>
                        @endforeach
                    </div>
                </section>
            @endforeach

            <p x-show="{{ collect($sections)->flatMap(fn ($s) => collect($s['articles'])->map(fn ($a) => $plain($s['title'].' '.$a['title'].' '.implode(' ', $a['steps']).' '.implode(' ', $a['tips'] ?? []))))->map(fn ($t) => '!matches('.\Illuminate\Support\Js::from($t).')')->implode(' && ') }}"
               x-cloak class="rounded-xl border border-dashed border-line px-5 py-8 text-center text-sm text-ink-muted">
                Nu am găsit nimic pentru „<span x-text="q"></span>”. Încearcă alte cuvinte (ex. „comandă”, „aviz”, „furnizor”).
            </p>
        </div>
    </div>
@endcomponent
