<div>
    <h1 class="text-lg font-semibold text-ink">Resetează parola</h1>

    @if ($sent)
        <div class="mt-4 rounded-lg bg-green-50 p-4 text-sm text-green-800">
            Dacă adresa există în sistem, vei primi în câteva minute un email cu linkul de resetare.
        </div>
        <a href="{{ route('login') }}" wire:navigate class="mt-6 inline-block text-sm font-medium text-brand-700 hover:underline">← Înapoi la autentificare</a>
    @else
        <p class="mt-1 text-sm text-ink-muted">Introdu emailul contului și îți trimitem un link pentru o parolă nouă.</p>

        <form wire:submit="sendLink" class="mt-6 space-y-4">
            <x-input label="Email" type="email" wire:model="email" autocomplete="username" inputmode="email" autofocus required />

            <x-button type="submit" class="w-full" wire:loading.attr="disabled">Trimite linkul</x-button>

            <a href="{{ route('login') }}" wire:navigate class="block text-center text-sm font-medium text-ink-muted hover:text-ink">Înapoi la autentificare</a>
        </form>
    @endif
</div>
