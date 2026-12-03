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

    public function resend(User $user, User $invitedBy): void
    {
        $user->forceFill(['invited_at' => now()])->save();
        $this->send($user, $invitedBy);
    }

    private function send(User $user, User $invitedBy): void
    {
        $token = Password::broker()->createToken($user);

        $user->notify(new InvitationNotification(
            token: $token,
            companyName: $this->current->get()->name,
            invitedByName: $invitedBy->name,
        ));
    }
}
