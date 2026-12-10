<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inbox\Actions\IncomingMessage;
use App\Modules\Inbox\Actions\MailboxReader;
use App\Modules\Inbox\Actions\ProcessInbox;
use App\Modules\Inbox\Livewire\ReplyPaste;
use App\Modules\Inbox\Livewire\ReplyReview;
use App\Modules\Inbox\Models\SupplierReply;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Quotes\Actions\CreateQuoteRequest;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Ai\ReplyReader;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** Etapa 3: răspunsurile scrise liber ale furnizorilor, citite cu AI, verificate și aplicate. */
class SupplierReplyTest extends TestCase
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
        config(['sitesupply.ocr.claude.key' => 'test-key', 'sitesupply.ocr.claude.model' => 'claude-haiku-5-5']);
    }

    /** Răspunsul pe care l-ar da Claude (prin API-ul simulat). */
    private function fakeClaude(array $input): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'tool_use', 'name' => 'raspuns', 'input' => $input]]])]);
    }

    private function mailbox(array $messages): void
    {
        $this->app->instance(MailboxReader::class, new class($messages) implements MailboxReader
        {
            public function __construct(private array $messages) {}

            public function unread(int $limit = 50): iterable
            {
                return $this->messages;
            }

            public function markSeen(IncomingMessage $message): void {}
        });
    }

    public function test_quoted_text_is_removed_from_replies(): void
    {
        $text = "Pret ciment 50 lei sac\nPlasa 100 lei in 2 zile\n\nÎn joi, 10 dec. 2026, SiteSupply <aprovizionare@x.ro> a scris:\n> Vă transmitem comanda";
        $this->assertSame("Pret ciment 50 lei sac\nPlasa 100 lei in 2 zile", SupplierReply::stripQuoted($text));
        $this->assertSame('ok', SupplierReply::stripQuoted("ok\n> citat\n> citat"));
    }

    public function test_pasted_reply_is_read_reviewed_and_applied_to_the_order(): void
    {
        $order = $this->makeOrder($this->makeSite(), $this->makeSupplier(['name' => 'Furnizor A']),
            [[$this->makeProduct('1', 'Ciment 40 kg', 'sac'), 10], [$this->makeProduct('2', 'Plasă sudată 5', 'buc'), 2]], $this->buyer);
        [$ciment, $plasa] = $order->lines;

        $this->fakeClaude([
            'lines' => [
                ['line' => 1, 'available' => true, 'unit_price' => 50, 'delivery_date' => today()->toDateString(), 'confidence' => 0.95],
                ['line' => 2, 'available' => true, 'unit_price' => 100, 'delivery_date' => today()->addDays(2)->toDateString(), 'confidence' => 0.9],
                ['line' => 9, 'unit_price' => 1],   // linie inexistentă → ignorată
            ],
            'transport_cost' => 50,
            'summary' => 'Ciment din stoc, plasa în 2 zile, transport 50 lei.',
        ]);

        Livewire::withQueryParams(['comanda' => $order->id])->test(ReplyPaste::class)
            ->set('text', "Preț ciment 50 lei sac livrare imediata\nPlasa sudata 100 lei livrare în 2 zile\nPreț livrare 50 lei")
            ->call('read');

        $reply = SupplierReply::sole();
        $this->assertSame('propus', $reply->status);
        $this->assertSame('lipit', $reply->source);
        $this->assertEquals(50, $reply->proposal['lines'][$ciment->id]['unit_price']);
        Http::assertSent(fn ($r) => str_contains($r->body(), 'Ciment 40 kg') && str_contains($r->body(), 'livrare imediata'));

        Livewire::test(ReplyReview::class, ['reply' => $reply->id])
            ->assertSet('rows.'.$ciment->id.'.unit_price', '50')
            ->assertSet('transport', '50')
            ->set('rows.'.$plasa->id.'.quantity', '1')   // omul corectează: doar 1 bucată
            ->call('apply')
            ->assertRedirect(route('orders.show', $order->id));

        $ciment->refresh();
        $plasa->refresh();
        $this->assertSame(ConfirmationStatus::Confirmed, $ciment->confirmation_status);
        $this->assertEquals(50, $ciment->unit_price);
        $this->assertSame(today()->toDateString(), $ciment->confirmed_date->toDateString());
        $this->assertSame(ConfirmationStatus::Partial, $plasa->confirmation_status);
        $this->assertEquals(100, $plasa->unit_price);
        $this->assertSame('aplicat', $reply->fresh()->status);
    }

    public function test_reply_email_to_an_order_is_read_automatically(): void
    {
        Notification::fake();
        $supplier = $this->makeSupplier(['name' => 'Furnizor A', 'email' => 'vanzari@furnizor.test']);
        $order = $this->makeOrder($this->makeSite(), $supplier, [[$this->makeProduct('1', 'Ciment 40 kg', 'sac'), 10]], $this->buyer);
        $this->fakeClaude(['lines' => [['line' => 1, 'available' => true, 'unit_price' => 50, 'delivery_date' => today()->toDateString()]], 'summary' => 'Din stoc, 50 lei.']);

        $this->mailbox([new IncomingMessage('r1@x', 'vanzari@furnizor.test', 'Furnizor A', 'Re: Comanda '.$order->number.' – Firma',
            "Avem din stoc, 50 lei sacul.\n\nOn Thu, 10 Dec 2026 SiteSupply wrote:\n> comanda", now(), [])]);

        $stats = app(ProcessInbox::class)->handle();

        $this->assertSame(1, $stats['replies']);
        $reply = SupplierReply::sole();
        $this->assertSame('propus', $reply->status);
        $this->assertSame($order->id, $reply->order_id);
        $this->assertSame('Avem din stoc, 50 lei sacul.', $reply->body);
        Notification::assertSentTo($this->buyer, PlanningAlert::class, fn ($n) => $n->alert['url'] === route('replies.show', $reply->id));

        // același email nu se citește de două ori; un email de la altcineva nu devine răspuns
        app(ProcessInbox::class)->handle();
        $this->mailbox([new IncomingMessage('r2@x', 'altcineva@gmail.com', null, 'Re: Comanda '.$order->number, 'ofertă spam', now(), [])]);
        app(ProcessInbox::class)->handle();
        $this->assertSame(1, SupplierReply::count());

        $this->get(route('orders.show', $order->id))->assertOk()->assertSee('Răspuns de la furnizor de verificat');
    }

    public function test_reply_is_routed_to_the_company_that_sent_the_order(): void
    {
        Notification::fake();
        // prima firmă (implicită pentru inbox) are și ea o comandă cu același număr
        $first = Tenant::query()->orderBy('id')->first();
        $this->assertSame($first->id, $this->buyer->tenant_id);
        $this->makeOrder($this->makeSite(), $this->makeSupplier(['email' => 'alt@furnizor.test']), [[$this->makeProduct('1', 'BCA', 'buc'), 5]], $this->buyer);

        $demoBuyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($demoBuyer);
        $supplier = $this->makeSupplier(['email' => 'vanzari@furnizor.test']);
        $order = $this->makeOrder($this->makeSite(), $supplier, [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $demoBuyer);
        $this->fakeClaude(['lines' => [['line' => 1, 'unit_price' => 50]]]);

        $this->mailbox([new IncomingMessage('r3@x', 'vanzari@furnizor.test', null, 'Re: Comanda '.$order->number, '50 lei sacul', now(), [])]);
        app(CurrentTenant::class)->set($first);
        app(ProcessInbox::class)->handle();

        $reply = SupplierReply::query()->withoutGlobalScopes()->sole();
        $this->assertSame($demoBuyer->tenant_id, $reply->tenant_id);
        $this->assertSame($order->id, $reply->order_id);
    }

    public function test_same_order_number_in_two_companies_uses_company_name_from_subject_or_links_nothing(): void
    {
        Notification::fake();
        $first = $this->buyer->tenant;
        $firstOrder = $this->makeOrder($this->makeSite(), $this->makeSupplier(['email' => 'a@furnizor.test']), [[$this->makeProduct('1', 'BCA', 'buc'), 5]], $this->buyer);

        $demo = Tenant::factory()->create(['name' => 'Demo']);
        $demoBuyer = $this->createTenantUser(Role::Procurement, $demo);
        $this->actingAsTenantUser($demoBuyer);
        $demoOrder = $this->makeOrder($this->makeSite(), $this->makeSupplier(['email' => 'b@furnizor.test']), [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $demoBuyer);
        $this->assertSame($firstOrder->number, $demoOrder->number);
        app(CurrentTenant::class)->set($first);

        // răspuns de la o adresă necunoscută, dar subiectul are numele firmei → Demo
        $this->mailbox([new IncomingMessage('n1@x', 'birou@altadresa.test', null, 'Re: Comanda '.$demoOrder->number.' – Demo', '', now(),
            [['name' => 'oferta.xlsx', 'content' => 'x', 'mime' => null]])]);
        app(ProcessInbox::class)->handle();
        $item = \App\Modules\Inbox\Models\InboxItem::query()->withoutGlobalScopes()->sole();
        $this->assertSame($demo->id, $item->tenant_id);
        $this->assertSame($demoOrder->id, $item->order_id);

        // fără nume de firmă: rămâne la firma implicită, dar fără să fie legat de comanda cu același număr
        $this->mailbox([new IncomingMessage('n2@x', 'birou@altadresa.test', null, 'Re: Comanda '.$demoOrder->number, '', now(),
            [['name' => 'alta.xlsx', 'content' => 'x', 'mime' => null]])]);
        app(ProcessInbox::class)->handle();
        $second = \App\Modules\Inbox\Models\InboxItem::query()->withoutGlobalScopes()->where('message_id', 'n2@x')->sole();
        $this->assertSame($first->id, $second->tenant_id);
        $this->assertNull($second->order_id);
    }

    public function test_reply_to_a_quote_request_fills_the_offer_after_review(): void
    {
        app(CurrentTenant::class)->get()->putSetting('modules.oferte', true);
        Mail::fake();
        Notification::fake();
        $supplier = $this->makeSupplier(['name' => 'Furnizor B', 'email' => 'b@furnizor.test']);
        $request = app(CreateQuoteRequest::class)->handle($this->makeSite(),
            [['product_id' => $this->makeProduct('1', 'Ciment', 'sac')->id, 'quantity' => 100, 'unit' => 'sac']],
            [$supplier->id => 'b@furnizor.test'], null, null, $this->buyer)['request'];
        $line = $request->lines[0];
        $this->fakeClaude(['lines' => [['line' => 1, 'available' => true, 'unit_price' => 27.5, 'delivery_date' => today()->addDays(3)->toDateString()]], 'transport_cost' => 0]);

        $this->mailbox([new IncomingMessage('q1@x', 'b@furnizor.test', null, 'Re: Cerere de ofertă '.$request->number.' – Firma', 'Ciment 27,50 lei, livrare în 3 zile, transport gratuit.', now(), [])]);
        app(ProcessInbox::class)->handle();

        $reply = SupplierReply::sole();
        $this->assertSame('oferta', $reply->kind);

        Livewire::test(ReplyReview::class, ['reply' => $reply->id])->call('apply')->assertRedirect(route('quotes.show', $request->id));

        $invitation = $request->invitations()->with('responses')->sole();
        $this->assertSame('raspuns', $invitation->status);
        $this->assertEquals(27.5, $invitation->responses->sole()->unit_price);
        $this->assertSame(3, $invitation->responses->sole()->delivery_days);
        $this->assertEquals(0, $invitation->transport_cost);
        $this->assertSame($line->id, $invitation->responses->sole()->quote_request_line_id);
    }

    public function test_without_ai_key_the_reply_waits_for_manual_completion(): void
    {
        config(['sitesupply.ocr.claude.key' => '']);
        $this->assertFalse(app(ReplyReader::class)->enabled());
        $order = $this->makeOrder($this->makeSite(), $this->makeSupplier(), [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $this->buyer);

        Livewire::withQueryParams(['comanda' => $order->id])->test(ReplyPaste::class)->set('text', 'Ciment 50 lei')->call('read');

        $reply = SupplierReply::sole();
        $this->assertSame('eroare', $reply->status);
        $this->assertStringContainsString('ANTHROPIC_API_KEY', $reply->error);

        Livewire::test(ReplyReview::class, ['reply' => $reply->id])
            ->set('rows.'.$order->lines[0]->id.'.unit_price', '50')
            ->set('rows.'.$order->lines[0]->id.'.delivery_date', today()->toDateString())
            ->call('apply')->assertHasNoErrors();
        $this->assertEquals(50, $order->lines()->first()->unit_price);
    }
}
