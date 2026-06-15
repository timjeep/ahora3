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
            $table->enum('super_role', ['none', 'super-admin', 'developer'])->default('none')->after('password');
            $table->string('current_roleable_type', 100)->nullable()->after('super_role');
            $table->uuid('current_roleable_id')->nullable()->after('current_roleable_type');
            $table->enum('units', ['metric', 'sae'])->default('metric')->after('current_roleable_id');
            $table->boolean('cookies')->default(false)->after('units');
            $table->string('timezone', 100)->nullable()->after('cookies');
            $table->timestamp('disabled_at')->nullable()->after('remember_token');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->json('permissions')->nullable();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignUuid('role_id');
            $table->foreignUuid('user_id');
            $table->uuidMorphs('roleable');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('super_role');
            $table->dropColumn('current_roleable_type');
            $table->dropColumn('current_roleable_id');
            $table->dropColumn('units');
            $table->dropColumn('cookies');
            $table->dropColumn('timezone');
            $table->dropColumn('disabled_at');
        });
    }
};
