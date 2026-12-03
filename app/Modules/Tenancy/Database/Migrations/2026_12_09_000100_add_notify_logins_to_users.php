<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'notify_logins')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('notify_logins')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'notify_logins')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_logins'));
        }
    }
};
