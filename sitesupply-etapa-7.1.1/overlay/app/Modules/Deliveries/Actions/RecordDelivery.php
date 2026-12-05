<?php

namespace App\Modules\Deliveries\Actions;

use App\Models\User;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Înregistrează o recepție (aviz) și actualizează statusul comenzilor afectate.
 */
class RecordDelivery
{
    /**
     * @param  array{site_id: int, supplier_id: int, number: string, delivery_date: string, notes?: ?string}  $header
     * @param  array<int|string, mixed>  $quantities  [order_line_id => cantitate]
     * @param  array{path: string, name: ?string}|null  $storedAttachment  fișier deja salvat (ex. poza din ciorna OCR)
     */
    public function handle(array $header, array $quantities, User $user, ?UploadedFile $attachment = null, ?array $storedAttachment = null): DeliveryNote
    {
        $quantities = collect($quantities)
            ->map(fn ($q) => round((float) $q, 3))
            ->filter(fn ($q) => $q > 0);

        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages(['quantities' => 'Completează cantitatea primită pe cel puțin o linie.']);
        }

        $lines = OrderLine::query()
            ->with('order')
            ->whereIn('id', $quantities->keys()->map(fn ($k) => (int) $k))
            ->get()
            ->keyBy('id');

        foreach ($quantities->keys() as $lineId) {
            /** @var OrderLine|null $line */
            $line = $lines->get((int) $lineId);

            if (! $line
                || (int) $line->order->site_id !== (int) $header['site_id']
                || (int) $line->order->supplier_id !== (int) $header['supplier_id']
                || ! $line->order->status->acceptsDeliveries()) {
                throw ValidationException::withMessages(['quantities' => 'Una dintre linii nu aparține unei comenzi deschise pentru acest șantier și furnizor.']);
            }
        }

        return DB::transaction(function () use ($header, $quantities, $user, $attachment, $storedAttachment, $lines) {
            $note = DeliveryNote::create([
                'site_id' => $header['site_id'],
                'supplier_id' => $header['supplier_id'],
                'number' => trim($header['number']),
                'delivery_date' => $header['delivery_date'],
                'notes' => $header['notes'] ?? null,
                'received_by' => $user->id,
            ]);

            if ($attachment) {
                $extension = strtolower($attachment->getClientOriginalExtension() ?: 'jpg');
                $path = $attachment->storeAs(
                    'deliveries/'.$note->tenant_id.'/'.now()->format('Y/m'),
                    $note->id.'-'.Str::random(8).'.'.$extension,
                    'local'
                );

                $note->update(['attachment_path' => $path, 'attachment_name' => $attachment->getClientOriginalName()]);
            } elseif ($storedAttachment) {
                $note->update(['attachment_path' => $storedAttachment['path'], 'attachment_name' => $storedAttachment['name'] ?? null]);
            }

            foreach ($quantities as $lineId => $quantity) {
                $note->lines()->create(['order_line_id' => (int) $lineId, 'quantity' => $quantity]);
            }

            $lines->pluck('order')->unique('id')->each(fn (Order $order) => $order->recalculateStatus());

            return $note;
        });
    }

    /**
     * Șterge o recepție greșită și recalculează comenzile.
     */
    public function delete(DeliveryNote $note): void
    {
        DB::transaction(function () use ($note) {
            $orderIds = OrderLine::query()
                ->whereIn('id', $note->lines()->select('order_line_id'))
                ->distinct()
                ->pluck('order_id');

            $note->delete();   // liniile se șterg în cascadă

            Order::query()->whereIn('id', $orderIds)->get()
                ->each(fn (Order $order) => $order->recalculateStatus());
        });
    }
}
