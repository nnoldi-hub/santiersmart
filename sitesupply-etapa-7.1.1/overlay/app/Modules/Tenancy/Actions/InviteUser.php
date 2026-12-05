<?php

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Notifications\InvitationNotification;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Creează un utilizator în firma curentă și îi trimite pe email linkul de setare a parolei.
 */
class InviteUser
{
    public function __construct(private readonly CurrentTenant $current) {}

    /**
     * @param  array{name: string, email: string, role: string, phone?: string|null}  $data
     */
    /** Rezultatul ultimei trimiteri: linkul de activare și dacă emailul a plecat. */
    public ?string $lastUrl = null;

    public ?string $lastError = null;

    public function handle(array $data, User $invitedBy): User
    {
        if (! $this->current->check()) {
            throw new \LogicException('Invitarea necesită o firmă curentă.');
        }

        $user = DB::transaction(fn () => User::create([
            'tenant_id' => $this->current->id(),
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'role' => Role::from($data['role']),
            'password' => Str::password(40),   // parolă aleatoare; utilizatorul își setează una
            'is_active' => true,
            'invited_at' => now(),
        ]));

        $this->send($user, $invitedBy);

        return $user;
    }

    /** @return bool  true dacă emailul a fost trimis */
    public function resend(User $user, User $invitedBy): bool
    {
        $user->forceFill(['invited_at' => now()])->save();

        return $this->send($user, $invitedBy);
    }

    /** Link de activare nou, fără email (de trimis pe WhatsApp etc.). Linkurile vechi nu mai sunt valabile. */
    public function link(User $user): string
    {
        $user->forceFill(['invited_at' => now()])->save();

        return self::url(Password::broker()->createToken($user), $user->getEmailForPasswordReset());
    }

    public static function url(string $token, string $email): string
    {
        return route('password.reset', ['token' => $token, 'email' => $email, 'invite' => 1]);
    }

    /** Trimite emailul; dacă serverul de email nu merge, nu oprește aplicația – linkul rămâne în $lastUrl. */
    private function send(User $user, User $invitedBy): bool
    {
        $token = Password::broker()->createToken($user);
        $this->lastUrl = self::url($token, $user->getEmailForPasswordReset());
        $this->lastError = null;

        try {
            $user->notify(new InvitationNotification(
                token: $token,
                companyName: $this->current->get()->name,
                invitedByName: $invitedBy->name,
            ));

            return true;
        } catch (\Throwable $e) {
            report($e);
            $this->lastError = $e->getMessage();

            return false;
        }
    }
}
