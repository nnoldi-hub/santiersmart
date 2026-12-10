<?php

namespace App\Modules\Billing\Console;

use App\Models\User;
use App\Modules\Billing\Mail\LaunchEndingNotice;
use App\Modules\Billing\Support\Billing;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Platform\Platform;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Programul de lansare: anunță pe email administratorii fiecărei firme înscrise
 * cu N zile înainte de finalul perioadei gratuite (o singură dată), plus un rezumat pentru tine.
 */
class LaunchNoticeCommand extends Command
{
    protected $signature = 'sitesupply:anunt-lansare {--zile=30 : Cu câte zile înainte de final se trimite anunțul} {--simulare : Doar arată cui s-ar trimite}';

    protected $description = 'Anunță firmele din programul de lansare că perioada gratuită se apropie de final';

    public function handle(): int
    {
        if (! config('sitesupply.saas.signup') || ! Billing::launch()) {
            $this->info('Programul de lansare nu e pornit – nimic de trimis.');

            return self::SUCCESS;
        }

        $limit = now()->addDays(max(1, (int) $this->option('zile')))->endOfDay();
        $sent = [];

        Tenant::query()->where('is_active', true)->whereNotNull('trial_ends_at')->where('trial_ends_at', '<=', $limit)
            ->orderBy('trial_ends_at')->get()
            ->each(function (Tenant $tenant) use (&$sent) {
                if (! Billing::managed($tenant) || Billing::status($tenant) !== 'proba' || $tenant->setting('billing.launch_notice_at')) {
                    return;
                }
                $emails = User::query()->withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)->where('is_active', true)->where('role', Role::Admin->value)
                    ->pluck('email')->all();
                if ($emails === []) {
                    return;
                }
                $until = $tenant->trial_ends_at->format('d.m.Y');
                $line = "{$tenant->name} (#{$tenant->id}) – final {$until} → ".implode(', ', $emails);
                if ($this->option('simulare')) {
                    $this->line('[simulare] '.$line);

                    return;
                }
                try {
                    Mail::to($emails)->send(new LaunchEndingNotice($tenant->name, $until));
                    $tenant->putSetting('billing.launch_notice_at', now()->toDateTimeString());
                    $sent[] = $line;
                    $this->line('Trimis: '.$line);
                } catch (\Throwable $e) {
                    report($e);
                    $this->error('Nu s-a putut trimite: '.$line);
                }
            });

        if ($sent !== [] && ($admins = Platform::admins())) {
            try {
                $count = count($sent);
                Mail::raw("Am anunțat finalul perioadei gratuite la:\n\n".implode("\n", $sent)."\n\nPrelungești din ".route('platform.index'), function ($m) use ($admins, $count) {
                    $m->to($admins)->subject('Program de lansare: '.$count.' '.($count === 1 ? 'anunț trimis' : 'anunțuri trimise'));
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info('Anunțuri trimise: '.count($sent));

        return self::SUCCESS;
    }
}
