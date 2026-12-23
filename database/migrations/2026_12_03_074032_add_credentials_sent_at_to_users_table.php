<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks when a user's login details were emailed, so the form-import
 * seeders only email (and set a password for) users who never got them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('credentials_sent_at')->nullable()->after('password');
        });

        // Accounts that already exist were given their login details when created.
        DB::table('users')->update(['credentials_sent_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('credentials_sent_at');
        });
    }
};
