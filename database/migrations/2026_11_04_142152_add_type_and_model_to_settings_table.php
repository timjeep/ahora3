<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('type', 20)->default('text')->after('key');
            $table->string('model_type')->nullable()->after('value');
            $table->string('model_id')->nullable()->after('model_type');
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['type', 'model_type', 'model_id']);
        });
    }
};
