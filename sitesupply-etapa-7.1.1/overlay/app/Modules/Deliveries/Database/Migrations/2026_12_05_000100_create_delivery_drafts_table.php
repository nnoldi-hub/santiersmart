<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Avize fotografiate, în curs de citire (OCR) și verificare, înainte de recepția propriu-zisă
        Schema::create('delivery_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('in_coada');   // in_coada | procesare | gata | eroare | confirmat
            $table->string('file_path');
            $table->string('file_name')->nullable();
            $table->string('ocr_driver', 20)->nullable();
            $table->unsignedSmallInteger('pages')->default(0);
            $table->json('extracted')->nullable();               // ce a citit OCR-ul
            $table->json('proposal')->nullable();                // potrivirea pe liniile comenzilor
            $table->text('error')->nullable();
            $table->foreignId('delivery_note_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_drafts');
    }
};
