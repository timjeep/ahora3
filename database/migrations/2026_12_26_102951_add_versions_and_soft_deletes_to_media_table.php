<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->foreignUuid('answer_id')->nullable()->after('contractor_id')->constrained('answers')->nullOnDelete();
            $table->unsignedInteger('current_version')->default(1)->after('purpose');
            $table->softDeletes();
        });

        Schema::create('media_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('media_id')->constrained('media')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('path');
            $table->json('edit')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->string('thumb_path')->nullable();
            $table->string('report_path')->nullable();
            $table->timestamps();
            $table->unique(['media_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_versions');

        Schema::table('media', function (Blueprint $table) {
            $table->dropConstrainedForeignId('answer_id');
            $table->dropColumn('current_version');
            $table->dropSoftDeletes();
        });
    }
};
