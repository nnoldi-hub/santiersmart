<div>
    <x-page-header title="Utilizatori" subtitle="Cine are acces la contul firmei și ce poate face.">
        <x-slot:actions>
            <x-button icon="plus" wire:click="create">Invită utilizator</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-data-table :empty="$users->isEmpty()" :paginator="$users"
                  empty-title="Niciun utilizator găsit" empty-text="Schimbă filtrele sau invită un coleg.">
        <x-slot:toolbar>
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută după nume sau email" class="form-control pl-10">
            </div>
            <select wire:model.live="role" class="form-control sm:w-56">
                <option value="">Toate rolurile</option>
                @foreach ($roles as $r)
                    <option value="{{ $r->value }}">{{ $r->label() }}</option>
                @endforeach
            </select>
        </x-slot:toolbar>

        <x-slot:head>
            <th>Nume</th>
            <th>Rol</th>
            <th>Status</th>
            <th>Ultima autentificare</th>
            <th class="text-right">Acțiuni</th>
        </x-slot:head>

        @foreach ($users as $u)
            <tr wire:key="row-{{ $u->id }}" @class(['opacity-60' => ! $u->is_active])>
                <td>
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-100 text-sm font-semibold text-ink-muted">{{ $u->initials() }}</span>
                        <div class="min-w-0">
                            <p class="truncate font-medium text-ink">{{ $u->name }}</p>
                            <p class="truncate text-ink-muted">{{ $u->email }}</p>
                        </div>
                    </div>
                </td>
                <td><x-status-badge :color="$u->role->color()">{{ $u->role->label() }}</x-status-badge></td>
                <td>
                    @if (! $u->is_active)
                        <x-status-badge color="gray" dot>Dezactivat</x-status-badge>
                    @elseif ($u->hasPendingInvitation())
                        <x-status-badge color="amber" dot>Invitat</x-status-badge>
                    @else
                        <x-status-badge color="green" dot>Activ</x-status-badge>
                    @endif
                </td>
                <td class="whitespace-nowrap text-ink-muted">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                <td class="text-right whitespace-nowrap">
                    @if ($u->hasPendingInvitation() && $u->is_active)
                        <x-button variant="ghost" size="sm" wire:click="resendInvite({{ $u->id }})" wire:loading.attr="disabled">Retrimite invitația</x-button>
                        <x-button variant="ghost" size="sm" wire:click="copyInviteLink({{ $u->id }})" wire:loading.attr="disabled">Link invitație</x-button>
                    @endif
                    <x-button variant="secondary" size="sm" icon="pencil" wire:click="edit({{ $u->id }})">Editează</x-button>
                </td>
            </tr>
        @endforeach

        <x-slot:cards>
            @foreach ($users as $u)
                <div wire:key="card-{{ $u->id }}" @class(['flex items-center gap-3 p-4', 'opacity-60' => ! $u->is_active])>
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-gray-100 text-sm font-semibold text-ink-muted">{{ $u->initials() }}</span>
                    <button type="button" wire:click="edit({{ $u->id }})" class="min-w-0 flex-1 text-left">
                        <p class="truncate font-medium text-ink">{{ $u->name }}</p>
                        <p class="truncate text-sm text-ink-muted">{{ $u->email }}</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <x-status-badge :color="$u->role->color()">{{ $u->role->label() }}</x-status-badge>
                            @if (! $u->is_active)
                                <x-status-badge color="gray" dot>Dezactivat</x-status-badge>
                            @elseif ($u->hasPendingInvitation())
                                <x-status-badge color="amber" dot>Invitat</x-status-badge>
                            @endif
                        </div>
                    </button>
                    <x-icon name="pencil" class="size-5 text-gray-400" />
                </div>
            @endforeach
        </x-slot:cards>
    </x-data-table>


    <x-modal wire:model="showForm" :title="$editingId ? 'Editează utilizatorul' : 'Invită un utilizator'">
        <form id="user-form" wire:submit="save" class="space-y-4">
            <x-input label="Nume complet" wire:model="name" required />
            <x-input label="Email" type="email" wire:model="email" inputmode="email" required
                     :hint="$editingId ? 'Dacă schimbi emailul, contul primește o invitație nouă la adresa nouă (parola veche nu mai merge).' : 'Va primi pe acest email linkul de activare a contului.'" />
            <x-input label="Telefon" type="tel" wire:model="phone" inputmode="tel" />

            <div class="space-y-2">
                <span class="block text-sm font-medium text-ink">Rol</span>
                <div class="space-y-2">
                    @foreach ($roles as $r)
                        <label wire:key="role-{{ $r->value }}" class="flex cursor-pointer items-start gap-3 rounded-lg border border-line p-3 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50">
                            <input type="radio" wire:model="formRole" value="{{ $r->value }}" class="mt-0.5 size-4 text-brand-600 focus:ring-brand-500">
                            <span>
                                <span class="block text-sm font-medium text-ink">{{ $r->label() }}</span>
                                <span class="block text-sm text-ink-muted">{{ $r->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('formRole') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            @if ($editingId)
                <x-toggle wire:model="isActive" label="Cont activ" description="Un cont dezactivat nu se mai poate autentifica." />
            @endif
        </form>

        <x-slot:footer>
            @if ($editingId && $editingId !== auth()->id())
                <x-button variant="ghost" class="text-red-600 sm:mr-auto" wire:click="deleteUser({{ $editingId }})"
                          wire:confirm="Ștergi acest utilizator? Nu se va mai putea autentifica, iar emailul lui devine liber. Comenzile, recepțiile și jurnalul rămân.">Șterge utilizatorul</x-button>
            @endif
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="user-form" wire:loading.attr="disabled" wire:target="save">
                {{ $editingId ? 'Salvează' : 'Trimite invitația' }}
            </x-button>
        </x-slot:footer>
    </x-modal>

    {{-- Link de activare: când emailul nu a plecat sau la cerere --}}
    @if ($inviteLink)
        <div class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" x-data="{ copied: false }">
            <div class="absolute inset-0 bg-gray-900/50" wire:click="closeInviteLink"></div>
            <div class="relative w-full rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-lg sm:rounded-2xl">
                <h2 class="text-lg font-semibold">Link de activare pentru {{ $inviteLinkFor }}</h2>
                @if ($inviteMailFailed)
                    <p class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Emailul nu a putut fi trimis (serverul de email nu e configurat sau a refuzat conectarea). Trimite linkul de mai jos pe WhatsApp sau din emailul tău.</p>
                @else
                    <p class="mt-2 text-sm text-ink-muted">Trimite linkul pe WhatsApp, SMS sau email. Linkurile trimise anterior nu mai sunt valabile.</p>
                @endif
                <div class="mt-4 flex gap-2">
                    <input type="text" readonly value="{{ $inviteLink }}" x-ref="link" x-on:focus="$event.target.select()" class="form-control text-xs">
                    <x-button x-on:click="navigator.clipboard ? navigator.clipboard.writeText($refs.link.value).then(() => copied = true) : ($refs.link.select(), document.execCommand('copy'), copied = true)">
                        <span x-show="!copied">Copiază</span><span x-show="copied" x-cloak>Copiat ✓</span>
                    </x-button>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="https://wa.me/?text={{ urlencode('Bună! Ai fost invitat(ă) în '.config('app.name').'. Activează-ți contul aici: '.$inviteLink) }}" target="_blank" rel="noopener"
                       class="inline-flex items-center rounded-lg border border-line px-3 py-2 text-sm font-medium hover:bg-gray-50">Trimite pe WhatsApp</a>
                    <x-button variant="ghost" class="ml-auto" wire:click="closeInviteLink">Închide</x-button>
                </div>
            </div>
        </div>
    @endif
    <div class="mt-6">
        <livewire:sites.delegations :all="true" key="delegations-all" />
    </div>
</div>
