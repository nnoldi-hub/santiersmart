<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jurnalul sugestiilor de module: când a apărut o sugestie, cui și ce s-a ales.
 * Doar tabel nou – nu atinge nimic din ce există.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_suggestion_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30);
            $table->string('event', 20);                 // afisata | pornit | mai_tarziu | refuzat | propus
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('details')->nullable();         // cifrele din mesaj, ca să știm ce a convins
            $table->timestamps();
            $table->index(['tenant_id', 'module', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_suggestion_events');
    }
};
