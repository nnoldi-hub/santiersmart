<div>
    <x-page-header title="Setări firmă" subtitle="Datele de identificare folosite în comenzi și rapoarte." />

    <form wire:submit="save" class="max-w-3xl">
        <x-card title="Date firmă">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Denumire" wire:model="name" class="sm:col-span-2" required />
                <x-input label="Cod fiscal (CUI)" wire:model="cui" placeholder="RO12345678" />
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

    <x-card title="Citire automată avize (OCR)" class="mt-5 max-w-3xl">
        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
            <div><dt class="text-ink-muted">Serviciu</dt><dd class="mt-1 font-medium">{{ $ocrName }}</dd></div>
            <div><dt class="text-ink-muted">Avize fotografiate luna aceasta</dt><dd class="mt-1 font-medium tabular-nums">{{ $ocrDocsMonth }}</dd></div>
            <div><dt class="text-ink-muted">Pagini procesate (facturabile)</dt><dd class="mt-1 font-medium tabular-nums">{{ $ocrPagesMonth }}</dd></div>
        </dl>
        <p class="mt-4 text-xs text-ink-muted">Serviciul se configurează în fișierul .env (SITESUPPLY_OCR_DRIVER, AZURE_DI_ENDPOINT, AZURE_DI_KEY).</p>
    </x-card>
</div>
