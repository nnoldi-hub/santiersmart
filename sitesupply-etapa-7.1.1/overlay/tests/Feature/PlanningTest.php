<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Planning\Actions\PlanningService;
use App\Modules\Planning\Actions\SendDailyAlerts;
use App\Modules\Planning\Livewire\Bell;
use App\Modules\Planning\Livewire\Calendar;
use App\Modules\Planning\Models\Reminder;
use App\Modules\Planning\Notifications\DailyDigest;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Planificare: calendar, mementouri, atenționări zilnice.
 */
class PlanningTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($this->buyer);
    }

    public function test_order_by_is_needed_date_minus_lead_time(): void
    {
        $this->assertSame('2026-12-10', PlanningService::orderBy(\Carbon\Carbon::parse('2026-12-15'), 5)->toDateString());

        config(['sitesupply.planning.default_lead_time_days' => 3]);
        $this->assertSame('2026-12-12', PlanningService::orderBy(\Carbon\Carbon::parse('2026-12-15'), null)->toDateString());
        $this->assertNull(PlanningService::orderBy(null, 5));
    }

    public function test_events_include_what_to_order_deliveries_and_reminders(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('100', 'Ciment', 'sac');
        $ciment->update(['lead_time_days' => 4]);
        $bca = $this->makeProduct('200', 'BCA', 'buc');

        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 100, 'unit' => 'sac', 'needed_by' => today()->addDays(10)]);
        $this->makeOrder($site, $supplier, [[$bca, 50, null, today()->addDays(2)->toDateString()]], $this->buyer);
        Reminder::create(['title' => 'Sună furnizorul', 'due_on' => today(), 'created_by' => $this->buyer->id]);

        $events = app(PlanningService::class)->events($this->buyer, today(), today()->addDays(30));

        $order = $events->firstWhere('type', 'comanda');
        $this->assertNotNull($order);
        $this->assertSame(today()->addDays(6)->toDateString(), $order['date']->toDateString());

        $delivery = $events->firstWhere('type', 'livrare');
        $this->assertSame(today()->addDays(2)->toDateString(), $delivery['date']->toDateString());

        $this->assertSame('Sună furnizorul', $events->firstWhere('type', 'memento')['title']);
    }

    public function test_calendar_renders_and_reminders_can_be_managed(): void
    {
        $this->get(route('planning.index'))->assertOk()->assertSee('Planificare');
        $this->get(route('planning.index', ['view' => 'luna']))->assertOk();

        Livewire::test(Calendar::class)
            ->call('newReminder')
            ->set('reminder.title', 'Comandă betonul pentru placă')
            ->set('reminder.due_on', today()->addDay()->toDateString())
            ->call('saveReminder')
            ->assertHasNoErrors();

        $reminder = Reminder::firstOrFail();
        $this->assertSame($this->buyer->id, $reminder->created_by);

        Livewire::test(Calendar::class)->assertSee('Comandă betonul pentru placă')
            ->call('completeReminder', $reminder->id);

        $this->assertNotNull($reminder->fresh()->done_at);
    }

    public function test_reminders_are_not_visible_across_tenants(): void
    {
        Reminder::create(['title' => 'Secret', 'due_on' => today(), 'created_by' => $this->buyer->id]);

        $other = $this->createTenantUser(Role::Admin, \App\Modules\Tenancy\Models\Tenant::factory()->create());
        $this->actingAsTenantUser($other);

        $this->assertSame(0, Reminder::query()->count());
        $this->get(route('planning.index'))->assertOk()->assertDontSee('Secret');
    }

    public function test_daily_alerts_notify_once_and_send_digest(): void
    {
        Notification::fake();

        $site = $this->makeSite();
        $ciment = $this->makeProduct('100', 'Ciment', 'sac');
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 100, 'unit' => 'sac', 'needed_by' => today()->addDays(2)]);

        $tenant = app(CurrentTenant::class)->get();
        $stats = app(SendDailyAlerts::class)->handle($tenant);

        $this->assertGreaterThanOrEqual(1, $stats['notifications']);
        Notification::assertSentTo($this->buyer, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], 'Ciment'));
        Notification::assertSentTo($this->buyer, DailyDigest::class);
    }

    public function test_alerts_are_deduplicated_and_bell_marks_read(): void
    {
        $site = $this->makeSite();
        $ciment = $this->makeProduct('100', 'Ciment', 'sac');
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 100, 'unit' => 'sac', 'needed_by' => today()->addDay()]);

        $this->buyer->update(['notify_email' => false]);
        $tenant = app(CurrentTenant::class)->get();

        app(SendDailyAlerts::class)->handle($tenant);
        $count = $this->buyer->notifications()->count();
        $this->assertGreaterThan(0, $count);

        app(SendDailyAlerts::class)->handle($tenant);
        $this->assertSame($count, $this->buyer->notifications()->count());

        Livewire::test(Bell::class)->assertSee('Ciment')->call('markAllRead');
        $this->assertSame(0, $this->buyer->unreadNotifications()->count());

        $this->artisan('sitesupply:alerts --fara-email')->assertSuccessful();
        $this->get(route('notifications.index'))->assertOk()->assertSee('Ciment');
    }
}
