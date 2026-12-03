<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Planning\Notifications\DailyDigest;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Collection;

/**
 * Verificarea zilnică (dimineața): pentru fiecare utilizator, ce cere atenție în aprovizionare.
 *  - atenționări în aplicație (o singură dată pentru fiecare situație)
 *  - un email de rezumat cu tot ce e activ azi (dacă utilizatorul nu l-a oprit)
 */
class SendDailyAlerts
{
    public function __construct(
        private readonly PlanningService $planning,
        private readonly CurrentTenant $current,
    ) {}

    /**
     * @return array{users: int, notifications: int, emails: int}
     */
    public function handle(?Tenant $onlyTenant = null, bool $sendEmails = true): array
    {
        $stats = ['users' => 0, 'notifications' => 0, 'emails' => 0];

        $tenants = $onlyTenant ? collect([$onlyTenant]) : Tenant::query()->where('is_active', true)->get();

        foreach ($tenants as $tenant) {
            $this->current->runAs($tenant, function () use ($tenant, $sendEmails, &$stats) {
                $users = User::query()->where('is_active', true)
                    ->whereIn('role', [Role::Admin->value, Role::Procurement->value, Role::SiteManager->value])
                    ->get();

                foreach ($users as $user) {
                    $alerts = $this->alertsFor($user);
                    $stats['users']++;

                    // în aplicație: doar atenționările noi (cheie nevăzută până acum)
                    $known = $user->notifications()->where('type', PlanningAlert::class)
                        ->where('created_at', '>=', now()->subDays(60))->get()
                        ->pluck('data.key')->filter()->flip();

                    foreach ($alerts->flatten(1) as $alert) {
                        if (! $known->has($alert['key'])) {
                            $user->notify(new PlanningAlert($alert));
                            $stats['notifications']++;
                        }
                    }

                    if ($sendEmails && $user->notify_email && $alerts->flatten(1)->isNotEmpty()) {
                        try {
                            $user->notify(new DailyDigest($alerts->map(fn ($c) => $c->values()->all())->all(), $tenant->name));
                            $stats['emails']++;
                        } catch (\Throwable $e) {
                            report($e);   // serverul de email indisponibil nu oprește atenționările din aplicație
                        }
                    }
                }
            });
        }

        return $stats;
    }

    /**
     * Atenționările active azi pentru un utilizator, pe secțiuni.
     *
     * @return Collection<string, Collection<int, array<string, string>>>
     */
    public function alertsFor(User $user): Collection
    {
        $today = today();
        $warningDays = (int) config('sitesupply.planning.order_warning_days', 2);

        // evenimentele se calculează cu permisiunile și șantierele acestui utilizator
        $events = $this->planning->events($user, $today->copy()->subDays(120), $today->copy()->addDays(max($warningDays, 1)));

        $isBuyer = $user->can('manage-orders');
        $alert = fn (array $e, string $title) => [
            'key' => $e['key'].'|'.$title,
            'type' => $e['type'],
            'title' => $title.': '.preg_replace('/^(Comandă|Livrare|Întârziat|Necesar): /u', '', $e['title']),
            'body' => $e['subtitle'].' · '.$e['date']->format('d.m.Y'),
            'url' => $e['url'],
            'color' => $e['color'],
        ];

        return collect([
            'De comandat' => $isBuyer
                ? $events->where('type', 'comanda')->filter(fn ($e) => $e['date']->lte($today->copy()->addDays($warningDays)))
                    ->map(fn ($e) => $alert($e, $e['overdue'] ? 'Comandă întârziată' : 'De comandat până pe '.$e['date']->format('d.m')))
                : collect(),
            'Livrări întârziate' => $events->where('type', 'livrare')->where('overdue', true)
                ->map(fn ($e) => $alert($e, 'Livrare întârziată')),
            'Livrări azi și mâine' => $events->where('type', 'livrare')->where('overdue', false)
                ->filter(fn ($e) => $e['date']->lte($today->copy()->addDay()))
                ->map(fn ($e) => $alert($e, $e['date']->isToday() ? 'Livrare azi' : 'Livrare mâine')),
            'Mementouri' => $events->where('type', 'memento')->filter(fn ($e) => $e['date']->lte($today))
                ->map(fn ($e) => $alert($e, $e['overdue'] ? 'Memento depășit' : 'Memento azi')),
        ])->map(fn (Collection $c) => $c->values());
    }
}
