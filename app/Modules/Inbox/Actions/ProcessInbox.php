<?php

namespace App\Modules\Inbox\Actions;

use App\Models\User;
use App\Modules\Deliveries\Jobs\ProcessDeliveryDraft;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Inbox\Models\InboxItem;
use App\Modules\Invoices\Actions\UploadInvoiceFiles;
use App\Modules\Orders\Models\Order;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Preia emailurile necitite din inbox și le transformă în documente în aplicație:
 *  - XML / ZIP de factură → importate direct la Facturi
 *  - poză / PDF de aviz → ciornă de recepție (dacă se știe șantierul din numărul comenzii din subiect)
 *  - Excel → așteaptă alegerea (confirmare la comanda X / comandă nouă) în pagina „Inbox”
 */
class ProcessInbox
{
    public function __construct(
        private readonly MailboxReader $reader,
        private readonly CurrentTenant $current,
    ) {}

    /** @return array{messages: int, files: int, automatic: int} */
    public function handle(): array
    {
        $stats = ['messages' => 0, 'files' => 0, 'automatic' => 0];
        $tenantId = config('sitesupply.inbox.tenant_id');
        $tenant = $tenantId ? Tenant::find($tenantId) : Tenant::query()->where('is_active', true)->orderBy('id')->first();

        if (! $tenant) {
            return $stats;
        }

        $this->current->runAs($tenant, function () use (&$stats) {
            $owner = User::query()->where('role', Role::Admin->value)->where('is_active', true)->orderBy('id')->first()
                ?? User::query()->where('is_active', true)->orderBy('id')->first();

            foreach ($this->reader->unread() as $message) {
                $stats['messages']++;
                $created = $this->store($message);
                $stats['files'] += count($created);

                foreach ($created as $item) {
                    if ($owner && $this->autoProcess($item, $owner)) {
                        $stats['automatic']++;
                    }
                }

                $this->reader->markSeen($message);

                if ($created !== []) {
                    $this->notify($message, $created);
                }
            }
        });

        return $stats;
    }

    /** @return array<int, InboxItem> */
    private function store(IncomingMessage $message): array
    {
        $supplier = $this->supplierFor($message->fromEmail);
        $order = $this->orderFor($message->subject.' '.$message->text);
        $items = [];

        foreach ($message->attachments as $attachment) {
            $name = trim($attachment['name']) !== '' ? $attachment['name'] : 'atasament';
            // semnăturile e-Factura și imaginile din semnătura emailului nu ne interesează
            // comanda noastră atașată înapoi în răspuns (comanda-CMD-….pdf) nu e un document nou
            if (preg_match('/^(semnatura|signature|comanda-CMD-)/i', $name) || (strlen($attachment['content']) < 3000 && preg_match('/\.(png|gif|jpg)$/i', $name))) {
                continue;
            }

            if (InboxItem::query()->where('message_id', $message->id)->where('filename', $name)->exists()) {
                continue;
            }

            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION) ?: 'bin');
            $path = 'inbox/'.app(CurrentTenant::class)->id().'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extension;
            Storage::disk('local')->put($path, $attachment['content']);

