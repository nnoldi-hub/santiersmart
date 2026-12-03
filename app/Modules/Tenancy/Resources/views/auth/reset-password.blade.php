<div>
    <h1 class="text-lg font-semibold text-ink">{{ $isInvite ? 'Activează-ți contul' : 'Setează o parolă nouă' }}</h1>
    <p class="mt-1 text-sm text-ink-muted">
        {{ $isInvite ? 'Alege o parolă pentru contul tău. O vei folosi la fiecare autentificare.' : 'Alege o parolă nouă pentru cont.' }}
    </p>

    <form wire:submit="resetPassword" class="mt-6 space-y-4">
        <x-input label="Email" type="email" wire:model="email" autocomplete="username" required />
        <x-input label="Parolă nouă" type="password" wire:model="password" autocomplete="new-password"
                 hint="Minim 8 caractere, cu litere și cifre." required />
        <x-input label="Confirmă parola" type="password" wire:model="password_confirmation" autocomplete="new-password" required />

        <x-button type="submit" class="w-full" wire:loading.attr="disabled">
            {{ $isInvite ? 'Activează contul' : 'Salvează parola' }}
        </x-button>
    </form>
</div>
