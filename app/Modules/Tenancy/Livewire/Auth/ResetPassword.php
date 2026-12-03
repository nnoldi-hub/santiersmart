<?php

namespace App\Modules\Tenancy\Livewire\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Folosit atât pentru resetarea parolei, cât și pentru activarea contului din invitație.
 */
#[Layout('layouts.guest')]
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    #[Locked]
    public bool $isInvite = false;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
        $this->isInvite = (bool) request()->query('invite', false);
    }

    public function resetPassword(): void
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $activated = false;

        $status = Password::reset(
            [
                'email' => Str::lower($this->email),
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password) use (&$activated): void {
                $activated = $user->last_login_at === null;
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    'last_login_at' => now(),
                ])->save();

                event(new PasswordReset($user));
                Auth::login($user);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        session()->regenerate();

        if ($activated && ($user = Auth::user())) {
            app(\App\Modules\Tenancy\Actions\NotifyAdmins::class)->activated($user);
        }

        session()->flash('success', $this->isInvite ? 'Bine ai venit! Contul tău este activ.' : 'Parola a fost schimbată.');

        $this->redirect(route('dashboard'));
    }

    public function render()
    {
        return view('tenancy::auth.reset-password')
            ->title($this->isInvite ? 'Activează contul' : 'Parolă nouă');
    }
}
