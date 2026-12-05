<?php

namespace App\Modules\Tenancy\Livewire\Auth;

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Am uitat parola')]
class ForgotPassword extends Component
{
    public string $email = '';

    public bool $sent = false;

    public function sendLink(): void
    {
        $this->validate(['email' => ['required', 'email']]);

        // Răspunsul e același indiferent dacă emailul există (nu dezvăluim conturile)
        Password::sendResetLink(['email' => Str::lower($this->email)]);

        $this->sent = true;
    }

    public function render()
    {
        return view('tenancy::auth.forgot-password');
    }
}
