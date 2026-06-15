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
        // Drop dependents first to avoid FK violations when dropping notifications.
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('notification_user');
        Schema::dropIfExists('notification_user_preferences');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('user_notification_preferences');
        Schema::dropIfExists('notifications');

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type')->index();
            $table->string('title');
            $table->text('message');
            $table->json('data')->nullable();
            $table->string('icon')->nullable();
            $table->string('priority')->default('normal');
            $table->timestamps();
        });

        Schema::create('notification_user', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('notification_id')->constrained('notifications')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['notification_id', 'user_id'], 'notification_user_notification_user_unique');
            $table->index(['user_id', 'created_at'], 'notification_user_user_created_at_index');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('level', 50)->nullable();
            $table->string('notification_type')->index();
            $table->boolean('email_enabled')->default(true);
            $table->boolean('mobile_enabled')->default(true);
            $table->boolean('web_enabled')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'level', 'notification_type'], 'notification_preferences_user_level_type_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('notification_user_preferences');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_user');
        Schema::dropIfExists('user_notification_preferences');
        Schema::dropIfExists('notifications');
    }
};
