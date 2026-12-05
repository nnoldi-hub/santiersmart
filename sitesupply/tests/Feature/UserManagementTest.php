<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Livewire\Auth\ResetPassword;
use App\Modules\Tenancy\Livewire\Users\Index;
use App\Modules\Tenancy\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_admin_can_open_users_page(): void
    {
        $this->actingAs($this->createTenantUser(Role::Admin))
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Invită utilizator');
    }

    public function test_non_admin_roles_cannot_open_users_page(): void
    {
        foreach ([Role::Procurement, Role::SiteManager, Role::Accounting, Role::Viewer] as $role) {
            $this->actingAs($this->createTenantUser($role))
                ->get(route('users.index'))
                ->assertForbidden();
        }
    }

    public function test_admin_can_invite_a_user(): void
    {
        Notification::fake();
        $admin = $this->createTenantUser(Role::Admin);

        $this->actingAsTenantUser($admin);

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'Ion Șantier')
            ->set('email', 'Ion@Firma.ro')
            ->set('formRole', Role::SiteManager->value)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $invited = User::where('email', 'ion@firma.ro')->firstOrFail();

        $this->assertSame($admin->tenant_id, $invited->tenant_id);
        $this->assertSame(Role::SiteManager, $invited->role);
        $this->assertTrue($invited->hasPendingInvitation());

        Notification::assertSentTo($invited, InvitationNotification::class);
    }

    public function test_invite_link_is_shown_when_email_cannot_be_sent(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        // server de email care refuză conectarea (ca un SMTP cu parolă greșită)
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'Aura Grec')
            ->set('email', 'aura@firma.ro')
            ->set('formRole', Role::Procurement->value)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('inviteMailFailed', true)
            ->assertSet('inviteLinkFor', 'Aura Grec');

        $invited = User::where('email', 'aura@firma.ro')->firstOrFail();
        $this->assertTrue($invited->hasPendingInvitation());

        Livewire::test(Index::class)
            ->call('copyInviteLink', $invited->id)
            ->assertSet('inviteMailFailed', false)
            ->assertSee('reset-password', false);
    }

    public function test_changing_email_reinvites_and_user_can_be_deleted(): void
    {
        Notification::fake();
        $admin = $this->createTenantUser(Role::Admin);
        $tester = $this->createTenantUser(Role::Procurement, $admin->tenant, ['email' => 'test@firma.ro', 'last_login_at' => now()]);
        $this->actingAsTenantUser($admin);

        Livewire::test(Index::class)
            ->call('edit', $tester->id)
            ->set('email', 'aura@firma.ro')
            ->call('save')
            ->assertHasNoErrors();

        $tester->refresh();
        $this->assertSame('aura@firma.ro', $tester->email);
        $this->assertTrue($tester->hasPendingInvitation());           // redevine „invitat”
        Notification::assertSentTo($tester, InvitationNotification::class);

        Livewire::test(Index::class)->call('deleteUser', $tester->id)->assertHasNoErrors();

        $this->assertSoftDeleted('users', ['id' => $tester->id]);
        $this->assertNull(User::where('email', 'aura@firma.ro')->first());   // emailul e liber

        // propriul cont nu se poate șterge
        Livewire::test(Index::class)->call('deleteUser', $admin->id)->assertHasErrors(['formRole']);
    }

    public function test_email_must_be_unique_across_all_companies(): void
    {
        $this->createTenantUser(attributes: ['email' => 'luat@firma.ro']);   // altă firmă
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));

        Livewire::test(Index::class)
            ->set('name', 'Cineva')
            ->set('email', 'luat@firma.ro')
            ->set('formRole', Role::Viewer->value)
            ->call('save')
            ->assertHasErrors('email');
    }

    public function test_last_admin_cannot_be_demoted(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $other = $this->createTenantUser(Role::Viewer, $admin->tenant);

        // Un al doilea "admin" care încearcă să modifice: folosim chiar adminul, pe el însuși
        $this->actingAsTenantUser($admin);

        Livewire::test(Index::class)
            ->call('edit', $admin->id)
            ->set('formRole', Role::Viewer->value)
            ->call('save')
            ->assertHasErrors('formRole');

        $this->assertSame(Role::Admin, $admin->fresh()->role);
        $this->assertSame(Role::Viewer, $other->fresh()->role);
    }

    public function test_admin_can_change_role_and_deactivate_another_user(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $user = $this->createTenantUser(Role::Viewer, $admin->tenant);

        $this->actingAsTenantUser($admin);

        Livewire::test(Index::class)
            ->call('edit', $user->id)
            ->set('formRole', Role::Procurement->value)
            ->set('isActive', false)
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame(Role::Procurement, $user->role);
        $this->assertFalse($user->is_active);
    }

    public function test_invited_user_can_activate_account(): void
    {
        Notification::fake();
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        Livewire::test(Index::class)
            ->set('name', 'Nou')
            ->set('email', 'nou@firma.ro')
            ->set('formRole', Role::Viewer->value)
            ->call('save');

        $invited = User::where('email', 'nou@firma.ro')->firstOrFail();

        $token = null;
        Notification::assertSentTo($invited, InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        auth()->logout();

        Livewire::test(ResetPassword::class, ['token' => $token])
            ->set('email', 'nou@firma.ro')
            ->set('password', 'ParolaNoua123')
            ->set('password_confirmation', 'ParolaNoua123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $invited->refresh();
        $this->assertTrue(Hash::check('ParolaNoua123', $invited->password));
        $this->assertFalse($invited->hasPendingInvitation());
        $this->assertAuthenticatedAs($invited);

        // administratorul e anunțat (clopoțel + email)
        Notification::assertSentTo($admin, \App\Modules\Tenancy\Notifications\AccountActivity::class,
            fn ($n, $channels) => str_contains($n->data['title'], 'Nou') && in_array('mail', $channels, true));
    }

    public function test_admin_can_opt_in_to_login_notifications(): void
    {
        Notification::fake();
        $admin = $this->createTenantUser(Role::Admin, null, ['notify_logins' => true]);
        $colleague = $this->createTenantUser(Role::Procurement, $admin->tenant, [
            'email' => 'coleg@firma.ro', 'password' => 'Parola1234', 'last_login_at' => now()->subDay(),
        ]);

        Livewire::test(\App\Modules\Tenancy\Livewire\Auth\Login::class)
            ->set('email', 'coleg@firma.ro')
            ->set('password', 'Parola1234')
            ->call('login');

        Notification::assertSentTo($admin, \App\Modules\Tenancy\Notifications\AccountActivity::class,
            fn ($n, $channels) => str_contains($n->data['title'], 's-a conectat') && $channels === ['database']);
    }

    public function test_user_changes_are_written_to_audit_log(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $user = $this->createTenantUser(Role::Viewer, $admin->tenant);
        $this->actingAsTenantUser($admin);

        $user->update(['role' => Role::Accounting]);

        $log = $user->auditLogs()->where('event', 'updated')->latest('id')->firstOrFail();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('vizualizare', $log->old_values['role']);
        $this->assertSame('contabilitate', $log->new_values['role']);
    }
}
