<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_formats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->string('name');
            $table->json('definition');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->foreignUuid('report_format_id')->nullable()->constrained('report_formats')->nullOnDelete();
        });

        Schema::table('task_templates', function (Blueprint $table) {
            $table->string('task_type')->nullable();
            $table->json('placement')->nullable();
            $table->foreignUuid('report_format_id')->nullable()->constrained('report_formats')->nullOnDelete();
        });

        Schema::table('field_job_task', function (Blueprint $table) {
            $table->json('placement')->nullable();
            $table->foreignUuid('report_format_id')->nullable()->constrained('report_formats')->nullOnDelete();
            $table->json('report_format_definition')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('field_job_task', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_format_id');
            $table->dropColumn(['placement', 'report_format_definition']);
        });

        Schema::table('task_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_format_id');
            $table->dropColumn(['task_type', 'placement']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_format_id');
        });

        Schema::dropIfExists('report_formats');
    }
};
