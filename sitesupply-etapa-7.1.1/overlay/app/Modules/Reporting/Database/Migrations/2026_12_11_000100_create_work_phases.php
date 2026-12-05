<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Etape / tipuri de lucrări ale firmei (Fundație, Acoperiș, Instalații electrice, Canalizare …)
        Schema::create('work_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Perioada planificată a fiecărei etape pe un șantier
        Schema::create('site_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_phase_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget', 14, 2)->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'work_phase_id']);
        });

        foreach (['orders', 'order_lines', 'site_requirements', 'stock_movements'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'work_phase_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('work_phase_id')->nullable()->constrained()->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['orders', 'order_lines', 'site_requirements', 'stock_movements'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'work_phase_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('work_phase_id');
                });
            }
        }
        Schema::dropIfExists('site_phases');
        Schema::dropIfExists('work_phases');
    }
};
