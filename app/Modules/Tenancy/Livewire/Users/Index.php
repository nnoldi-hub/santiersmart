<?php

namespace App\Modules\Tenancy\Livewire\Users;

use App\Models\User;
use App\Modules\Tenancy\Actions\InviteUser;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Utilizatori')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    // Formular (invitare / editare)
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $formRole = 'sef_santier';

    public bool $isActive = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRole(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $user = User::findOrFail($id);   // filtrat automat pe firma curentă

        $this->resetValidation();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = (string) $user->phone;
        $this->formRole = $user->role->value;
        $this->isActive = $user->is_active;
        $this->showForm = true;
    }

    /** Linkul de activare afișat când emailul nu a putut fi trimis (sau la cerere). */
    public ?string $inviteLink = null;

    public ?string $inviteLinkFor = null;

    public bool $inviteMailFailed = false;

    public function copyInviteLink(int $id, InviteUser $invite): void
    {
        $user = User::findOrFail($id);
        $this->inviteLink = $invite->link($user);
        $this->inviteLinkFor = $user->name;
        $this->inviteMailFailed = false;
    }

    public function closeInviteLink(): void
    {
        $this->reset(['inviteLink', 'inviteLinkFor', 'inviteMailFailed']);
    }

    public function save(InviteUser $invite): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'email', 'max:190',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'formRole' => ['required', Rule::enum(Role::class)],
            'isActive' => ['boolean'],
        ]);

        /** @var User $me */
        $me = Auth::user();

        if ($this->editingId === null) {
            $invited = $invite->handle([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?: null,
                'role' => $data['formRole'],
            ], $me);

            if ($invite->lastError === null) {
                $this->dispatch('toast', type: 'success', message: 'Invitația a fost trimisă la '.$data['email'].'.');
            } else {
                $this->inviteLink = $invite->lastUrl;
                $this->inviteLinkFor = $invited->name;
                $this->inviteMailFailed = true;
            }
        } else {
            $user = User::findOrFail($this->editingId);
            $newRole = Role::from($data['formRole']);

            if ($user->is($me) && (! $data['isActive'] || $newRole !== Role::Admin)) {
                $this->addError('formRole', 'Nu îți poți schimba propriul rol și nici nu te poți dezactiva.');

                return;
            }

            if ($user->isAdmin() && ($newRole !== Role::Admin || ! $data['isActive']) && $this->activeAdminCount() <= 1) {
                $this->addError('formRole', 'Firma trebuie să aibă cel puțin un administrator activ.');

                return;
            }

            $user->update([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?: null,
                'role' => $newRole,
                'is_active' => $data['isActive'],
            ]);

            $this->dispatch('toast', type: 'success', message: 'Utilizatorul a fost actualizat.');
        }

        $this->showForm = false;
        $this->resetForm();
    }

    public function resendInvite(int $id, InviteUser $invite): void
    {
        $user = User::findOrFail($id);

        /** @var User $me */
        $me = Auth::user();
        if ($invite->resend($user, $me)) {
            $this->dispatch('toast', type: 'success', message: 'Invitația a fost retrimisă.');
        } else {
            $this->inviteLink = $invite->lastUrl;
            $this->inviteLinkFor = $user->name;
            $this->inviteMailFailed = true;
        }
    }

    private function activeAdminCount(): int
    {
        return User::where('role', Role::Admin)->where('is_active', true)->count();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'email', 'phone']);
        $this->formRole = Role::SiteManager->value;
        $this->isActive = true;
    }

    public function render()
    {
        $users = User::query()
            ->when($this->search !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($this->role !== '', fn ($q) => $q->where('role', $this->role))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(config('sitesupply.per_page'));

        return view('tenancy::users.index', [
            'users' => $users,
            'roles' => Role::cases(),
        ]);
    }
}
