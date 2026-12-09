<div>
    <x-page-header title="Profilul meu" :subtitle="$user->role->label().' · '.$user->email" />

    <div class="grid grid-cols-1 max-w-5xl gap-5 lg:grid-cols-2">
        <form wire:submit="saveProfile">
            <x-card title="Date personale">
                <div class="space-y-4">
                    <x-input label="Nume complet" wire:model="name" required />
                    <x-input label="Telefon" type="tel" wire:model="phone" inputmode="tel" />
                    <x-input label="Email" type="email" :value="$user->email" disabled hint="Emailul poate fi schimbat doar de administrator." />
                </div>
                <x-slot:footer>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveProfile" class="w-full sm:w-auto">Salvează</x-button>
                </x-slot:footer>
            </x-card>
        </form>

        <form wire:submit="savePassword">
            <x-card title="Schimbă parola">
                <div class="space-y-4">
                    <x-input label="Parola actuală" type="password" wire:model="current_password" autocomplete="current-password" required />
                    <x-input label="Parola nouă" type="password" wire:model="password" autocomplete="new-password" hint="Minim 8 caractere, cu litere și cifre." required />
                    <x-input label="Confirmă parola nouă" type="password" wire:model="password_confirmation" autocomplete="new-password" required />
                </div>
                <x-slot:footer>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="savePassword" class="w-full sm:w-auto">Schimbă parola</x-button>
                </x-slot:footer>
            </x-card>
        </form>

        <x-card title="Atenționări" class="lg:col-span-2">
            <x-toggle wire:model.live="notify_email" label="Email zilnic de aprovizionare"
                      description="În fiecare dimineață: ce trebuie comandat, livrările de azi și mâine, livrările întârziate și mementourile. Atenționările din clopoțel rămân active oricum." />
            <div class="mt-3 border-t border-line pt-3" x-data="ssPush(@js(config('sitesupply.push.public_key')))" wire:ignore>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-medium text-ink">Notificări pe acest telefon</p>
                        <p class="text-sm text-ink-muted" x-text="message">Aceleași atenționări ca la clopoțel, ca notificare pe ecran.</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <x-button size="sm" x-show="state === 'off'" x-on:click="enable()">Activează</x-button>
                        <x-button size="sm" variant="secondary" x-show="state === 'on'" x-on:click="test()">Test</x-button>
                        <x-button size="sm" variant="ghost" x-show="state === 'on'" x-on:click="disable()">Oprește</x-button>
                    </div>
                </div>
            </div>
            @if ($user->isAdmin())
                <div class="mt-3 border-t border-line pt-3">
                    <x-toggle wire:model.live="notify_logins" label="Anunță-mă când un coleg se conectează"
                              description="La clopoțel, la fiecare autentificare. Activarea unui cont nou (prima conectare după invitație) îți vine oricum, la clopoțel și pe email." />
                </div>
            @endif
        </x-card>
    </div>

    @if ($user->role === \App\Modules\Tenancy\Enums\Role::Procurement)
        <div class="mt-5 max-w-5xl">
            <livewire:sites.delegations key="delegations-me" />
        </div>
    @endif

    <p class="mt-6 text-center text-xs text-ink-muted">{{ config('app.name') }} v{{ config('sitesupply.version') }}</p>

    <form method="POST" action="{{ route('logout') }}" class="mt-6 sm:hidden">
        @csrf
        <x-button type="submit" variant="secondary" icon="logout" class="w-full">Deconectare</x-button>
    </form>
</div>
