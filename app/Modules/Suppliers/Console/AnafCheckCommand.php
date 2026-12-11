<?php

namespace App\Modules\Suppliers\Console;

use App\Models\User;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Anaf\AnafClient;
use App\Shared\Anaf\AnafUnavailable;
use App\Shared\Anaf\SupplierStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Verifică la ANAF toți furnizorii cu CUI (inactiv, radiat, plătitor de TVA) și salvează rezultatul pe furnizor.
 * Dacă un furnizor DEVINE inactiv sau radiat, administratorii firmei primesc un email.
 */
class AnafCheckCommand extends Command
{
    protected $signature = 'sitesupply:anaf-verifica {--firma= : Doar firma cu acest ID}';

    protected $description = 'Verifică furnizorii la ANAF (inactiv / radiat / plătitor TVA)';

    public function handle(AnafClient $anaf): int
    {
        if (! AnafClient::enabled()) {
            $this->info('Verificarea ANAF e oprită (SITESUPPLY_ANAF=false).');

            return self::SUCCESS;
        }

        $suppliers = Supplier::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('cui')->where('cui', '!=', '')
            ->when($this->option('firma'), fn ($q, $id) => $q->where('tenant_id', (int) $id))
            ->get()
            ->filter(fn (Supplier $s) => AnafClient::normalizeCui($s->cui) !== null);

        if ($suppliers->isEmpty()) {
            $this->info('Niciun furnizor cu CUI de verificat.');

            return self::SUCCESS;
        }

        try {
            $found = $anaf->lookupMany($suppliers->pluck('cui')->all());
        } catch (AnafUnavailable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $newProblems = [];
        foreach ($suppliers as $supplier) {
            $before = SupplierStatus::warning($supplier);
            SupplierStatus::store($supplier, $found[AnafClient::normalizeCui($supplier->cui)] ?? null);
            $after = SupplierStatus::warning($supplier);
            if ($after && $after['level'] === 'red' && ($before['short'] ?? null) !== $after['short']) {
                $newProblems[$supplier->tenant_id][] = $supplier->name.' (CUI '.$supplier->cui.'): '.$after['short'];
            }
        }

        foreach ($newProblems as $tenantId => $lines) {
            $emails = User::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_active', true)
                ->where('role', Role::Admin->value)->pluck('email')->all();
            if ($emails === []) {
                continue;
            }
            try {
                Mail::raw("Bună ziua,\n\nLa verificarea de azi la ANAF, următorii furnizori au o problemă nouă:\n\n- ".implode("\n- ", $lines)
                    ."\n\nUn furnizor inactiv fiscal poate face TVA-ul de pe facturi nedeductibil. Verifică cu contabilul înainte de comenzi noi.\n\n"
                    .route('suppliers.index')."\n\n".config('app.name'), fn ($m) => $m->to($emails)->subject('Furnizori cu probleme la ANAF'));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $warnings = $suppliers->filter(fn ($s) => SupplierStatus::warning($s))->count();
        $this->info("Verificați: {$suppliers->count()} · găsiți la ANAF: ".count($found)." · cu avertismente: {$warnings} · probleme noi anunțate: ".collect($newProblems)->flatten()->count());

        return self::SUCCESS;
    }
}
