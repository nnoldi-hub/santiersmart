<div>
    <h1 class="text-xl font-semibold text-ink">Încearcă gratuit {{ $period }}</h1>
    @if ($launch)
        <p class="mt-1 text-sm text-ink-muted">Program de lansare: toate funcțiile, fără card, fără factură, fără obligații. Datele rămân ale tale.</p>
    @else
        <p class="mt-1 text-sm text-ink-muted">Fără card. Toate funcțiile. Datele rămân ale tale.</p>
    @endif

    <form wire:submit="register" class="mt-6 space-y-4">
        <x-input label="Denumirea firmei" wire:model="company" autocomplete="organization" required />
        <x-input label="CUI (opțional)" wire:model="cui" />
        <x-input label="Numele tău" wire:model="name" autocomplete="name" required />
        <x-input label="Email" type="email" wire:model="email" autocomplete="email" required />
        <x-input label="Telefon (opțional)" type="tel" wire:model="phone" autocomplete="tel" />
        <x-input label="Parolă (min. 8 caractere)" type="password" wire:model="password" autocomplete="new-password" required />
        <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
        <label class="flex items-start gap-2 text-sm text-ink-muted">
            <input type="checkbox" wire:model="terms" class="mt-0.5 size-4 rounded border-gray-300 text-brand-600">
            <span>Accept condițiile de folosire și prelucrarea datelor contului pentru furnizarea serviciului.</span>
        </label>
        @error('terms') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        <x-button type="submit" class="w-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="register">Creează contul firmei</span>
            <span wire:loading wire:target="register">Se creează…</span>
        </x-button>
    </form>

    <p class="mt-6 text-center text-sm text-ink-muted">Ai deja cont? <a href="{{ route('login') }}" wire:navigate class="font-medium text-brand-700 hover:underline">Intră</a></p>
</div>