            $items[] = InboxItem::create([
                'message_id' => Str::limit($message->id, 185, ''),
                'from_email' => $message->fromEmail,
                'from_name' => $message->fromName,
                'subject' => Str::limit($message->subject, 250, ''),
                'received_at' => $message->date ?? now(),
                'filename' => Str::limit($name, 250, ''),
                'path' => $path,
                'mime' => $attachment['mime'],
                'kind' => InboxItem::kindFor($name),
                'status' => 'nou',
                'supplier_id' => $supplier?->id ?? $order?->supplier_id,
                'order_id' => $order?->id,
                'site_id' => $order?->site_id,
            ]);
        }

        return $items;
    }

    /** Ce se poate face fără om: facturile și avizele cu șantier cunoscut. */
    public function autoProcess(InboxItem $item, User $owner): bool
    {
        try {
            if ($item->kind === 'factura') {
                $file = new UploadedFile(Storage::disk('local')->path($item->path), $item->filename, null, null, true);
                $results = app(UploadInvoiceFiles::class)->handle([$file], $owner);
                $ok = collect($results)->firstWhere('ok', true);

                $item->update($ok
                    ? ['status' => 'procesat', 'result_url' => route('invoices.show', $ok['invoice_id']), 'note' => $ok['message']]
                    : ['status' => 'eroare', 'note' => Str::limit(collect($results)->pluck('message')->implode(' · ') ?: 'Fișier fără factură', 490)]);

                return (bool) $ok;
            }

            // fișa Excel trimisă de noi, completată de furnizor: confirmare de comandă sau ofertă, preluată exact
            if ($item->kind === 'excel') {
                $sheet = app(\App\Shared\SupplierSheet\SupplierSheet::class)->read(Storage::disk('local')->path($item->path));
                if ($sheet && $sheet['tenant'] === (int) $item->tenant_id) {
                    return $this->importSheet($item, $sheet, $owner);
                }
            }

            if ($item->kind === 'aviz' && $item->site_id) {
                return $this->createDraft($item, $item->site_id, $owner) !== null;
            }
        } catch (\Throwable $e) {
            report($e);
            $item->update(['status' => 'eroare', 'note' => Str::limit($e->getMessage(), 490)]);
        }

        return false;
    }

    /** @param  array<string, mixed>  $sheet */
    private function importSheet(InboxItem $item, array $sheet, User $owner): bool
    {
        if ($sheet['type'] === 'order') {
            $order = \App\Modules\Orders\Models\Order::query()->find($sheet['id']);
            if (! $order) {
                return false;
            }
            $result = app(\App\Modules\Orders\Actions\ImportOrderSheet::class)->handle($order, $sheet, $owner);
            $item->update([
                'status' => 'procesat', 'order_id' => $order->id, 'site_id' => $order->site_id, 'supplier_id' => $order->supplier_id,
                'result_url' => route('orders.show', $order->id),
                'note' => 'Confirmare preluată: '.$result['lines'].' linii'.($result['prices'] ? ', '.$result['prices'].' prețuri' : ''),
            ]);

            return true;
        }

        if ($sheet['type'] === 'quote' && \App\Shared\Support\Features::enabled('oferte')) {
            $invitation = \App\Modules\Quotes\Models\QuoteInvitation::query()->with('request')->find($sheet['id']);
            if (! $invitation) {
                return false;
            }
            $lines = app(\App\Modules\Quotes\Actions\ImportQuoteSheet::class)->handle($invitation, $sheet);
            $item->update([
                'status' => 'procesat', 'supplier_id' => $invitation->supplier_id, 'site_id' => $invitation->request->site_id,
                'result_url' => route('quotes.show', $invitation->quote_request_id),
                'note' => 'Ofertă preluată: '.$lines.' linii cu preț',
            ]);

            return true;
        }

        return false;
    }

    public function createDraft(InboxItem $item, int $siteId, User $user): ?DeliveryDraft
    {
        $extension = strtolower(pathinfo($item->filename, PATHINFO_EXTENSION) ?: 'jpg');
        $path = 'deliveries/'.$item->tenant_id.'/'.now()->format('Y/m').'/aviz-'.Str::uuid().'.'.$extension;
        Storage::disk('local')->copy($item->path, $path);

        $draft = DeliveryDraft::create([
            'site_id' => $siteId,
            'supplier_id' => $item->supplier_id,
            'user_id' => $user->id,
            'status' => DeliveryDraft::QUEUED,
            'file_path' => $path,
            'file_name' => $item->filename,
        ]);

        ProcessDeliveryDraft::dispatch($draft->id);

        $item->update(['status' => 'procesat', 'site_id' => $siteId, 'result_url' => route('deliveries.drafts.show', $draft->id), 'note' => 'Ciornă de recepție creată']);

        return $draft;
    }

    private function supplierFor(?string $email): ?Supplier
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }

        $email = mb_strtolower($email);
        $domain = substr($email, strpos($email, '@') + 1);
        $public = ['gmail.com', 'yahoo.com', 'yahoo.ro', 'outlook.com', 'hotmail.com', 'icloud.com'];

        return Supplier::query()->whereRaw('LOWER(email) = ?', [$email])->first()
            ?? (in_array($domain, $public, true) ? null : Supplier::query()->whereRaw('LOWER(email) LIKE ?', ['%@'.$domain])->first());
    }

    private function orderFor(string $text): ?Order
    {
        if (preg_match('/CMD-\d{4}-\d{3,}/i', $text, $m)) {
            return Order::query()->where('number', strtoupper($m[0]))->first();
        }

        return null;
    }

    /** @param array<int, InboxItem> $items */
    private function notify(IncomingMessage $message, array $items): void
    {
        $pending = collect($items)->where('status', 'nou')->count();
        // recunoscut (comandă / șantier) → responsabilii șantierului + administratorii; altfel toată aprovizionarea
        $siteId = collect($items)->pluck('site_id')->filter()->first()
            ?? \App\Modules\Orders\Models\Order::query()->whereKey(collect($items)->pluck('order_id')->filter()->first())->value('site_id');
        $admins = User::query()->where('is_active', true)->where('role', Role::Admin->value)->get();
        $users = $siteId
            ? \App\Modules\Sites\Models\Delegation::recipientsForSite((int) $siteId)->merge($admins)->unique('id')
            : User::query()->where('is_active', true)->whereIn('role', [Role::Admin->value, Role::Procurement->value])->get();

        foreach ($users as $user) {
            $user->notify(new PlanningAlert([
                'key' => 'inbox|'.$message->id,
                'type' => 'inbox',
                'title' => 'Email nou: '.Str::limit($message->subject ?: '(fără subiect)', 60),
                'body' => ($message->fromName ?: $message->fromEmail).' · '.count($items).' fișiere'.($pending ? ', '.$pending.' de rezolvat' : ', preluate automat'),
                'url' => route('inbox.index'),
                'color' => $pending ? 'amber' : 'green',
            ]));
        }
    }
}
