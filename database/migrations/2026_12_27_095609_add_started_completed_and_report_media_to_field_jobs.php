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
            $table->timestamp('started_at')->nullable()->after('status');
            $table->timestamp('completed_at')->nullable()->after('started_at');
            $table->foreignUuid('report_media_id')->nullable()->after('report_generated_at')->constrained('media')->nullOnDelete();
        });

        Schema::table('field_job_task', function (Blueprint $table) {
            $table->foreignUuid('report_media_id')->nullable()->constrained('media')->nullOnDelete();
        });

        DB::table('answers')
            ->select('field_job_id', DB::raw('MIN(created_at) as started_at'))
            ->groupBy('field_job_id')
            ->orderBy('field_job_id')
            ->each(function (object $row): void {
                DB::table('field_jobs')
                    ->where('id', $row->field_job_id)
                    ->whereNull('started_at')
                    ->update(['started_at' => $row->started_at]);
            });

        DB::table('field_jobs')
            ->whereIn('status', ['completed', 'closed'])
            ->whereNull('completed_at')
            ->orderBy('id')
            ->each(function (object $job): void {
                DB::table('field_jobs')
                    ->where('id', $job->id)
                    ->update(['completed_at' => $job->report_generated_at ?? $job->updated_at]);
            });
    }

    public function down(): void
    {
        Schema::table('field_job_task', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_media_id');
        });

        Schema::table('field_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_media_id');
            $table->dropColumn(['started_at', 'completed_at']);
        });
    }
};
