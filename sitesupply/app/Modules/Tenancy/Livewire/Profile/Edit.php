<?php

namespace App\Modules\Tenancy\Livewire\Profile;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Profilul meu')]
class Edit extends Component
{
    public string $name = '';

    public string $phone = '';

    public bool $notify_email = true;

    public bool $notify_logins = false;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = $this->user();
        $this->name = $user->name;
        $this->phone = (string) $user->phone;
        $this->notify_email = (bool) $user->notify_email;
        $this->notify_logins = (bool) $user->notify_logins;
    }

    public function updatedNotifyLogins(bool $value): void
    {
        abort_unless($this->user()->isAdmin(), 403);
        $this->user()->update(['notify_logins' => $value]);
        $this->dispatch('toast', type: 'success', message: $value ? 'Vei fi anunțat la fiecare conectare a colegilor.' : 'Nu mai primești anunț la conectările colegilor.');
    }

    public function updatedNotifyEmail(bool $value): void
    {
        $this->user()->update(['notify_email' => $value]);
        $this->dispatch('toast', type: 'success', message: $value ? 'Vei primi emailul zilnic de aprovizionare.' : 'Emailul zilnic a fost oprit.');
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $this->user()->update(['name' => $data['name'], 'phone' => $data['phone'] ?: null]);

        $this->dispatch('toast', type: 'success', message: 'Profilul a fost actualizat.');
    }

    public function savePassword(): void
    {
        $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $user = $this->user();

        if (Hash::check($this->password, $user->password)) {
            $this->addError('password', 'Parola nouă trebuie să fie diferită de cea actuală.');

            return;
        }

        $user->update(['password' => $this->password]);
        $this->reset(['current_password', 'password', 'password_confirmation']);

        $this->dispatch('toast', type: 'success', message: 'Parola a fost schimbată.');
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render()
    {
        return view('tenancy::profile.edit', ['user' => $this->user()]);
    }
}
