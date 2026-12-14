<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conectarea firmelor la SPV / e-Factura (OAuth ANAF) și mesajele deja preluate. Doar tabele noi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spv_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('cui', 20);
            $table->text('access_token');      // criptat (cast „encrypted”)
            $table->text('refresh_token');     // criptat
            $table->timestamp('access_expires_at')->nullable();
            $table->timestamp('refresh_expires_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->string('last_status', 20)->nullable();   // ok / eroare
            $table->string('last_message', 500)->nullable();
            $table->timestamp('expiry_notice_at')->nullable();
            $table->timestamps();
        });

        Schema::create('spv_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('anaf_id', 40);
            $table->string('kind', 40)->nullable();          // FACTURA PRIMITA …
            $table->string('cif_emitent', 20)->nullable();
            $table->timestamp('anaf_created_at')->nullable();
            $table->string('status', 20)->default('nou');    // importat / eroare / ignorat
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'anaf_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spv_messages');
        Schema::dropIfExists('spv_connections');
    }
};
