<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Support\PriceHistory;
use App\Modules\Inbox\Actions\IncomingMessage;
use App\Modules\Inbox\Actions\MailboxReader;
use App\Modules\Inbox\Actions\ProcessInbox;
use App\Modules\Inbox\Models\InboxItem;
use App\Modules\Orders\Actions\ImportOrderSheet;
use App\Modules\Orders\Actions\SendOrderToSupplier;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Mail\OrderToSupplier;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Quotes\Actions\CreateQuoteRequest;
use App\Modules\Quotes\Actions\QuoteReminders;
use App\Modules\Quotes\Mail\QuoteInvitationMail;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\SupplierSheet\SupplierSheet;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.3: fișa Excel pentru furnizor (comenzi și oferte), WhatsApp, reamintiri la oferte, istoric de prețuri. */
class SupplierSheetTest extends TestCase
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

    /** Completează fișa ca furnizorul: [rând => [coloană => valoare]] și întoarce calea fișierului. */
    private function fill(string $content, array $cells): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fisa').'.xlsx';
        file_put_contents($path, $content);
        $book = IOFactory::load($path);
        $sheet = $book->getSheet(0);
        foreach ($cells as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return $path;
    }

    public function test_order_sheet_round_trip_confirms_lines_and_updates_prices(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier(['email' => 'f@x.test']);
        $order = $this->makeOrder($site, $supplier, [[$this->makeProduct('1', 'Ciment', 'sac'), 10], [$this->makeProduct('2', 'Plasă sudată', 'buc'), 2, 90]], $this->buyer);
        [$ciment, $plasa] = $order->lines;

        $content = app(SupplierSheet::class)->forOrder($order);
        // rândul 7 = ciment, 8 = plasă (antet pe rândul 6)
        $path = $this->fill($content, [
            'I7' => '50', 'J7' => today()->format('d.m.Y'),
            'H8' => 1, 'I8' => 100, 'J8' => today()->addDays(2)->format('d.m.Y'), 'K8' => 'restul săptămâna viitoare',
        ]);

        $sheet = app(SupplierSheet::class)->read($path);
        $this->assertSame('order', $sheet['type']);
        $this->assertSame($order->id, $sheet['id']);
        $this->assertEquals(10, $sheet['rows'][$ciment->id]['quantity']);   // precompletat = cantitatea comandată

        $result = app(ImportOrderSheet::class)->handle($order, $sheet, $this->buyer);
        $this->assertSame(2, $result['lines']);
        $this->assertSame(2, $result['prices']);

        $ciment->refresh();
        $plasa->refresh();
        $this->assertSame(ConfirmationStatus::Confirmed, $ciment->confirmation_status);
        $this->assertEquals(50, $ciment->unit_price);
        $this->assertSame(today()->toDateString(), $ciment->confirmed_date->toDateString());
        $this->assertSame(ConfirmationStatus::Partial, $plasa->confirmation_status);
        $this->assertEquals(100, $plasa->unit_price);

        // o fișă a altei comenzi nu se poate prelua aici
        $other = $this->makeOrder($site, $supplier, [[$this->makeProduct('3', 'BCA', 'buc'), 5]], $this->buyer);
        $this->expectException(ValidationException::class);
        app(ImportOrderSheet::class)->handle($other, $sheet, $this->buyer);
    }

    public function test_untouched_sheet_sent_back_confirms_nothing(): void
    {
        $order = $this->makeOrder($this->makeSite(), $this->makeSupplier(), [[$this->makeProduct('1', 'Ciment', 'sac'), 10, 30]], $this->buyer);
        $path = tempnam(sys_get_temp_dir(), 'f').'.xlsx';
        file_put_contents($path, app(SupplierSheet::class)->forOrder($order));

        $this->expectException(ValidationException::class);
        app(ImportOrderSheet::class)->handle($order, app(SupplierSheet::class)->read($path), $this->buyer);
    }

    public function test_ordinary_excel_is_not_mistaken_for_a_sheet(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $book->getActiveSheet()->fromArray([['Cod', 'Denumire', 'Cantitate'], ['1', 'Ciment', 10]]);
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        $this->assertNull(app(SupplierSheet::class)->read($path));
    }

    public function test_order_email_carries_pdf_and_excel_sheet(): void
    {
        Mail::fake();
        $order = $this->makeOrder($this->makeSite(), $this->makeSupplier(), [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $this->buyer, send: false);
        $action = app(SendOrderToSupplier::class);
        $action->handle($order, ['f@x.test'], [], 'Comanda', $action->defaultMessage($order, $this->buyer), $this->buyer);

        Mail::assertSent(OrderToSupplier::class, fn ($m) => count($m->attachments()) === 2 && $m->excelName === 'confirmare-'.$order->number.'.xlsx');
    }

    public function test_filled_order_sheet_received_by_email_is_imported_automatically(): void
    {
        Queue::fake();
        Notification::fake();
        $this->createTenantUser(Role::Admin, $this->buyer->tenant);
        $order = $this->makeOrder($this->makeSite(), $this->makeSupplier(['email' => 'f@x.test']), [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $this->buyer);
        $path = $this->fill(app(SupplierSheet::class)->forOrder($order), ['I7' => 49.5, 'J7' => today()->addDay()->format('d.m.Y')]);

        $this->app->instance(MailboxReader::class, new class([new IncomingMessage('r1', 'f@x.test', 'Furnizor', 'Re: comanda', '', now(), [['name' => 'confirmare-'.$order->number.'.xlsx', 'content' => file_get_contents($path), 'mime' => null]])]) implements MailboxReader
        {
            public function __construct(private array $messages) {}

            public function unread(int $limit = 50): iterable
            {
                return $this->messages;
            }

            public function markSeen(IncomingMessage $message): void {}
        });

        app(ProcessInbox::class)->handle();

        $item = InboxItem::sole();
        $this->assertSame('procesat', $item->status);
        $this->assertSame(route('orders.show', $order->id), $item->result_url);
        $this->assertEquals(49.5, $order->lines()->first()->unit_price);
        $this->assertSame(ConfirmationStatus::Confirmed, $order->lines()->first()->confirmation_status);
    }

    public function test_quote_sheet_uploaded_on_public_page_fills_the_offer(): void
    {
        app(CurrentTenant::class)->get()->putSetting('modules.oferte', true);
        Mail::fake();
        Notification::fake();
        $p1 = $this->makeProduct('1', 'Ciment', 'sac');
        $p2 = $this->makeProduct('2', 'BCA', 'buc');
        $supplier = $this->makeSupplier(['email' => 'f@x.test', 'phone' => '0740 123 456']);
        $result = app(CreateQuoteRequest::class)->handle($this->makeSite(),
            [['product_id' => $p1->id, 'quantity' => 100, 'unit' => 'sac'], ['product_id' => $p2->id, 'quantity' => 500, 'unit' => 'buc']],
            [$supplier->id => 'f@x.test'], today()->addDays(3)->toDateString(), null, $this->buyer);
        $invitation = $result['request']->invitations()->sole();

        Mail::assertSent(QuoteInvitationMail::class, fn ($m) => count($m->attachments()) === 1);

        auth()->logout();
        $this->get(route('quotes.public.sheet', $invitation->token))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="oferta-'.$result['request']->number.'.xlsx"');

        $path = $this->fill(app(SupplierSheet::class)->forQuote($invitation), [
            'I7' => '28,5', 'J7' => 2, 'H8' => 'NU', 'I10' => 150,   // transport: 2 rânduri sub tabel
        ]);
        $this->post(route('quotes.public.upload', $invitation->token), ['sheet' => new UploadedFile($path, 'oferta.xlsx', null, null, true)])
            ->assertRedirect(route('quotes.public', $invitation->token));

        $invitation->refresh()->load('responses');
        $this->assertSame('raspuns', $invitation->status);
        $this->assertEquals(150, $invitation->transport_cost);
        $lines = $result['request']->lines;
        $this->assertEquals(28.5, $invitation->responses->firstWhere('quote_request_line_id', $lines[0]->id)->unit_price);
        $this->assertSame(2, $invitation->responses->firstWhere('quote_request_line_id', $lines[0]->id)->delivery_days);
        $this->assertFalse($invitation->responses->firstWhere('quote_request_line_id', $lines[1]->id)->available);

        // WhatsApp: numărul furnizorului în format internațional, linkul în mesaj
        $this->actingAsTenantUser($this->buyer);
        $url = $invitation->load('request.site', 'supplier')->whatsappUrl('Firma Test');
        $this->assertStringStartsWith('https://wa.me/40740123456?text=', $url);
        $this->assertStringContainsString(rawurlencode($invitation->url()), $url);
        $this->assertSame('', QuoteInvitation::phoneForWhatsapp(null));
        $this->assertSame('40740123456', QuoteInvitation::phoneForWhatsapp('+40 740 123 456'));
    }

    public function test_quote_reminders_once_before_deadline_and_deadline_notice_once(): void
    {
        app(CurrentTenant::class)->get()->putSetting('modules.oferte', true);
        Mail::fake();
        Notification::fake();
        $p = $this->makeProduct('1', 'Ciment', 'sac');
        $a = $this->makeSupplier(['email' => 'a@x.test']);
        $b = $this->makeSupplier(['email' => 'b@x.test']);
        $request = app(CreateQuoteRequest::class)->handle($this->makeSite(), [['product_id' => $p->id, 'quantity' => 10, 'unit' => 'sac']],
            [$a->id => 'a@x.test', $b->id => 'b@x.test'], today()->addDays(3)->toDateString(), null, $this->buyer)['request'];
        $request->invitations()->where('supplier_id', $a->id)->update(['status' => 'raspuns', 'responded_at' => now()]);
        Mail::fake();

        $this->assertSame(['emails' => 0, 'deadlines' => 0], app(QuoteReminders::class)->handle());   // prea devreme

        $this->travel(2)->days();   // cu o zi înainte de termen
        $this->assertSame(['emails' => 1, 'deadlines' => 0], app(QuoteReminders::class)->handle());
        Mail::assertSent(QuoteInvitationMail::class, fn ($m) => $m->hasTo('b@x.test') && $m->reminder);
        $this->assertSame(['emails' => 0, 'deadlines' => 0], app(QuoteReminders::class)->handle());   // o singură dată

        $this->travel(2)->days();   // după termen
        $this->assertSame(['emails' => 0, 'deadlines' => 1], app(QuoteReminders::class)->handle());
        Notification::assertSentTo($this->buyer, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], 'Termen trecut') && str_contains($n->alert['body'], '1 din 2'));
        $this->assertSame(['emails' => 0, 'deadlines' => 0], app(QuoteReminders::class)->handle());
    }

    public function test_price_history_combines_orders_and_offers(): void
    {
        app(CurrentTenant::class)->get()->putSetting('modules.oferte', true);
        Mail::fake();
        Notification::fake();
        $ciment = $this->makeProduct('1', 'Ciment', 'sac');
        $dedeman = $this->makeSupplier(['name' => 'Dedeman', 'email' => 'd@x.test']);
        $this->makeOrder($this->makeSite(), $dedeman, [[$ciment, 10, 31]], $this->buyer);

        $request = app(CreateQuoteRequest::class)->handle($this->makeSite(), [['product_id' => $ciment->id, 'quantity' => 10, 'unit' => 'sac']],
            [$dedeman->id => 'd@x.test'], null, null, $this->buyer)['request'];
        $inv = $request->invitations()->sole();
        $this->post(route('quotes.public.submit', $inv->token), ['rows' => [$request->lines[0]->id => ['available' => '1', 'unit_price' => '29']]]);

        $history = app(PriceHistory::class)->history($ciment->id);
        $this->assertCount(2, $history);
        $this->assertEqualsCanonicalizing(['comandă', 'ofertă'], $history->pluck('kind')->all());
        $this->assertEquals(31, app(PriceHistory::class)->lastPaid($ciment->id)['price']);
        $this->assertSame('Dedeman', app(PriceHistory::class)->lastPaid($ciment->id)['supplier']);
    }
}
