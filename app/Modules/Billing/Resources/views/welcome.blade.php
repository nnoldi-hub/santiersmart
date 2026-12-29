<div class="mx-auto max-w-xl py-6">
    <p class="text-sm font-medium text-brand-700">Pasul {{ $step }} din 2</p>

    @if ($step === 1)
        <h1 class="mt-1 text-2xl font-semibold text-ink">Cum se numește primul tău șantier?</h1>
        <p class="mt-2 text-ink-muted">Doar numele. Adresa, beneficiarul și cine se ocupă de el le completezi mai târziu.</p>

        <form wire:submit="createSite" class="mt-6 space-y-4">
            <x-input label="Denumirea șantierului" wire:model="siteName" placeholder="ex. Bloc Militari sau Casă Corbeanca" required autofocus />
            <x-input label="Localitatea (opțional)" wire:model="city" placeholder="ex. București" />
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <x-button type="submit" wire:loading.attr="disabled">Continuă</x-button>
                <button type="button" wire:click="skip" class="text-sm font-medium text-ink-muted hover:text-ink hover:underline">Sari peste, mergi la panou</button>
            </div>
        </form>
    @else
        <h1 class="mt-1 text-2xl font-semibold text-ink">Șantierul {{ $site?->name }} e gata. Ce faci acum?</h1>
        <p class="mt-2 text-ink-muted">Alege una; celelalte le găsești oricând în meniu.</p>

        <div class="mt-6 space-y-3">
            @if ($canOrder)
                <button type="button" wire:click="testOrder"
                        class="block w-full rounded-lg border-2 border-brand-600 bg-white p-4 text-left hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-brand-600">
                    <span class="block font-semibold text-ink">Trimite o comandă de test pe emailul tău</span>
                    <span class="mt-1 block text-sm text-ink-muted">Furnizorul ești tu: primești emailul cu PDF și fișa Excel exact cum le primește un furnizor. Poți răspunde la el ca să vezi cum se citește confirmarea.</span>
                </button>
            @endif
            @if ($site)
                <a href="{{ route('sites.requirements.import', $site->id) }}" wire:navigate
                   class="block rounded-lg border border-gray-200 bg-white p-4 hover:bg-gray-50">
                    <span class="block font-semibold text-ink">Încarcă necesarul din Excel</span>
                    <span class="mt-1 block text-sm text-ink-muted">Lista de materiale a șantierului, din fișierul pe care îl folosești deja.</span>
                </a>
            @endif
            @if ($canOrder && $site)
                <a href="{{ route('orders.create', ['site' => $site->id]) }}" wire:navigate
                   class="block rounded-lg border border-gray-200 bg-white p-4 hover:bg-gray-50">
                    <span class="block font-semibold text-ink">Scrie prima comandă adevărată</span>
                    <span class="mt-1 block text-sm text-ink-muted">Alegi furnizorul și materialele; pleacă pe email cu PDF și fișă Excel.</span>
                </a>
            @endif
        </div>

        <button type="button" wire:click="skip" class="mt-6 text-sm font-medium text-ink-muted hover:text-ink hover:underline">Mergi la panou</button>
    @endif
</div>
