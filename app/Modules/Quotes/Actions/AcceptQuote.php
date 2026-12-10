<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Quotes\Mail\QuoteOutcomeMail;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * „Acceptă”: câte o comandă (ciornă) pe fiecare furnizor câștigător, prin SaveOrder (codul existent),
 * cu prețurile din ofertă. Liniile fără câștigător nu se comandă.
 */
class AcceptQuote
{
    public function __construct(private readonly SaveOrder $saveOrder) {}

    /**
     * @param  array<int|string, int|string|null>  $winners  [line id => invitation id]
     * @return array<int, Order>
     */
    public function handle(QuoteRequest $request, array $winners, User $user, bool $notifyOthers = false): array
    {
        if (! $request->isOpen()) {
            throw ValidationException::withMessages(['winners' => 'Cererea nu mai e deschisă.']);
        }
        $request->load(['lines.product:id,name', 'invitations.responses', 'invitations.supplier']);
        $invitations = $request->invitations->keyBy('id');

        $groups = [];
        foreach ($request->lines as $line) {
            $invId = (int) ($winners[$line->id] ?? 0);
            if (! $invId) {
                continue;
            }
            $response = $invitations->get($invId)?->responses->firstWhere('quote_request_line_id', $line->id);
            if (! $response || ! $response->available || $response->unit_price === null) {
                throw ValidationException::withMessages(["winners.{$line->id}" => 'Furnizorul ales nu a ofertat linia „'.$line->product?->name.'”.']);
            }
            $groups[$invId][] = [
                'product_id' => $line->product_id,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit->value,
                'unit_price' => (float) $response->unit_price,
                'needed_by' => $line->needed_by?->toDateString(),
                'notes' => $response->notes,
            ];
        }

        if ($groups === []) {
            throw ValidationException::withMessages(['winners' => 'Alege câștigătorul măcar pe o linie.']);
        }

        $orders = DB::transaction(function () use ($request, $groups, $invitations, $user, $winners) {
            $orders = [];
            foreach ($groups as $invId => $lines) {
                $inv = $invitations->get($invId);
                $order = $this->saveOrder->handle(null, [
                    'site_id' => $request->site_id,
                    'supplier_id' => $inv->supplier_id,
                    'order_date' => today()->toDateString(),
                    'supplier_reference' => 'Ofertă '.$request->number,
                    'notes' => 'Din cererea de ofertă '.$request->number.($inv->transport_cost ? ' · transport '.number_format((float) $inv->transport_cost, 2, ',', '.').' lei' : ''),
                    'source' => 'oferta',
                ], $lines, $user);
                $order->forceFill(['quote_request_id' => $request->id])->save();
                $inv->update(['order_id' => $order->id]);
                $orders[] = $order;
            }

            foreach ($request->lines as $line) {
                $line->update(['winner_invitation_id' => ((int) ($winners[$line->id] ?? 0)) ?: null]);
            }
            $request->update(['status' => 'acceptata', 'accepted_at' => now()]);

            return $orders;
        });

        if ($notifyOthers) {
            $company = (string) app(CurrentTenant::class)->get()?->name;
            foreach ($request->invitations as $inv) {
                if (! isset($groups[$inv->id]) && $inv->status === 'raspuns' && $inv->email) {
                    try {
                        Mail::to($inv->email)->send(new QuoteOutcomeMail(
                            'Cererea de ofertă '.$request->number.' – '.$company,
                            "Bună ziua,\n\nVă mulțumim pentru oferta trimisă la cererea {$request->number}. De data aceasta am ales alt furnizor.\nSperăm să colaborăm la următoarele cereri.\n\nCu respect,\n{$company}",
                        ));
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            }
        }

        return $orders;
    }
}
