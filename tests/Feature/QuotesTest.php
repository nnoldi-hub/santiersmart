<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Quotes\Actions\CreateQuoteRequest;
use App\Modules\Quotes\Livewire\Create;
use App\Modules\Quotes\Livewire\Show;
use App\Modules\Quotes\Mail\QuoteInvitationMail;
use App\Modules\Quotes\Mail\QuoteOutcomeMail;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Modules\Sites\Livewire\Show as SiteShow;
use App\Modules\Sites\Models\Site;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** Etapa 1: cereri de ofertă – din necesar, link unic pe email, comparație, câștigători pe linii, comenzi. */
class QuotesTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $buyer;

    private Site $site;

    /** @var array<string, Supplier> */
    private array $suppliers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($this->buyer);
        $this->site = $this->makeSite(['name' => 'Congregația Est']);
        $this->suppliers = [
            'dedeman' => $this->makeSupplier(['name' => 'Dedeman', 'email' => 'oferte@dedeman.test']),
            'hornbach' => $this->makeSupplier(['name' => 'Hornbach', 'email' => 'vanzari@hornbach.test']),
            'local' => $this->makeSupplier(['name' => 'Depozit Local', 'email' => null]),
        ];
    }

    private function enable(): void
    {
        app(CurrentTenant::class)->get()->putSetting('modules.oferte', true);
    }

    /** @return array{0: QuoteRequest, 1: array<string, QuoteInvitation>} */
    private function makeRequest(): array
    {
        Mail::fake();
        $ciment = $this->makeProduct('1', 'Ciment 40 kg', 'sac');
        $bca = $this->makeProduct('2', 'BCA 25 cm', 'buc');

        $result = app(CreateQuoteRequest::class)->handle($this->site, [
            ['product_id' => $ciment->id, 'quantity' => 100, 'unit' => 'sac', 'needed_by' => today()->addWeek()->toDateString()],
            ['product_id' => $bca->id, 'quantity' => 500, 'unit' => 'buc'],
        ], [
            $this->suppliers['dedeman']->id => 'oferte@dedeman.test',
            $this->suppliers['hornbach']->id => 'vanzari@hornbach.test',
            $this->suppliers['local']->id => 'depozit@local.test',
        ], today()->addDays(3)->toDateString(), 'Livrare cu macara', $this->buyer);

        $request = $result['request'];
        $inv = $request->invitations()->with('supplier')->get()->keyBy(fn ($i) => array_search($i->supplier_id, array_map(fn ($s) => $s->id, $this->suppliers)));

        return [$request, $inv->all()];
    }

    public function test_module_is_off_by_default_and_hidden(): void
    {
        $this->get(route('quotes.index'))->assertNotFound();
        $this->get(route('quotes.create'))->assertNotFound();
        $this->get(route('sites.show', $this->site->id))->assertOk()->assertDontSee('Solicită ofertă');

        $this->enable();
        $this->get(route('quotes.index'))->assertOk()->assertSee('Cereri de ofertă');
    }

    public function test_request_from_site_requirement_sends_unique_links(): void
    {
        $this->enable();
        Mail::fake();
        $ciment = $this->makeProduct('1', 'Ciment 40 kg', 'sac');
        SiteRequirement::create(['site_id' => $this->site->id, 'product_id' => $ciment->id, 'quantity' => 120, 'unit' => 'sac']);

        Livewire::test(SiteShow::class, ['site' => $this->site->id])
            ->call('selectAllToOrder')
            ->call('quoteSelected')
            ->assertRedirect(route('quotes.create', ['din_necesar' => 1]));

        $this->assertSame(120.0, (float) session('quote_prefill')['lines'][0]['quantity']);

        Livewire::withQueryParams(['din_necesar' => 1])->test(Create::class)
            ->assertSet('site_id', (string) $this->site->id)
            ->assertSet('lines.0.quantity', '120')
            ->set('supplierIds', [(string) $this->suppliers['dedeman']->id, (string) $this->suppliers['local']->id])
            ->set('emails.'.$this->suppliers['local']->id, 'depozit@local.test')
            ->call('save')
            ->assertHasNoErrors();

        $request = QuoteRequest::sole();
        $this->assertSame('CO-'.now()->format('Y').'-001', $request->number);
        $this->assertCount(2, $request->invitations);
        Mail::assertSent(QuoteInvitationMail::class, 2);
        Mail::assertSent(QuoteInvitationMail::class, fn ($m) => $m->hasTo('depozit@local.test'));
        $this->assertSame('depozit@local.test', $this->suppliers['local']->fresh()->email);   // adresa ținută minte

        $tokens = $request->invitations->pluck('token');
        $this->assertSame(2, $tokens->unique()->count());
        $this->assertTrue($tokens->every(fn ($t) => strlen($t) === 48));
    }

    public function test_supplier_answers_without_account_and_buyer_is_notified(): void
    {
        $this->enable();
        Notification::fake();
        [$request, $inv] = $this->makeRequest();
        [$ciment, $bca] = $request->lines;

        auth()->logout();
        $page = $this->get(route('quotes.public', $inv['dedeman']->token));
        $page->assertOk()->assertSee('Ciment 40 kg')->assertSee('Livrare cu macara')->assertDontSee('Hornbach');
        $this->assertSame('vazuta', $inv['dedeman']->fresh()->status);

        $this->post(route('quotes.public.submit', $inv['dedeman']->token), [
            'rows' => [
                $ciment->id => ['available' => '1', 'unit_price' => '28,50', 'delivery_days' => '2'],
                $bca->id => ['available' => '1', 'unit_price' => '1.234,5', 'delivery_days' => '5'],
            ],
            'transport_cost' => '150',
        ])->assertRedirect(route('quotes.public', $inv['dedeman']->token));

        $fresh = $inv['dedeman']->fresh()->load('responses');
        $this->assertSame('raspuns', $fresh->status);
        $this->assertEquals(28.5, $fresh->responses->firstWhere('quote_request_line_id', $ciment->id)->unit_price);
        $this->assertEquals(1234.5, $fresh->responses->firstWhere('quote_request_line_id', $bca->id)->unit_price);
        $this->assertEquals(150, $fresh->transport_cost);
        Notification::assertSentTo($this->buyer, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], 'Dedeman'));

        $this->get(route('quotes.public', 'x'.str_repeat('a', 47)))->assertNotFound();
    }

    public function test_comparison_winners_per_line_and_accept_creates_orders_with_existing_code(): void
    {
        $this->enable();
        Notification::fake();
        [$request, $inv] = $this->makeRequest();
        [$ciment, $bca] = $request->lines;

        $answer = fn (QuoteInvitation $i, array $rows, array $extra = []) => $this->post(route('quotes.public.submit', $i->token), ['rows' => $rows] + $extra);
        $answer($inv['dedeman'], [$ciment->id => ['available' => '1', 'unit_price' => '30', 'delivery_days' => '1'], $bca->id => ['available' => '1', 'unit_price' => '9']], ['transport_cost' => '100']);
        $answer($inv['hornbach'], [$ciment->id => ['available' => '1', 'unit_price' => '27.5', 'delivery_days' => '4'], $bca->id => ['unit_price' => '']]);
        $this->post(route('quotes.public.submit', $inv['local']->token), ['decline' => '1', 'notes' => 'nu avem stoc']);
        $this->assertSame('refuzat', $inv['local']->fresh()->status);

        $this->actingAsTenantUser($this->buyer);
        Mail::fake();
        $page = Livewire::test(Show::class, ['quote' => $request->id])
            ->assertSee('Hornbach')->assertSee('nu ofertează')
            ->call('pickCheapest')
            ->assertSet('winners.'.$ciment->id, (string) $inv['hornbach']->id)    // 27,50 < 30
            ->assertSet('winners.'.$bca->id, (string) $inv['dedeman']->id);       // doar Dedeman are BCA

        // Hornbach nu are BCA → nu poate câștiga linia
        $page->set('winners.'.$bca->id, (string) $inv['hornbach']->id)->call('accept')->assertHasErrors('winners.'.$bca->id);

        $page->set('winners.'.$bca->id, (string) $inv['dedeman']->id)
            ->set('notifyOthers', true)
            ->call('accept')
            ->assertHasNoErrors();

        $orders = Order::query()->where('quote_request_id', $request->id)->with('lines')->get()->keyBy('supplier_id');
        $this->assertCount(2, $orders);
        $hornbach = $orders[$this->suppliers['hornbach']->id];
        $dedeman = $orders[$this->suppliers['dedeman']->id];
        $this->assertSame(OrderStatus::Draft, $hornbach->status);
        $this->assertSame($this->site->id, $hornbach->site_id);
        $this->assertEquals(100, $hornbach->lines->sole()->quantity);
        $this->assertEquals(27.5, $hornbach->lines->sole()->unit_price);
        $this->assertSame(today()->addWeek()->toDateString(), $hornbach->lines->sole()->needed_by->toDateString());
        $this->assertEquals(500, $dedeman->lines->sole()->quantity);
        $this->assertEquals(9, $dedeman->lines->sole()->unit_price);
        $this->assertStringContainsString($request->number, $dedeman->notes);

        $this->assertSame('acceptata', $request->fresh()->status);
        $this->assertSame($dedeman->id, $inv['dedeman']->fresh()->order_id);
        Mail::assertNothingSent();   // ambii furnizori care au răspuns au câștigat ceva; Depozitul a refuzat

        // după acceptare, linkul nu mai primește oferte
        $this->post(route('quotes.public.submit', $inv['hornbach']->token), ['rows' => []])->assertStatus(410);
        $this->get(route('quotes.public', $inv['hornbach']->token))->assertOk()->assertSee('nu se mai primesc oferte');
    }

    public function test_losers_get_thank_you_email_when_requested(): void
    {
        $this->enable();
        Notification::fake();
        [$request, $inv] = $this->makeRequest();
        [$ciment] = $request->lines;
        foreach (['dedeman' => '30', 'hornbach' => '27'] as $key => $price) {
            $this->post(route('quotes.public.submit', $inv[$key]->token), ['rows' => [$ciment->id => ['available' => '1', 'unit_price' => $price]]]);
        }

        $this->actingAsTenantUser($this->buyer);
        Mail::fake();
        Livewire::test(Show::class, ['quote' => $request->id])
            ->set('winners', [$ciment->id => (string) $inv['hornbach']->id])
            ->set('notifyOthers', true)
            ->call('accept');

        Mail::assertSent(QuoteOutcomeMail::class, fn ($m) => $m->hasTo('oferte@dedeman.test'));
        Mail::assertNotSent(QuoteOutcomeMail::class, fn ($m) => $m->hasTo('vanzari@hornbach.test'));
    }

    public function test_link_stops_working_when_module_is_switched_off_and_other_buyers_cannot_see_it(): void
    {
        $this->enable();
        [$request, $inv] = $this->makeRequest();

        $other = $this->createTenantUser(Role::Procurement, $this->buyer->tenant);
        $this->actingAsTenantUser($other);
        $this->get(route('quotes.show', $request->id))->assertNotFound();

        app(CurrentTenant::class)->get()->putSetting('modules.oferte', false);
        auth()->logout();
        $this->get(route('quotes.public', $inv['dedeman']->token))->assertNotFound();
    }
}
