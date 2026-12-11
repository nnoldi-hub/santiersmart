<div>
    <x-page-header title="Setări firmă" subtitle="Datele de identificare folosite în comenzi și rapoarte." />

    <form wire:submit="save" class="max-w-3xl">
        <x-card title="Date firmă">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Denumire" wire:model="name" class="sm:col-span-2" required />
                <div class="space-y-1.5">
                    <x-input label="Cod fiscal (CUI)" wire:model="cui" placeholder="RO12345678" />
                    @if (\App\Shared\Anaf\AnafClient::enabled())
                        <button type="button" wire:click="fillFromAnaf" wire:loading.attr="disabled" wire:target="fillFromAnaf" class="text-sm font-medium text-brand-700 hover:underline">
                            <span wire:loading.remove wire:target="fillFromAnaf">Completează de la ANAF</span><span wire:loading wire:target="fillFromAnaf">Caut la ANAF…</span>
                        </button>
                    @endif
                </div>
                <x-input label="Nr. Registrul Comerțului" wire:model="reg_com" placeholder="J40/1234/2020" />
                <x-input label="Adresă" wire:model="address" class="sm:col-span-2" />
                <x-input label="Localitate" wire:model="city" />
                <x-input label="Județ" wire:model="county" />
                <x-input label="Email" type="email" wire:model="email" inputmode="email" />
                <x-input label="Telefon" type="tel" wire:model="phone" inputmode="tel" />
            </div>

            <x-slot:footer>
                <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">Salvează</x-button>
            </x-slot:footer>
        </x-card>
    </form>

    <x-card title="Datele firmei" description="Toate datele firmei într-un fișier Excel: șantiere, furnizori, materiale, comenzi, recepții, facturi, utilizatori și jurnalul modificărilor." class="mt-5 max-w-3xl">
        <a href="{{ route('company.export') }}" class="inline-flex items-center gap-2 rounded-lg border border-line bg-white px-4 py-2 text-sm font-medium text-ink shadow-xs hover:bg-gray-50">
            <x-icon name="download" class="size-5" /> Descarcă toate datele (Excel)
        </a>
        <p class="mt-2 text-xs text-ink-muted">Datele rămân ale tale: le poți descărca oricând, de exemplu pentru arhivă sau pentru contabil.</p>
    </x-card>

    <x-card title="Aprovizionare: cine ce vede" class="mt-5 max-w-3xl">
        <x-toggle wire:model.live="procurementSeesAll" label="Toți cei de la aprovizionare văd toate șantierele"
                  description="Oprit (recomandat când lucrează mai mulți pe congregații / șantiere diferite): fiecare vede doar șantierele unde e trecut responsabil de aprovizionare (Șantiere → Editează), plus pe cele ale colegului pe care îl înlocuiește. Administratorul vede mereu tot." />
    </x-card>

    <x-card title="Reamintiri de confirmare" description="Comenzile trimise fără confirmare de la furnizor sunt semnalate la clopoțel (verificarea de dimineață)." class="mt-5 max-w-3xl">
        <form wire:submit="saveReminders" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="După câte zile de la trimitere" type="number" min="1" max="30" wire:model="remindDays" />
                <x-input label="De câte ori, cel mult" type="number" min="1" max="10" wire:model="remindMax" />
            </div>
            <x-toggle wire:model="remindEmail" label="Trimite automat email de reamintire furnizorului"
                      description="Cu comanda atașată din nou, la adresa de email a furnizorului. Altfel, doar atenționare la clopoțel pentru aprovizionare." />
            <div class="flex justify-end"><x-button type="submit">Salvează</x-button></div>
        </form>
    </x-card>

    <x-card title="Etape / tipuri de lucrări" description="Se aleg pe comenzi, necesar și bonuri de consum; rapoartele se fac pe ele. Secțiunile din Excel-urile furnizorilor (ELECTRICE, CANALIZARE …) se potrivesc automat." class="mt-5 max-w-3xl">
        <livewire:reporting.work-phases />
    </x-card>

    <x-card title="Module opționale" description="Funcții suplimentare, oprite implicit. Le pornești doar dacă le folosiți; la oprire datele rămân." class="mt-5 max-w-3xl">
        <div class="divide-y divide-line">
            @foreach (\App\Shared\Support\Features::MODULES as $key => $module)
                <div class="py-3 first:pt-0 last:pb-0" wire:key="mod-{{ $key }}">
                    <x-toggle wire:model.live="modules.{{ $key }}" :label="$module['label']" :description="$module['description']"
                              :disabled="isset($module['requires']) && ! ($modules[$module['requires']] ?? false)" />
                </div>
            @endforeach
        </div>
        <p class="mt-3 text-xs text-ink-muted">Stocul apare ca tab nou „Stoc” pe fiecare șantier și în meniu („Stoc și consum”); sculele apar în meniu („Scule”). Documentele le face rolul Aprovizionare (și administratorul).</p>
    </x-card>

    <x-card title="Citire automată avize (OCR)" class="mt-5 max-w-3xl">
        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
            <div><dt class="text-ink-muted">Serviciu</dt><dd class="mt-1 font-medium">{{ $ocrName }}</dd></div>
            <div><dt class="text-ink-muted">Avize fotografiate luna aceasta</dt><dd class="mt-1 font-medium tabular-nums">{{ $ocrDocsMonth }}</dd></div>
            <div><dt class="text-ink-muted">Pagini procesate (facturabile)</dt><dd class="mt-1 font-medium tabular-nums">{{ $ocrPagesMonth }}</dd></div>
        </dl>
        <p class="mt-4 text-xs text-ink-muted">
            Serviciul se configurează în fișierul .env: <code>SITESUPPLY_OCR_DRIVER=claude</code> + <code>ANTHROPIC_API_KEY</code> (cel mai ieftin, sub 1 ban / aviz, citește și corecturile de mână),
            <code>gemini</code> + <code>GEMINI_API_KEY</code>, sau <code>azure</code> + <code>AZURE_DI_ENDPOINT</code> / <code>AZURE_DI_KEY</code> (500 pagini / lună gratuit). Cantitățile citite se verifică întotdeauna înainte de confirmare.
        </p>
    </x-card>
</div>
