<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Mail\OrderToSupplier;
use App\Modules\Orders\Models\Order;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Trimite comanda furnizorului pe email, cu PDF-ul atașat, și o marchează trimisă.
 * Răspunsurile furnizorului ajung la cel care a trimis (Reply-To) – sau, dacă e configurat, la inboxul aplicației.
 */
class SendOrderToSupplier
{
    public function __construct(private readonly ExportOrder $export) {}

    /** Textul implicit al emailului. */
    public function defaultMessage(Order $order, User $user): string
    {
        $order->loadMissing(['site', 'lines']);
        $tenant = Tenant::find($order->tenant_id);
        $needed = $order->lines->pluck('needed_by')->filter()->min();

        $test = $order->supplier?->setting('test')
            ? "Aceasta este o comandă de test.\nRăspunde la acest email (de exemplu: „Confirmăm livrarea joi la ora 10”) sau completează fișa Excel atașată și trimite-o înapoi, ca să vezi cum se actualizează singură comanda în ".config('app.name').".\n\n"
            : '';

        return $test."Bună ziua,\n\n"
            ."Vă transmitem atașat comanda {$order->number} pentru șantierul {$order->site?->name}"
            .($order->site?->address ? " ({$order->site->address})" : '').".\n"
            .($needed ? 'Materialele sunt necesare până la '.$needed->format('d.m.Y').".\n" : '')
            ."\nVă rugăm să ne confirmați disponibilitatea și termenul de livrare pentru fiecare poziție"
            .' (răspuns la acest email, păstrând numărul comenzii în subiect).'
            ."\nPentru multe poziții e mai simplu să completați fișa Excel atașată (cantitate, preț, termen) și s-o trimiteți înapoi ca răspuns."
            ."\n\nMulțumim,\n{$user->name}\n".($tenant?->name ?? '').($user->phone ? "\nTel. {$user->phone}" : '');
    }

    /**
     * @param  array<int, string>  $to
     * @param  array<int, string>  $cc
     */
    public function handle(Order $order, array $to, array $cc, string $subject, string $message, User $user, bool $withSheet = true): void
    {
        $to = array_values(array_filter(array_map('trim', $to)));
        if ($to === []) {
            throw new RuntimeException('Completează adresa de email a furnizorului.');
        }

        $mail = new OrderToSupplier(
            subjectLine: $subject,
            body: $message,
            pdf: $this->export->pdfContent($order),
            pdfName: 'comanda-'.$order->number.'.pdf',
            replyToEmail: config('sitesupply.inbox.address') ?: $user->email,
            replyToName: config('sitesupply.inbox.address') ? config('app.name') : $user->name,
            excel: $withSheet ? app(\App\Shared\SupplierSheet\SupplierSheet::class)->forOrder($order) : null,
            excelName: 'confirmare-'.$order->number.'.xlsx',
        );

        try {
            Mail::to($to)->cc(array_values(array_filter(array_map('trim', $cc))))->send($mail);
        } catch (\Throwable $e) {
            report($e);
            throw new RuntimeException('Emailul nu a putut fi trimis: '.$e->getMessage());
        }

        $order->forceFill(['emailed_at' => now(), 'emailed_to' => implode(', ', $to)]);
        if ($order->status === OrderStatus::Draft) {
            $order->forceFill(['status' => OrderStatus::Sent, 'sent_at' => now()]);
        }
        $order->save();
        $order->recalculateStatus();

        // adresa furnizorului se ține minte
        if ($order->supplier && ! $order->supplier->email) {
            $order->supplier->update(['email' => $to[0]]);
        }
    }
}
