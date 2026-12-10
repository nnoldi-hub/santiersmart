<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\UnitConversion;
use App\Modules\Catalog\Support\PriceHistory;
use App\Modules\Catalog\Support\UnitConverter;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Inbox\Actions\IncomingMessage;
use App\Modules\Inbox\Actions\MailboxReader;
use App\Modules\Inbox\Actions\MimeParser;
use App\Modules\Inbox\Actions\ProcessInbox;
use App\Modules\Inbox\Livewire\Index as InboxPage;
use App\Modules\Inbox\Models\InboxItem;
use App\Modules\Orders\Actions\ConfirmationReminders;
use App\Modules\Orders\Actions\SendOrderToSupplier;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Mail\OrderToSupplier;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Backup\DatabaseBackup;
use App\Shared\Push\PushSubscription;
use App\Shared\Push\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Etapa 7: trimitere comenzi pe email, reamintiri de confirmare, inbox automat,
 * conversii de unități, prețuri, notificări push, backup.
 */
class AutomationTest extends TestCase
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

    // ------------------------------------------------------------------ Trimite furnizorului

    public function test_order_is_emailed_to_supplier_with_pdf_and_marked_sent(): void
    {
        Mail::fake();
        $supplier = $this->makeSupplier(['email' => null]);
        $order = $this->makeOrder($this->makeSite(), $supplier, [[$this->makeProduct('1', 'Ciment', 'sac'), 10, 30]], $this->buyer, send: false);

        $action = app(SendOrderToSupplier::class);
        $action->handle($order, ['vanzari@furnizor.ro'], [], 'Comanda '.$order->number, $action->defaultMessage($order, $this->buyer), $this->buyer);

        Mail::assertSent(OrderToSupplier::class, fn ($m) => $m->hasTo('vanzari@furnizor.ro') && count($m->attachments()) === 2);   // PDF + fișa Excel de confirmare
        $order->refresh();
        $this->assertSame(OrderStatus::Sent, $order->status);
        $this->assertNotNull($order->emailed_at);
        $this->assertSame('vanzari@furnizor.ro', $supplier->fresh()->email);
    }

    // ------------------------------------------------------------------ Reamintiri

    public function test_unconfirmed_orders_trigger_reminder_email_and_alert_once_per_interval(): void
    {
        Mail::fake();
        Notification::fake();
        $this->buyer->tenant->putSetting('reminders.after_days', 2);
        $this->buyer->tenant->putSetting('reminders.email_supplier', true);

        $supplier = $this->makeSupplier(['email' => 'oferte@furnizor.ro']);
        $this->travelTo(now()->subDays(3));
        $order = $this->makeOrder($this->makeSite(), $supplier, [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $this->buyer);
        $fresh = $this->makeOrder($this->makeSite(), $supplier, [[$this->makeProduct('2', 'BCA', 'buc'), 5]], $this->buyer, send: false);
        $this->travelBack();

        $stats = app(ConfirmationReminders::class)->handle();

        $this->assertSame(['orders' => 1, 'emails' => 1], $stats);
        Mail::assertSent(OrderToSupplier::class, fn ($m) => $m->hasTo('oferte@furnizor.ro') && str_contains($m->subjectLine, $order->number));
        Notification::assertSentTo($this->buyer, PlanningAlert::class, fn ($n) => str_contains($n->alert['title'], $order->number));
        $this->assertSame(1, $order->fresh()->confirmation_reminders);
        $this->assertSame(0, (int) $fresh->fresh()->confirmation_reminders);

        // a doua rulare în aceeași zi nu mai trimite
        $this->assertSame(['orders' => 0, 'emails' => 0], app(ConfirmationReminders::class)->handle());
    }

    // ------------------------------------------------------------------ Inbox

    public function test_mime_parser_reads_sender_subject_and_attachments(): void
    {
        $raw = "From: =?UTF-8?Q?Dedeman_S=C4=83?= <comenzi@dedeman.ro>\r\nSubject: =?UTF-8?B?Q29uZmlybWFyZSBDTUQtMjAyNi0wMDE=?=\r\n"
            ."Content-Type: multipart/mixed; boundary=\"XX\"\r\n\r\n--XX\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nSalut\r\n"
            ."--XX\r\nContent-Type: application/vnd.ms-excel; name=\"c.xlsx\"\r\nContent-Disposition: attachment; filename*=utf-8''confirmare%20%C8%99.xlsx\r\n"
            ."Content-Transfer-Encoding: base64\r\n\r\nSGVsbG8=\r\n--XX--\r\n";

        $parser = new MimeParser;
        $mail = $parser->parse($raw);

        $this->assertSame(['comenzi@dedeman.ro', 'Dedeman Să'], $parser->address($mail['headers']['from']));
        $this->assertSame('Confirmare CMD-2026-001', $parser->words($mail['headers']['subject']));
        $this->assertSame('confirmare ș.xlsx', $mail['attachments'][0]['name']);
        $this->assertSame('Hello', $mail['attachments'][0]['content']);
    }

    public function test_inbox_stores_attachments_and_creates_draft_for_known_order(): void
    {
        Queue::fake();
        Notification::fake();
        $admin = $this->createTenantUser(Role::Admin, $this->buyer->tenant);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier(['email' => 'livrari@furnizor.ro']);
        $order = $this->makeOrder($site, $supplier, [[$this->makeProduct('1', 'Ciment', 'sac'), 10]], $this->buyer);

        $this->app->instance(MailboxReader::class, new FakeMailbox([
            new IncomingMessage('m1@x', 'livrari@furnizor.ro', 'Furnizor', 'Aviz '.$order->number, '', now(), [
                ['name' => 'aviz.jpg', 'content' => str_repeat('x', 5000), 'mime' => 'image/jpeg'],
                ['name' => 'confirmare.xlsx', 'content' => 'excel', 'mime' => null],
                ['name' => 'logo.png', 'content' => 'mic', 'mime' => 'image/png'],
                ['name' => 'comanda-'.$order->number.'.pdf', 'content' => str_repeat('p', 5000), 'mime' => 'application/pdf'],
                ['name' => 'setari.mobileconfig', 'content' => str_repeat('m', 5000), 'mime' => null],
            ]),
        ]));

        config(['sitesupply.ocr.claude.key' => '']);   // fără citire AI: Excel-ul rămâne pentru import manual
        $stats = app(ProcessInbox::class)->handle();

        $this->assertSame(['messages' => 1, 'files' => 2, 'automatic' => 1, 'replies' => 0], $stats);
        $aviz = InboxItem::where('kind', 'aviz')->sole();
        $this->assertSame('procesat', $aviz->status);
        $this->assertSame($site->id, $aviz->site_id);
        $this->assertSame(1, DeliveryDraft::where('site_id', $site->id)->count());

        $excel = InboxItem::where('kind', 'excel')->sole();
        $this->assertSame('nou', $excel->status);
        $this->assertSame($order->id, $excel->order_id);
        $this->assertSame($supplier->id, $excel->supplier_id);
        Notification::assertSentTo($admin, PlanningAlert::class);

        // emailurile automate (ex. cPanel) nu aduc nimic
        $this->app->instance(MailboxReader::class, new FakeMailbox([
            new IncomingMessage('cp@x', 'cpanel@santiersmart.ro', 'cPanel', 'Client configuration settings', '', now(), [
                ['name' => 'cpanel-logo-tiny.png', 'content' => str_repeat('x', 9000), 'mime' => 'image/png'],
            ]),
        ]));
        app(ProcessInbox::class)->handle();
        $this->assertSame(2, InboxItem::count());

        // același email a doua oară nu dublează
        $this->app->instance(MailboxReader::class, new FakeMailbox([
            new IncomingMessage('m1@x', 'livrari@furnizor.ro', 'Furnizor', 'Aviz', '', now(), [['name' => 'confirmare.xlsx', 'content' => 'excel', 'mime' => null]]),
        ]));
        app(ProcessInbox::class)->handle();
        $this->assertSame(2, InboxItem::count());

        // pagina Inbox: confirmarea se deschide în importul de confirmare
        $this->get(route('inbox.index'))->assertOk()->assertSee('confirmare.xlsx');
        Livewire::test(InboxPage::class)
            ->call('importConfirmation', $excel->id)
            ->assertRedirect(route('orders.confirmation-import', ['order' => $order->id, 'inbox' => $excel->id]));
        Livewire::test(InboxPage::class)->call('setStatus', $excel->id, 'ignorat');
        $this->assertSame('ignorat', $excel->fresh()->status);
    }

    // ------------------------------------------------------------------ Conversii & prețuri

    public function test_unit_converter_uses_general_and_product_conversions(): void
    {
        $converter = new UnitConverter;
        $this->assertSame(2500.0, $converter->convert(2.5, 't', 'kg'));
        $this->assertSame(0.5, $converter->convert(500, 'kg', 't'));
        $this->assertNull($converter->convert(1, 'palet', 'sac'));

        $ciment = $this->makeProduct('1', 'Ciment 40 kg', 'sac');
        UnitConversion::create(['product_id' => $ciment->id, 'from_unit' => 'palet', 'to_unit' => 'sac', 'factor' => 40]);
        UnitConversion::create(['product_id' => $ciment->id, 'from_unit' => 'sac', 'to_unit' => 'kg', 'factor' => 40]);

        $converter = new UnitConverter;
        $this->assertSame(80.0, $converter->convert(2, 'palet', 'sac', $ciment->id));
        $this->assertSame(2.0, $converter->convert(80, 'sac', 'palet', $ciment->id));
        $this->assertSame(1600.0, $converter->convert(1, 'palet', 'kg', $ciment->id));
    }

    public function test_last_price_paid_prefers_same_supplier(): void
    {
        $ciment = $this->makeProduct('1', 'Ciment', 'sac');
        $ciment->update(['reference_price' => 20]);
        $a = $this->makeSupplier(['name' => 'A']);
        $b = $this->makeSupplier(['name' => 'B']);
        $prices = new PriceHistory;

        $this->assertSame(20.0, $prices->lastPrice($ciment->id, $a->id));

        $this->makeOrder($this->makeSite(), $a, [[$ciment, 10, 31.5]], $this->buyer);
        $this->makeOrder($this->makeSite(), $b, [[$ciment, 10, 29]], $this->buyer);

        $this->assertSame(31.5, $prices->lastPrice($ciment->id, $a->id));
        $this->assertSame(29.0, $prices->lastPrice($ciment->id, $b->id));
        $this->assertSame('31.5', PriceHistory::format(31.5));
    }

    // ------------------------------------------------------------------ Push

    /** Cheie EC de „browser”; pe unele instalări Windows OpenSSL nu poate genera chei → testul se sare. */
    private function browserKey(): \OpenSSLAsymmetricKey
    {
        $key = @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
            $key = is_file($cnf) ? @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => $cnf]) : false;
        }
        if ($key === false) {
            $this->markTestSkipped('OpenSSL nu poate genera chei EC pe acest calculator (pe server merge).');
        }

        return $key;
    }

    public function test_web_push_payload_can_be_decrypted_by_the_browser(): void
    {
        $ua = $this->browserKey();
        $ec = openssl_pkey_get_details($ua)['ec'];
        $uaPublic = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $auth = random_bytes(16);

        $body = (new WebPush)->encrypt('{"title":"Test ș"}', $uaPublic, $auth);

        $salt = substr($body, 0, 16);
        $asPublic = substr($body, 21, ord($body[20]));
        $cipher = substr($body, 21 + ord($body[20]));
        $shared = openssl_pkey_derive(WebPush::publicKeyPem($asPublic), $ua, 32);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$asPublic, $auth);
        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm',
            hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA,
            hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), substr($cipher, -16));

        $this->assertSame("{\"title\":\"Test ș\"}\x02", $plain);
    }

    public function test_alerts_are_pushed_to_subscribed_phones_and_expired_subscriptions_removed(): void
    {
        $ua = $this->browserKey();
        $keys = WebPush::generateKeys();
        config(['sitesupply.push.public_key' => $keys['public'], 'sitesupply.push.private_key' => $keys['private']]);

        $ec = openssl_pkey_get_details($ua)['ec'];
        $p256dh = WebPush::b64("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));

        $this->postJson(route('push.subscribe'), ['endpoint' => 'https://push.example.com/abc', 'keys' => ['p256dh' => $p256dh, 'auth' => WebPush::b64(random_bytes(16))]])->assertOk();
        $this->postJson(route('push.subscribe'), ['endpoint' => 'https://push.example.com/old', 'keys' => ['p256dh' => $p256dh, 'auth' => WebPush::b64(random_bytes(16))]])->assertOk();
        $this->assertSame(2, PushSubscription::count());

        Http::fake(['push.example.com/abc' => Http::response('', 201), 'push.example.com/old' => Http::response('', 410)]);

        $this->buyer->notify(new PlanningAlert(['key' => 'k', 'type' => 'x', 'title' => 'Livrare azi', 'body' => 'Ciment', 'url' => '/', 'color' => 'green']));

        Http::assertSent(fn ($r) => $r->url() === 'https://push.example.com/abc' && $r->hasHeader('Content-Encoding', 'aes128gcm') && str_starts_with($r->header('Authorization')[0], 'vapid t='));
        $this->assertSame(['https://push.example.com/abc'], PushSubscription::pluck('endpoint')->all());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->buyer->id]);
    }

    // ------------------------------------------------------------------ Backup

    public function test_backup_prunes_old_copies_and_lists_them(): void
    {
        $backup = new DatabaseBackup;
        @mkdir($backup->directory(), 0750, true);
        $old = $backup->directory().'/baza-2000-01-01_000000.sql.gz';
        $new = $backup->directory().'/baza-test-recent.sql.gz';
        file_put_contents($old, 'x');
        file_put_contents($new, 'y');
        touch($old, now()->subDays(40)->getTimestamp());

        $this->assertSame(1, $backup->prune(30));
        $this->assertFileDoesNotExist($old);
        $this->assertContains('baza-test-recent.sql.gz', array_column($backup->list(), 'name'));
        @unlink($new);

        $this->artisan('sitesupply:backup --lista')->assertSuccessful();
    }
}

/** Căsuță de email falsă pentru teste. */
class FakeMailbox implements MailboxReader
{
    /** @param array<int, IncomingMessage> $messages */
    public function __construct(private array $messages) {}

    public function unread(int $limit = 50): iterable
    {
        return $this->messages;
    }

    public function markSeen(IncomingMessage $message): void {}
}
