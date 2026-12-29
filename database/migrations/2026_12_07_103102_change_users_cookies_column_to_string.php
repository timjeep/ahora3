<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('cookie_preference', 16)->nullable()->after('cookies');
        });

        DB::table('users')->where('cookies', true)->update([
            'cookie_preference' => 'all',
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('cookies');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('cookie_preference', 'cookies');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('cookies_flag')->default(false)->after('cookies');
        });

        DB::table('users')->where('cookies', 'all')->update([
            'cookies_flag' => true,
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('cookies');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('cookies_flag', 'cookies');
        });
    }
};
