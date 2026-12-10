<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cereri de ofertă (modulul „oferte”): doar tabele noi + o coloană opțională pe comenzi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('trimisa');   // trimisa | acceptata | inchisa | anulata
            $table->date('respond_by')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('quote_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 10);
            $table->date('needed_by')->nullable();
            $table->string('notes', 190)->nullable();
            $table->unsignedBigInteger('winner_invitation_id')->nullable();
            $table->timestamps();
        });

        Schema::create('quote_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190)->nullable();
            $table->string('token', 64)->unique();
            $table->string('status', 20)->default('trimisa');   // trimisa | vazuta | raspuns | refuzat
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->decimal('transport_cost', 14, 2)->nullable();
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['quote_request_id', 'supplier_id']);
        });

        Schema::create('quote_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_invitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_request_line_id')->constrained()->cascadeOnDelete();
            $table->boolean('available')->default(true);
            $table->decimal('unit_price', 14, 4)->nullable();
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->string('notes', 190)->nullable();
            $table->timestamps();

            $table->unique(['quote_invitation_id', 'quote_request_line_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('quote_request_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_request_id');
        });
        Schema::dropIfExists('quote_responses');
        Schema::dropIfExists('quote_invitations');
        Schema::dropIfExists('quote_request_lines');
        Schema::dropIfExists('quote_requests');
    }
};
