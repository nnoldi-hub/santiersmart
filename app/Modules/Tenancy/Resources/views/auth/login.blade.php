<div>
    <h1 class="text-lg font-semibold text-ink">Intră în cont</h1>
    <p class="mt-1 text-sm text-ink-muted">Folosește emailul și parola primite de la administratorul firmei.</p>

    <form wire:submit="login" class="mt-6 space-y-4">
        <x-input label="Email" type="email" wire:model="email" autocomplete="username" inputmode="email" autofocus required />
        <x-input label="Parolă" type="password" wire:model="password" autocomplete="current-password" required />

        <div class="flex items-center justify-between gap-3">
            <label class="flex items-center gap-2 text-sm text-ink-muted">
                <input type="checkbox" wire:model="remember" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                Ține-mă minte
            </label>
            <a href="{{ route('password.request') }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">Am uitat parola</a>
        </div>

        <x-button type="submit" class="w-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">Intră</span>
            <span wire:loading wire:target="login">Se verifică…</span>
        </x-button>
    </form>
    @if (config('sitesupply.saas.signup'))
        <p class="mt-6 text-center text-sm text-ink-muted">Firma ta nu are cont? <a href="{{ route('signup') }}" wire:navigate class="font-medium text-brand-700 hover:underline">Încearcă gratuit</a></p>
    @endif
</div>
