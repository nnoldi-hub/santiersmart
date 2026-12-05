<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Documentele primite pe email (inbox automat)
        Schema::create('inbox_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('message_id', 190);
            $table->string('from_email', 190)->nullable();
            $table->string('from_name', 190)->nullable();
            $table->string('subject', 255)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('filename', 255);
            $table->string('path', 255);
            $table->string('mime', 120)->nullable();
            $table->string('kind', 20);                 // factura | excel | aviz | altul
            $table->string('status', 20)->default('nou'); // nou | procesat | ignorat | eroare
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result_url', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
            $table->unique(['tenant_id', 'message_id', 'filename']);
        });

        // Conversii de unități pe material (1 palet = 40 sac) – cele standard (t ↔ kg …) sunt în cod
        Schema::create('unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('from_unit', 20);
            $table->string('to_unit', 20);
            $table->decimal('factor', 16, 6);           // 1 from_unit = factor × to_unit
            $table->timestamps();
            $table->unique(['product_id', 'from_unit', 'to_unit']);
        });

        // Notificări push (telefon / browser)
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64)->unique();
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->string('device', 120)->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('emailed_at')->nullable();
            $table->string('emailed_to', 255)->nullable();
            $table->timestamp('confirmation_reminded_at')->nullable();
            $table->unsignedTinyInteger('confirmation_reminders')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['emailed_at', 'emailed_to', 'confirmation_reminded_at', 'confirmation_reminders']));
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('unit_conversions');
        Schema::dropIfExists('inbox_items');
    }
};
