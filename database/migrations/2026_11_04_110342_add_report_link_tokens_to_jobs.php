<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_jobs', function (Blueprint $table) {
            $table->text('report_link_token')->nullable();
            $table->string('report_link_token_hash', 64)->nullable()->unique();
        });

        Schema::table('field_job_task', function (Blueprint $table) {
            $table->text('report_link_token')->nullable();
            $table->string('report_link_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('field_job_task', function (Blueprint $table) {
            $table->dropUnique(['report_link_token_hash']);
            $table->dropColumn(['report_link_token', 'report_link_token_hash']);
        });

        Schema::table('field_jobs', function (Blueprint $table) {
            $table->dropUnique(['report_link_token_hash']);
            $table->dropColumn(['report_link_token', 'report_link_token_hash']);
        });
    }
};
