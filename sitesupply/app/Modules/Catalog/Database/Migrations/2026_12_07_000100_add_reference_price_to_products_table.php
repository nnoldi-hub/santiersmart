<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('reference_price', 14, 4)->nullable()->after('unit');   // preț de referință (fără TVA)
            $table->string('description', 500)->nullable()->after('name');          // specificații
            $table->index(['tenant_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'category']);
            $table->dropColumn(['reference_price', 'description']);
        });
    }
};
