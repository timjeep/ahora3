<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_job_task', function (Blueprint $table) {
            $table->string('status')->default('not_started')->after('task_order');
        });

        $completedJobIds = DB::table('field_jobs')
            ->whereIn('status', ['completed', 'closed'])
            ->pluck('id');

        if ($completedJobIds->isNotEmpty()) {
            DB::table('field_job_task')
                ->whereIn('field_job_id', $completedJobIds)
                ->update(['status' => 'completed']);
        }
    }

    public function down(): void
    {
        Schema::table('field_job_task', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
