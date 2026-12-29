<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_jobs', function (Blueprint $table) {
            $table->date('assigned_on')->nullable()->after('name');
            $table->string('po_number')->nullable()->after('assigned_on');
            $table->text('scope')->nullable()->after('po_number');
            $table->text('notes')->nullable()->after('scope');
            $table->foreignUuid('vehicle_id')->nullable()->after('site_id')->constrained('vehicles')->nullOnDelete();
        });

        Schema::create('field_job_task', function (Blueprint $table) {
            $table->foreignUuid('field_job_id')->constrained('field_jobs')->cascadeOnDelete();
            $table->foreignUuid('task_template_id')->constrained('task_templates')->cascadeOnDelete();
            $table->foreignUuid('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->unsignedInteger('task_order')->default(0);
            $table->primary(['field_job_id', 'task_template_id']);
        });

        DB::table('field_jobs')->orderBy('id')->lazy()->each(function (object $job): void {
            DB::table('field_job_task')->insert([
                'field_job_id' => $job->id,
                'task_template_id' => $job->task_template_id,
                'form_version_id' => $job->form_version_id,
                'task_order' => 0,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_job_task');

        Schema::table('field_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_id');
            $table->dropColumn(['assigned_on', 'po_number', 'scope', 'notes']);
        });
    }
};
