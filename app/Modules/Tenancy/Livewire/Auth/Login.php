<?php

namespace App\Modules\Tenancy\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Autentificare')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = Str::transliterate(Str::lower($this->email).'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Prea multe încercări. Încearcă din nou peste {$seconds} secunde.",
            ]);
        }

        $credentials = [
            'email' => Str::lower($this->email),
            'password' => $this->password,
            'is_active' => true,
        ];

        if (! Auth::attempt($credentials, $this->remember)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'Emailul sau parola nu sunt corecte.',
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->tenant?->is_active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'Contul firmei este suspendat. Contactează suportul.',
            ]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $firstLogin = $user->last_login_at === null;
        $user->forceFill(['last_login_at' => now()])->save();

        $notify = app(\App\Modules\Tenancy\Actions\NotifyAdmins::class);
        $firstLogin && $user->invited_at ? $notify->activated($user) : $notify->loggedIn($user);

        $this->redirect(session()->pull('url.intended', route('dashboard')));
    }

    public function render()
    {
        return view('tenancy::auth.login');
    }
}
