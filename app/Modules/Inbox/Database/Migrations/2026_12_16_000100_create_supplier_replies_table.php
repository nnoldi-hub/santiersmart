<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Răspunsurile furnizorilor scrise liber (email / text lipit), citite cu AI și propuse spre aprobare. Tabel nou. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                               // comanda | oferta
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_invitation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10)->default('email');           // email | lipit
            $table->string('message_id', 190)->nullable();
            $table->string('from_email', 190)->nullable();
            $table->string('subject', 255)->nullable();
            $table->text('body')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('status', 12)->default('nou');             // nou | propus | aplicat | respins | eroare
            $table->json('proposal')->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_replies');
    }
};
