<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Mail\OrderToSupplier;
use App\Modules\Orders\Models\Order;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Mail;

/**
 * Comenzile trimise care nu au primit confirmare de la furnizor după N zile:
 * atenționare la clopoțel pentru aprovizionare și, dacă firma a ales, email automat de reamintire către furnizor.
 * Setări (per firmă): reminders.after_days (2), reminders.max (2), reminders.email_supplier (nu).
 */
class ConfirmationReminders
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly ExportOrder $export,
    ) {}

    /** @return array{orders: int, emails: int} */
    public function handle(): array
    {
        $stats = ['orders' => 0, 'emails' => 0];

        foreach (Tenant::query()->where('is_active', true)->get() as $tenant) {
            $this->current->runAs($tenant, function () use ($tenant, &$stats) {
                $days = max(1, (int) $tenant->setting('reminders.after_days', 2));
                $max = max(1, (int) $tenant->setting('reminders.max', 2));
                $emailSupplier = (bool) $tenant->setting('reminders.email_supplier', false);

                $orders = Order::query()
                    ->with(['supplier', 'site'])
                    ->whereIn('status', [OrderStatus::Sent->value, OrderStatus::Partial->value])
                    ->where('sent_at', '<=', now()->subDays($days))
                    ->where('confirmation_reminders', '<', $max)
                    ->where(fn ($q) => $q->whereNull('confirmation_reminded_at')->orWhere('confirmation_reminded_at', '<=', now()->subDays($days)))
                    ->whereHas('lines', fn ($q) => $q->where('confirmation_status', ConfirmationStatus::Pending->value))
                    ->whereDoesntHave('lines', fn ($q) => $q->where('confirmation_status', '!=', ConfirmationStatus::Pending->value))
                    ->get();

                foreach ($orders as $order) {
                    $stats['orders']++;
                    $mailed = false;

                    if ($emailSupplier && $order->supplier?->email) {
                        try {
                            Mail::to($order->supplier->email)->send(new OrderToSupplier(
                                subjectLine: 'Reamintire: confirmare comanda '.$order->number.' – '.$tenant->name,
                                body: "Bună ziua,\n\nVă rugăm să ne confirmați comanda {$order->number} din ".$order->sent_at?->format('d.m.Y')
                                    ." (șantier {$order->site?->name}): disponibilitatea și termenul de livrare pentru fiecare poziție.\n"
                                    ."Comanda e atașată din nou.\n\nMulțumim,\n{$tenant->name}",
                                pdf: $this->export->pdfContent($order),
                                pdfName: 'comanda-'.$order->number.'.pdf',
                                replyToEmail: config('sitesupply.inbox.address') ?: null,
                                excel: app(\App\Shared\SupplierSheet\SupplierSheet::class)->forOrder($order),
                                excelName: 'confirmare-'.$order->number.'.xlsx',
                            ));
                            $mailed = true;
                            $stats['emails']++;
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }

                    $order->forceFill([
                        'confirmation_reminded_at' => now(),
                        'confirmation_reminders' => $order->confirmation_reminders + 1,
                    ])->save();

                    // responsabilii de aprovizionare ai șantierului (și înlocuitorii lor); fără responsabil → administratorii
                    foreach (\App\Modules\Sites\Models\Delegation::recipientsForSite($order->site_id) as $buyer) {
                        $buyer->notify(new PlanningAlert([
                            'key' => 'confirmare|'.$order->id.'|'.$order->confirmation_reminders,
                            'type' => 'confirmare',
                            'title' => 'Neconfirmată: comanda '.$order->number,
                            'body' => ($order->supplier?->name ?? '').' · trimisă '.$order->sent_at?->format('d.m').($mailed ? ' · reamintire trimisă furnizorului' : ' · sună furnizorul'),
                            'url' => route('orders.show', $order->id),
                            'color' => 'amber',
                        ]));
                    }
                }
            });
        }

        return $stats;
    }
}
