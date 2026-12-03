<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mișcările de stoc pe șantier: consum, mutări, retururi, ajustări de inventar.
        // Intrările vin din recepții (delivery_lines) și nu se dublează aici.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('unit', 20);
            $table->decimal('quantity', 14, 3);          // + intrare (mutare primită, plus la inventar), − ieșire
            $table->string('type', 20);                  // consum | transfer_out | transfer_in | retur | inventar
            $table->date('moved_on');
            $table->string('document', 30);              // BC-2026-0001, TR-…, RT-…, INV-…
            $table->string('work_category', 40)->nullable();
            $table->string('zone', 120)->nullable();
            $table->foreignId('other_site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'site_id', 'product_id']);
            $table->index(['tenant_id', 'document']);
        });

        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('code', 60)->nullable();      // număr de inventar / serie
            $table->string('category', 80)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tool_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('holder', 120);               // persoana / echipa care o are
            $table->date('given_on');
            $table->date('returned_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_assignments');
        Schema::dropIfExists('tools');
        Schema::dropIfExists('stock_movements');
    }
};
