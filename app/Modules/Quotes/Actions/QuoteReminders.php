<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Modules\Sites\Models\Delegation;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Support\Features;
use App\Shared\Tenancy\CurrentTenant;

/**
 * Zilnic (cu atenționările de dimineață), la firmele cu modulul „oferte” pornit:
 *  - furnizorii care n-au răspuns primesc o singură reamintire pe email: cu o zi înainte de termen
 *    (sau după 3 zile, dacă cererea n-are termen);
 *  - după termen, responsabilii șantierului sunt anunțați o dată: câți au răspuns, ca să compare.
 */
class QuoteReminders
{
    public function __construct(private readonly CurrentTenant $current, private readonly SendInvitation $send) {}

    /** @return array{emails: int, deadlines: int} */
    public function handle(): array
    {
        $stats = ['emails' => 0, 'deadlines' => 0];

        foreach (Tenant::query()->where('is_active', true)->get() as $tenant) {
            $this->current->runAs($tenant, function () use (&$stats) {
                if (! Features::enabled('oferte')) {
                    return;
                }

                $requests = QuoteRequest::query()->where('status', 'trimisa')
                    ->with(['invitations.supplier', 'site:id,name', 'lines.product'])->get();

                foreach ($requests as $request) {
                    $due = $request->respond_by
                        ? today()->gte($request->respond_by->copy()->subDay())
                        : $request->sent_at?->lte(now()->subDays(3));

                    if ($due && (! $request->respond_by || today()->lte($request->respond_by))) {
                        foreach ($request->invitations as $inv) {
                            $inv->setRelation('request', $request);
                            if (in_array($inv->status, ['trimisa', 'vazuta'], true) && $inv->email && $inv->reminded_at === null
                                && $this->send->handle($inv, reminder: true)) {
                                $inv->forceFill(['reminded_at' => now()])->save();
                                $stats['emails']++;
                            }
                        }
                    }

                    if ($request->respond_by && today()->gt($request->respond_by) && $request->deadline_notified_at === null) {
                        $answered = $request->invitations->where('status', 'raspuns')->count();
                        foreach (Delegation::recipientsForSite($request->site_id) as $user) {
                            $user->notify(new PlanningAlert([
                                'key' => 'oferta-termen|'.$request->id,
                                'type' => 'oferta',
                                'title' => 'Termen trecut: cererea '.$request->number,
                                'body' => $answered.' din '.$request->invitations->count().' furnizori au răspuns – compară și acceptă',
                                'url' => route('quotes.show', $request->id),
                                'color' => $answered ? 'green' : 'amber',
                            ]));
                        }
                        $request->forceFill(['deadline_notified_at' => now()])->save();
                        $stats['deadlines']++;
                    }
                }
            });
        }

        return $stats;
    }
}
