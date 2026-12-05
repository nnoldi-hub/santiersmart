<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalogul de echivalențe: cum se numește produsul nostru la fiecare furnizor
        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_code', 60)->nullable();     // codul / SKU-ul furnizorului
            $table->string('ean', 20)->nullable();               // cod de bare
            $table->string('supplier_name')->nullable();         // denumirea de pe documentele furnizorului
            $table->string('supplier_unit', 20)->nullable();     // UM la furnizor
            $table->decimal('conversion_factor', 14, 4)->default(1); // 1 UM furnizor = X UM produs
            $table->decimal('last_price', 14, 4)->nullable();
            $table->string('source', 20)->default('manual');     // manual | invatat
            $table->timestamps();

            $table->index(['supplier_id', 'supplier_code']);
            $table->index(['supplier_id', 'ean']);
            $table->index(['tenant_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_products');
    }
};
