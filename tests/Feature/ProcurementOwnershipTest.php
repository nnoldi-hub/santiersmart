<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inbox\Models\InboxItem;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Orders\Actions\ConfirmationReminders;
use App\Modules\Orders\Livewire\Index as OrdersIndex;
use App\Modules\Orders\Models\Order;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Sites\Livewire\Delegations;
use App\Modules\Sites\Livewire\Index as SitesIndex;
use App\Modules\Sites\Models\Delegation;
use App\Modules\Sites\Models\Site;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Fiecare om de la aprovizionare vede doar șantierele lui (congregații diferite),
 * cu înlocuitor temporar când lipsește; administratorul vede tot.
 */
class ProcurementOwnershipTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $maria;

    private User $ion;

    private User $admin;

    private Site $siteMaria;

    private Site $siteIon;

    private Order $orderMaria;

    private Order $orderIon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createTenantUser(Role::Admin);
        $tenant = $this->admin->tenant;
        $this->maria = $this->createTenantUser(Role::Procurement, $tenant, ['name' => 'Maria']);
        $this->ion = $this->createTenantUser(Role::Procurement, $tenant, ['name' => 'Ion']);

        $this->actingAsTenantUser($this->admin);   // furnizorii și materialele sunt comune
        $supplier = $this->makeSupplier();
        $product = $this->makeProduct('1', 'Ciment', 'sac');

        $this->actingAsTenantUser($this->maria);
        $this->siteMaria = $this->makeSite(['name' => 'Congregația Nord']);   // devine automat al Mariei
        $this->orderMaria = $this->makeOrder($this->siteMaria, $supplier, [[$product, 10]], $this->maria);

        $this->actingAsTenantUser($this->ion);
        $this->siteIon = $this->makeSite(['name' => 'Congregația Sud']);
        $this->orderIon = $this->makeOrder($this->siteIon, $supplier, [[$product, 5]], $this->ion);
    }

    public function test_site_created_by_buyer_belongs_to_them(): void
    {
        $this->assertSame([$this->maria->id], $this->siteMaria->procurers()->pluck('users.id')->all());
        $this->assertSame([$this->ion->id], $this->siteIon->procurers()->pluck('users.id')->all());
    }

    public function test_each_buyer_sees_only_own_sites_orders_and_pages(): void
    {
        $this->actingAsTenantUser($this->maria);

        $this->assertSame([$this->siteMaria->id], Site::query()->visibleTo($this->maria)->pluck('id')->all());
        $this->assertSame([$this->orderMaria->id], Order::query()->visibleTo($this->maria)->pluck('id')->all());

        $this->get(route('orders.index'))->assertOk()->assertSee($this->orderMaria->number)->assertDontSee($this->orderIon->number);
        $this->get(route('sites.index'))->assertOk()->assertSee('Congregația Nord')->assertDontSee('Congregația Sud');
        $this->get(route('orders.show', $this->orderIon->id))->assertNotFound();
        $this->get(route('sites.show', $this->siteIon->id))->assertNotFound();
        $this->get(route('orders.export', ['order' => $this->orderIon->id, 'format' => 'pdf']))->assertNotFound();
    }

    public function test_admin_sees_everything_and_can_filter_by_responsible(): void
    {
        $this->actingAsTenantUser($this->admin);

        $this->assertCount(2, Order::query()->visibleTo($this->admin)->get());
        Livewire::test(OrdersIndex::class)
            ->set('status', '')
            ->set('resp', (string) $this->ion->id)
            ->assertSee($this->orderIon->number)
            ->assertDontSee($this->orderMaria->number);
    }

    public function test_company_can_let_procurement_see_all_sites(): void
    {
        $this->actingAsTenantUser($this->ion);
        // aceeași instanță a firmei pe care o folosește aplicația (altfel setarea ar fi citită dintr-o copie veche)
        app(\App\Shared\Tenancy\CurrentTenant::class)->get()->putSetting('procurement.see_all', true);

        $this->assertCount(2, Order::query()->visibleTo($this->ion)->get());
    }

    public function test_site_can_have_two_responsibles(): void
    {
        $this->actingAsTenantUser($this->admin);
        Livewire::test(SitesIndex::class)
            ->call('edit', $this->siteMaria->id)
            ->set('procurers', [(string) $this->maria->id, (string) $this->ion->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Site::query()->visibleTo($this->ion)->whereKey($this->siteMaria->id)->exists());
        $this->assertTrue(Site::query()->visibleTo($this->maria)->whereKey($this->siteMaria->id)->exists());

        // nu mai mult de 2
        $third = $this->createTenantUser(Role::Procurement, $this->admin->tenant);
        Livewire::test(SitesIndex::class)
            ->call('edit', $this->siteMaria->id)
            ->set('procurers', [(string) $this->maria->id, (string) $this->ion->id, (string) $third->id])
            ->call('save')
            ->assertHasErrors('procurers');
    }

    public function test_buyer_cannot_remove_themselves_from_own_site(): void
    {
        $this->actingAsTenantUser($this->maria);
        Livewire::test(SitesIndex::class)
            ->call('edit', $this->siteMaria->id)
            ->set('procurers', [])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$this->maria->id], $this->siteMaria->procurers()->pluck('users.id')->all());
    }

    public function test_delegate_sees_owner_sites_only_during_the_period(): void
    {
        Notification::fake();
        $this->actingAsTenantUser($this->maria);

        Livewire::test(Delegations::class)
            ->call('open')
            ->set('delegate_id', (string) $this->ion->id)
            ->set('starts_on', today()->toDateString())
            ->set('ends_on', today()->addDays(3)->toDateString())
            ->set('note', 'concediu')
            ->call('save')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->ion, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], 'Maria'));
        $this->assertCount(2, Order::query()->visibleTo($this->ion)->get());
        $this->assertCount(1, Order::query()->visibleTo($this->maria)->get(), 'Maria nu primește șantierele lui Ion');

        $this->travel(5)->days();
        $this->assertSame([$this->orderIon->id], Order::query()->visibleTo($this->ion)->pluck('id')->all());
    }

    public function test_delegation_can_be_stopped_early(): void
    {
        $delegation = Delegation::create([
            'owner_id' => $this->maria->id, 'delegate_id' => $this->ion->id,
            'starts_on' => today(), 'ends_on' => today()->addDays(10),
        ]);
        $this->assertCount(2, Order::query()->visibleTo($this->ion)->get());

        $this->actingAsTenantUser($this->maria);
        Livewire::test(Delegations::class)->call('stop', $delegation->id);

        $this->assertCount(1, Order::query()->visibleTo($this->ion)->get());
    }

    public function test_unidentified_documents_are_visible_to_all_buyers_identified_only_to_owner(): void
    {
        $base = ['from_email' => 'x@furnizor.ro', 'received_at' => now(), 'path' => 'inbox/x', 'kind' => 'excel', 'status' => 'nou'];
        $unknown = InboxItem::create($base + ['message_id' => 'a', 'filename' => 'necunoscut.xlsx']);
        $mine = InboxItem::create($base + ['message_id' => 'b', 'filename' => 'maria.xlsx', 'order_id' => $this->orderMaria->id]);

        $this->assertEqualsCanonicalizing([$unknown->id, $mine->id], InboxItem::query()->visibleTo($this->maria)->pluck('id')->all());
        $this->assertSame([$unknown->id], InboxItem::query()->visibleTo($this->ion)->pluck('id')->all());

        $invoice = fn (array $a) => tap((new Invoice)->forceFill($a + ['number' => 'F'.mt_rand(), 'issue_date' => today()]))->save();
        $free = $invoice(['order_id' => null]);
        $hers = $invoice(['order_id' => $this->orderMaria->id]);

        $this->assertEqualsCanonicalizing([$free->id, $hers->id], Invoice::query()->visibleTo($this->maria)->pluck('id')->all());
        $this->assertSame([$free->id], Invoice::query()->visibleTo($this->ion)->pluck('id')->all());

        $this->actingAsTenantUser($this->ion);
        $this->get(route('invoices.show', $hers->id))->assertNotFound();
        $this->get(route('invoices.show', $free->id))->assertOk();
    }

    public function test_reminders_go_to_the_site_responsible_and_their_delegate(): void
    {
        Notification::fake();
        Delegation::create(['owner_id' => $this->maria->id, 'delegate_id' => $this->ion->id, 'starts_on' => today(), 'ends_on' => today()->addDays(2)]);
        Order::query()->whereKey($this->orderMaria->id)->update(['sent_at' => now()->subDays(5)]);

        app(ConfirmationReminders::class)->handle();

        Notification::assertSentTo($this->maria, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], $this->orderMaria->number));
        Notification::assertSentTo($this->ion, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], $this->orderMaria->number));
        Notification::assertNotSentTo($this->admin, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], $this->orderMaria->number));
    }
}
