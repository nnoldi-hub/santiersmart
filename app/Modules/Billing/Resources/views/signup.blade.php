<div>
    <h1 class="text-xl font-semibold text-ink">Începe gratuit {{ $period }}</h1>
    @if ($launch && $offer && $remaining)
        <p class="mt-1 text-sm text-ink-muted">Program de lansare (primele {{ \App\Modules\Billing\Support\Billing::firmsLabel($firms) }}): {{ $period }} gratuit, preț blocat {{ $lockMonths }} luni după, fără card și fără obligații. Mai {{ $remaining === 1 ? 'este un loc' : 'sunt '.$remaining.(($remaining % 100 >= 20 || ($remaining >= 100 && $remaining % 100 === 0)) ? ' de' : '').' locuri' }}.</p>
    @elseif ($launch)
        <p class="mt-1 text-sm text-ink-muted">Program de lansare: toate funcțiile, fără card, fără factură, fără obligații. Datele rămân ale tale.</p>
    @else
        <p class="mt-1 text-sm text-ink-muted">Fără card. Toate funcțiile. Datele rămân ale tale.</p>
    @endif

    <form wire:submit="register" class="mt-6 space-y-4">
        <div class="space-y-1">
            <x-input label="CUI (opțional)" wire:model.blur="cui" placeholder="ex. RO12345678" :hint="\App\Shared\Anaf\AnafClient::enabled() ? 'Scrie CUI-ul și completăm denumirea și adresa de la ANAF.' : null" />
            <p wire:loading wire:target="cui" class="text-xs text-ink-muted">Caut la ANAF… (cel mult câteva secunde; poți completa și singur mai jos)</p>
            @if ($anafCompany)
                <p class="text-xs font-medium text-green-700">✓ Găsit la ANAF: {{ $anafCompany['name'] }}{{ $anafCompany['city'] ? ', '.$anafCompany['city'] : '' }}</p>
            @endif
        </div>
        <x-input label="Denumirea firmei" wire:model="company" autocomplete="organization" required />
        <x-input label="Numele tău" wire:model="name" autocomplete="name" required />
        <x-input label="Email" type="email" wire:model="email" autocomplete="email" required />
        <x-input label="Telefon (opțional)" type="tel" wire:model="phone" autocomplete="tel" hint="Doar dacă vrei să te sunăm 10 minute ca să configurăm împreună primul șantier. Nu te sunăm pentru vânzări." />
        {{-- parola cu „Arată”: pe telefon greșelile de tastare sunt dese --}}
        <div class="space-y-1.5" x-data="{ show: false }">
            <label for="f-password" class="block text-sm font-medium text-ink">Parolă (min. 8 caractere) <span class="text-red-500">*</span></label>
            <div class="relative">
                <input id="f-password" type="password" x-bind:type="show ? 'text' : 'password'" wire:model="password" autocomplete="new-password" required
                       class="form-control pr-20 {{ $errors->has('password') ? 'form-control-error' : '' }}">
                <button type="button" x-on:click="show = !show" x-bind:aria-pressed="show.toString()" aria-controls="f-password"
                        class="absolute inset-y-0 right-0 px-3 text-sm font-medium text-brand-700 hover:underline focus-visible:outline-2 focus-visible:outline-brand-600"
                        x-text="show ? 'Ascunde' : 'Arată'">Arată</button>
            </div>
            @error('password') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
        <label class="flex items-start gap-2 text-sm text-ink-muted">
            <input type="checkbox" wire:model="starterCatalog" class="mt-0.5 size-4 rounded border-gray-300 text-brand-600">
            <span>Pornesc cu catalogul de bază: {{ $starterCount }} materiale uzuale, pe categorii (le pot modifica sau șterge oricând).</span>
        </label>
        <label class="flex items-start gap-2 text-sm text-ink-muted">
            <input type="checkbox" wire:model="terms" class="mt-0.5 size-4 rounded border-gray-300 text-brand-600">
            <span>Am citit și accept <a href="{{ route('legal.terms') }}" target="_blank" class="font-medium text-brand-700 underline">Termenii de utilizare</a> și <a href="{{ route('legal.privacy') }}" target="_blank" class="font-medium text-brand-700 underline">Politica de confidențialitate</a>.</span>
        </label>
        @error('terms') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        <x-button type="submit" class="w-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="register">Creează contul firmei</span>
            <span wire:loading wire:target="register">Se creează…</span>
        </x-button>
    </form>

    <p class="mt-6 text-center text-sm text-ink-muted">Ai deja cont? <a href="{{ route('login') }}" wire:navigate class="font-medium text-brand-700 hover:underline">Intră</a></p>
</div>
