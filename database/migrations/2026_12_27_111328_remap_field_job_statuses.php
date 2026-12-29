<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('field_jobs')
            ->whereIn('status', ['assigned', 'accepted', 'started'])
            ->update(['status' => 'in_progress']);

        DB::table('field_jobs')
            ->where('status', 'closed')
            ->update(['status' => 'cancelled']);
    }

    public function down(): void
    {
        DB::table('field_jobs')
            ->where('status', 'in_progress')
            ->update(['status' => 'started']);

        DB::table('field_jobs')
            ->where('status', 'cancelled')
            ->update(['status' => 'closed']);
    }
};
