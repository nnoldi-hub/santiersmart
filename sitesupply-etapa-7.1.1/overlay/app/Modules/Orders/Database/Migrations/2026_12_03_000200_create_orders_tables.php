<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);                     // comanda, confirmare (Etapa 2) …
            $table->string('original_name')->nullable();
            $table->string('path')->nullable();
            $table->string('status', 20)->default('finalizat');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->json('errors')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('ciorna');
            $table->date('order_date');
            $table->string('supplier_reference', 60)->nullable();   // nr. comandă / ofertă la furnizor
            $table->text('notes')->nullable();
            $table->string('source', 20)->default('manual');        // manual | import
            $table->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['site_id', 'status']);
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20);
            $table->decimal('unit_price', 14, 4)->nullable();
            $table->date('needed_by')->nullable();          // data necesară pe șantier
            $table->date('confirmed_date')->nullable();     // termen confirmat de furnizor (Etapa 2)
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'needed_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('import_batches');
    }
};
