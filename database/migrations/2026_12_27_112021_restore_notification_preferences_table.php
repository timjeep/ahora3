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
        if (! Schema::hasTable('notification_preferences')) {
            Schema::create('notification_preferences', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('level', 50)->nullable();
                $table->string('notification_type')->index();
                $table->boolean('email_enabled')->default(false);
                $table->boolean('mobile_enabled')->default(false);
                $table->boolean('web_enabled')->default(true);
                $table->timestamps();
                $table->unique(['user_id', 'level', 'notification_type'], 'notification_preferences_user_level_type_unique');
            });
        }

        Schema::dropIfExists('notification_user_preferences');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
