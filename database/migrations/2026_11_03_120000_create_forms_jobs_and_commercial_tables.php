<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->string('name');
            $table->string('status')->default('draft');
            $table->json('definition');
            $table->uuid('published_version_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('form_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('form_id')->constrained('forms')->cascadeOnDelete();
            $table->json('definition');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('task_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignUuid('form_id')->constrained('forms')->cascadeOnDelete();
            $table->string('name');
            $table->json('section_kinds')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('field_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignUuid('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignUuid('site_id')->constrained('sites')->cascadeOnDelete();
            $table->foreignUuid('task_template_id')->constrained('task_templates')->cascadeOnDelete();
            $table->foreignUuid('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->string('name');
            $table->string('status')->default('created');
            $table->string('report_status')->nullable();
            $table->timestamp('report_generated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('field_job_user', function (Blueprint $table) {
            $table->foreignUuid('field_job_id')->constrained('field_jobs')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['field_job_id', 'user_id']);
        });

        Schema::create('answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_job_id')->constrained('field_jobs')->cascadeOnDelete();
            $table->uuid('block_id');
            $table->string('section_kind');
            $table->string('equipment_type')->nullable();
            $table->uuid('equipment_id')->nullable();
            $table->json('value')->nullable();
            $table->timestamps();
            $table->index(['field_job_id', 'block_id']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->string('disk')->default('public');
            $table->string('path');
            $table->string('mime')->nullable();
            $table->string('original_name')->nullable();
            $table->string('purpose')->default('photo');
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignUuid('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignUuid('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->foreignUuid('field_job_id')->nullable()->constrained('field_jobs')->nullOnDelete();
            $table->string('number');
            $table->string('status')->default('draft');
            $table->decimal('amount', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignUuid('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignUuid('quote_id')->nullable()->constrained('quotes')->nullOnDelete();
            $table->string('number');
            $table->string('status')->default('draft');
            $table->decimal('amount', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuidMorphs('invitable');
            $table->foreignUuid('invited_by')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->foreignUuid('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('super_role')->default('none');
            $table->string('token')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('media');
        Schema::dropIfExists('answers');
        Schema::dropIfExists('field_job_user');
        Schema::dropIfExists('field_jobs');
        Schema::dropIfExists('task_templates');
        Schema::dropIfExists('form_versions');
        Schema::dropIfExists('forms');
    }
};
