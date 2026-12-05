<?php

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Notifications\AccountActivity;
use Illuminate\Support\Collection;

/**
 * Anunță administratorii firmei despre activitatea conturilor colegilor.
 */
class NotifyAdmins
{
    /** Contul invitat a fost activat (prima autentificare): clopoțel + email pentru toți administratorii. */
    public function activated(User $user): void
    {
        $this->send($this->admins($user), [
            'key' => 'cont-activat|'.$user->id.'|'.now()->timestamp,
            'type' => 'cont',
            'title' => $user->name.' și-a activat contul',
            'body' => $user->role->label().' · '.$user->email.' · '.now()->format('d.m.Y H:i'),
            'url' => route('users.index'),
            'color' => 'green',
        ], withMail: true);
    }

    /** Autentificare: doar pentru administratorii care au cerut asta în profil (fără email). */
    public function loggedIn(User $user): void
    {
        $this->send($this->admins($user)->where('notify_logins', true), [
            'key' => 'login|'.$user->id.'|'.now()->timestamp,
            'type' => 'cont',
            'title' => $user->name.' s-a conectat',
            'body' => $user->role->label().' · '.now()->format('d.m.Y H:i'),
            'url' => route('users.index'),
            'color' => 'blue',
        ]);
    }

    /** @return Collection<int, User> */
    private function admins(User $user): Collection
    {
        return User::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('role', Role::Admin->value)
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->get();
    }

    /**
     * @param  Collection<int, User>  $admins
     * @param  array<string, string>  $data
     */
    private function send(Collection $admins, array $data, bool $withMail = false): void
    {
        foreach ($admins as $admin) {
            try {
                $admin->notify(new AccountActivity($data, $withMail));
            } catch (\Throwable $e) {
                report($e);   // emailul indisponibil nu blochează autentificarea colegului
                if ($withMail) {
                    $admin->notify(new AccountActivity($data, false));
                }
            }
        }
    }
}
