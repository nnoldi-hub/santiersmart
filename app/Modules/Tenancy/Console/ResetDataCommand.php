<?php

namespace App\Modules\Tenancy\Console;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Golește datele de lucru ale unei firme (după teste), păstrând firma și utilizatorii.
 *
 *   php artisan sitesupply:goleste            → comenzi, recepții, ciorne, facturi, necesar, mementouri, atenționări, jurnal
 *   php artisan sitesupply:goleste --tot      → în plus: șantiere, furnizori, materiale (pornești complet de la zero)
 */
class ResetDataCommand extends Command
{
    protected $signature = 'sitesupply:goleste
                            {--firma= : ID-ul firmei (obligatoriu dacă sunt mai multe)}
                            {--tot : Șterge și șantierele, furnizorii și materialele}
                            {--force : Fără confirmare (pentru scripturi)}';

    protected $description = 'Șterge datele de test ale unei firme (păstrează firma și utilizatorii)';

    /** Ordinea contează: întâi liniile, apoi documentele. */
    private const WORK_TABLES = [
        'supplier_replies' => 'răspunsuri scrise ale furnizorilor',
        'quote_responses' => 'răspunsuri la cereri de ofertă',
        'quote_invitations' => 'furnizori invitați la ofertă',
        'quote_request_lines' => 'linii din cererile de ofertă',
        'quote_requests' => 'cereri de ofertă',
        'inbox_items' => 'documente primite pe email',
        'stock_movements' => 'mișcări de stoc (consum, mutări, retur, inventar)',
        'tool_assignments' => 'scule date în folosință',
        'invoice_lines' => 'linii facturi',
        'invoices' => 'facturi',
        'delivery_lines' => 'linii recepții',
        'delivery_drafts' => 'ciorne avize (poze)',
        'delivery_notes' => 'recepții',
        'confirmation_lines' => 'linii confirmări',
        'confirmations' => 'confirmări furnizor',
        'order_lines' => 'linii comenzi',
        'orders' => 'comenzi',
        'import_batches' => 'importuri Excel',
        'site_requirements' => 'necesar pe șantiere',
        'reminders' => 'mementouri',
        'procurement_delegations' => 'înlocuiri (concedii)',
        'audit_logs' => 'jurnal modificări',
    ];

    private const MASTER_TABLES = [
        'site_phases' => 'planificarea etapelor pe șantiere',
        'tools' => 'scule și echipamente',
        'unit_conversions' => 'conversii de unități pe materiale',
        'supplier_products' => 'coduri furnizori (echivalențe)',
        'products' => 'materiale',
        'sites' => 'șantiere',
        'suppliers' => 'furnizori',
    ];

    public function handle(): int
    {
        $tenant = $this->pickTenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $all = (bool) $this->option('tot');
        $tables = self::WORK_TABLES + ($all ? self::MASTER_TABLES : []);
        $userIds = User::withoutGlobalScopes()->withTrashed()->where('tenant_id', $tenant->id)->pluck('id');

        $this->info("Firma: {$tenant->name} (#{$tenant->id})");
        $this->line('Se vor șterge:');
        $rows = [];
        foreach ($tables as $table => $label) {
            if (Schema::hasTable($table)) {
                $rows[] = [$label, DB::table($table)->where('tenant_id', $tenant->id)->count()];
            }
        }
        $rows[] = ['atenționări (clopoțel)', DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->count()];
        $this->table(['Ce', 'Câte'], $rows);
        $this->line('Rămân: firma, utilizatorii'.($all ? '.' : ', șantierele, furnizorii și materialele.'));
        $this->warn('Operația NU se poate anula.');

        if (! $this->option('force')) {
            $answer = $this->ask('Scrie STERG ca să confirmi');
            if (trim((string) $answer) !== 'STERG') {
                $this->line('Anulat. Nu s-a șters nimic.');

                return self::SUCCESS;
            }
        }

        $files = $this->collectFiles($tenant->id);

        DB::transaction(function () use ($tenant, $tables, $userIds, $all) {
            if ($all) {
                foreach (['site_user', 'site_procurement'] as $pivot) {
                    if (Schema::hasTable($pivot)) {
                        DB::table($pivot)->whereIn('site_id', DB::table('sites')->where('tenant_id', $tenant->id)->select('id'))->delete();
                    }
                }
            }

            foreach (array_keys($tables) as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('tenant_id', $tenant->id)->delete();
                }
            }

            DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->delete();
        });

        $disk = Storage::disk('local');
        foreach ($files as $file) {
            $disk->delete($file);
        }
        foreach (['imports/'.$tenant->id, 'uploads/tmp/'.$tenant->id, 'inbox/'.$tenant->id] as $dir) {
            $disk->deleteDirectory($dir);
        }

        $this->info('Gata. '.count($files).' fișiere încărcate au fost șterse. Numerotarea comenzilor repornește de la 0001.');

        return self::SUCCESS;
    }

    private function pickTenant(): ?Tenant
    {
        if ($id = $this->option('firma')) {
            $tenant = Tenant::find((int) $id);
            if (! $tenant) {
                $this->error("Nu există firma #{$id}.");
            }

            return $tenant;
        }

        $tenants = Tenant::query()->orderBy('id')->get(['id', 'name']);

        if ($tenants->count() === 1) {
            return $tenants->first();
        }

        $this->error('Sunt mai multe firme. Alege una cu --firma=ID:');
        $this->table(['ID', 'Firma'], $tenants->map(fn ($t) => [$t->id, $t->name])->all());

        return null;
    }

    /** @return array<int, string> */
    private function collectFiles(int $tenantId): array
    {
        $files = [];
        foreach (['delivery_drafts' => 'file_path', 'delivery_notes' => 'attachment_path', 'invoices' => 'file_path', 'import_batches' => 'path'] as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $files = array_merge($files, DB::table($table)->where('tenant_id', $tenantId)->whereNotNull($column)->pluck($column)->all());
            }
        }

        return array_values(array_unique(array_filter($files)));
    }
}
