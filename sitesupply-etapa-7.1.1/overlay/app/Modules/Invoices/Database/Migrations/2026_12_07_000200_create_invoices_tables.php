<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Facturi încărcate din fișierele XML e-Factura (descărcate din SPV)
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();   // comanda principală
            $table->string('type', 10)->default('factura');            // factura | storno
            $table->string('number', 60);
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->string('currency', 3)->default('RON');
            $table->string('supplier_name')->nullable();
            $table->string('supplier_cui', 20)->nullable();
            $table->string('order_reference', 60)->nullable();          // referința comenzii de pe factură
            $table->decimal('total_net', 14, 2)->default(0);
            $table->decimal('total_vat', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('status', 20)->default('nou');              // nou | reconciliat | diferente
            $table->unsignedInteger('issues_count')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'issue_date']);
            $table->index(['supplier_id', 'number']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('supplier_code', 60)->nullable();
            $table->string('ean', 20)->nullable();
            $table->string('description')->nullable();
            $table->decimal('quantity', 14, 3);                         // ca pe factură
            $table->string('unit_code', 10)->nullable();                // cod UN/ECE (H87, KGM …)
            $table->decimal('unit_price', 14, 4)->nullable();
            $table->decimal('net_amount', 14, 2)->default(0);
            $table->decimal('vat_percent', 5, 2)->nullable();
            $table->foreignId('order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('matched_quantity', 14, 3)->nullable();     // în UM liniei de comandă
            $table->string('match_method', 20)->nullable();
            $table->json('issues')->nullable();
            $table->timestamps();

            $table->index('order_line_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
