<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->enum('super_role', ['none', 'super-admin'])->change();
            $table->string('google_id')->nullable()->after('super_role');
            $table->string('apple_id')->nullable()->after('google_id');
            $table->string('microsoft_id')->nullable()->after('apple_id');
            $table->string('facebook_id')->nullable()->after('microsoft_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('google_id');
            $table->dropColumn('apple_id');
            $table->dropColumn('microsoft_id');
            $table->dropColumn('facebook_id');
        });
    }
};
