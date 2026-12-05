<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Timpul de livrare (zile de la comandă până pe șantier) – pe material și pe furnizor
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('lead_time_days')->nullable()->after('reference_price');
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedSmallInteger('lead_time_days')->nullable()->after('phone');
        });

        // Preferința de email zilnic
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_email')->default(true)->after('is_active');
        });

        // Mementouri manuale
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->date('due_on');
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'due_on']);
        });

        // Notificările din aplicație (structura standard Laravel)
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_email'));
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('lead_time_days'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('lead_time_days'));
    }
};
