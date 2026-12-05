<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Responsabilii de aprovizionare pe șantiere (fiecare își vede doar șantierele lui)
 * și înlocuirile temporare (concediu, boală).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_procurement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['site_id', 'user_id']);
        });

        Schema::create('procurement_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();     // cel care pleacă
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();  // cel care îl înlocuiește
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note', 190)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'delegate_id', 'ends_on']);
        });

        $this->assignExistingSites();
    }

    /**
     * Șantierele existente: dacă firma are un singur om la aprovizionare, primește tot;
     * altfel fiecare șantier merge la cel care a făcut cele mai multe comenzi pe el.
     * Ce rămâne fără responsabil vede doar administratorul, care le repartizează.
     */
    private function assignExistingSites(): void
    {
        $now = now();

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $buyers = DB::table('users')->where('tenant_id', $tenantId)->where('role', 'aprovizionare')
                ->where('is_active', true)->whereNull('deleted_at')->pluck('id');
            if ($buyers->isEmpty()) {
                continue;
            }

            foreach (DB::table('sites')->where('tenant_id', $tenantId)->whereNull('deleted_at')->pluck('id') as $siteId) {
                $owner = $buyers->count() === 1 ? $buyers->first() : DB::table('orders')
                    ->where('site_id', $siteId)->whereIn('created_by', $buyers)
                    ->selectRaw('created_by, COUNT(*) as n')->groupBy('created_by')->orderByDesc('n')->value('created_by');

                if ($owner) {
                    DB::table('site_procurement')->insertOrIgnore(['site_id' => $siteId, 'user_id' => $owner, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_delegations');
        Schema::dropIfExists('site_procurement');
    }
};
