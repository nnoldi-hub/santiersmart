<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Amintiri automate la cererile de ofertă: doar coloane opționale noi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_invitations', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable();
        });
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->timestamp('deadline_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quote_invitations', fn (Blueprint $table) => $table->dropColumn('reminded_at'));
        Schema::table('quote_requests', fn (Blueprint $table) => $table->dropColumn('deadline_notified_at'));
    }
};
