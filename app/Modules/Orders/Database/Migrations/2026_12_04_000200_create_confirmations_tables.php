<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', function (Blueprint $table) {
            $table->decimal('confirmed_quantity', 14, 3)->nullable()->after('confirmed_date');
            $table->string('confirmation_status', 20)->default('neconfirmat')->after('confirmed_quantity');
        });

        Schema::create('confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('received_on');
            $table->string('source', 20)->default('manual');           // manual | import
            $table->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'order_id']);
        });

        Schema::create('confirmation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('confirmation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_code', 60)->nullable();
            $table->string('ean', 20)->nullable();
            $table->string('description')->nullable();
            $table->decimal('quantity', 14, 3)->nullable();              // în UM liniei de comandă
            $table->decimal('original_quantity', 14, 3)->nullable();     // cum a venit de la furnizor
            $table->string('original_unit', 20)->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('match_method', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmation_lines');
        Schema::dropIfExists('confirmations');

        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropColumn(['confirmed_quantity', 'confirmation_status']);
        });
    }
};
