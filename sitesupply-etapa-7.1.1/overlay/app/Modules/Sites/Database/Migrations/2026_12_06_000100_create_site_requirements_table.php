<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Necesarul de materiale al șantierului (din deviz / listă de cantități)
        Schema::create('site_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20);
            $table->date('needed_by')->nullable();
            $table->string('notes')->nullable();
            $table->string('source', 20)->default('manual');   // manual | import
            $table->timestamps();

            $table->unique(['site_id', 'product_id', 'unit']);
            $table->index(['tenant_id', 'site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_requirements');
    }
};
