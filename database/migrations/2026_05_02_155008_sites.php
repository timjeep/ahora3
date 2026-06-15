<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('antenna_models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->string('name');
            $table->string('manufacturer')->nullable();
            $table->unsignedTinyInteger('ports')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('contractor_id')->constrained('contractors');
            $table->string('identifier')->unique();
            $table->string('name');
            $table->char('country_code', 2)->nullable();
            $table->string('island')->nullable();
            $table->geometry('location', 'point', 4326)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('country_code')->references('code')->on('countries')->nullOnDelete();
        });

        Schema::create('client_site', function (Blueprint $table) {
            $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignUuid('site_id')->constrained('sites')->cascadeOnDelete();
            $table->unsignedTinyInteger('owner')->default(1);
            $table->primary(['client_id', 'site_id']);
        });

        Schema::create('antennas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('site_id')->constrained('sites');
            $table->foreignUuid('client_id')->nullable()->constrained('clients');
            $table->foreignUuid('antenna_model_id')->nullable()->constrained('antenna_models');
            $table->unsignedInteger('antenna_order')->nullable();
            $table->string('identifier')->nullable()->unique();
            $table->string('generation', 6)->nullable();
            $table->float('height');
            $table->float('azimuth');
            $table->string('sector', 10);
            $table->float('mdt');
            $table->unsignedTinyInteger('status');
            $table->string('model')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('antenna_id')->constrained('antennas')->cascadeOnDelete();
            $table->string('identifier', 64);
            $table->string('generation', 6)->nullable();
            $table->string('technology', 64)->nullable();
            $table->unsignedInteger('edt');
            $table->unsignedTinyInteger('status');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('radios', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('antenna_id')->constrained('antennas')->cascadeOnDelete();
            $table->unsignedTinyInteger('status');
            $table->string('generation', 6)->nullable();
            $table->string('technology', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('microwaves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('site_id')->constrained('sites');
            $table->foreignUuid('client_id')->constrained('clients');
            $table->string('identifier', 64)->nullable()->unique();
            $table->unsignedTinyInteger('status');
            $table->unsignedInteger('microwave_order')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('txlinetype')->nullable();
            $table->unsignedInteger('txlinelength')->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->unsignedTinyInteger('polarization')->nullable();
            $table->integer('azimuth')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('microwave_farends', function (Blueprint $table) {
            $table->foreignUuid('microwave1_id')->constrained('microwaves')->cascadeOnDelete();
            $table->foreignUuid('microwave2_id')->constrained('microwaves')->cascadeOnDelete();
            $table->primary(['microwave1_id', 'microwave2_id']);
        });

        Schema::create('fixed_wireless_access', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('client_id')->constrained('clients');
            $table->foreignUuid('site_id')->constrained('sites');
            $table->unsignedTinyInteger('status');
            $table->string('identifier', 20);
            $table->unsignedInteger('sector');
            $table->decimal('frequency', 4, 1)->nullable();
            $table->string('dlul_ratio', 20)->nullable();
            $table->decimal('range', 5, 2)->unsigned()->nullable();
            $table->string('bn_model', 50)->nullable();
            $table->unsignedInteger('carrier0')->nullable();
            $table->unsignedInteger('carrier1')->nullable();
            $table->unsignedInteger('bandwidth')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->decimal('tilt', 5, 2)->nullable();
            $table->unsignedInteger('azimuth')->nullable();
            $table->string('link')->nullable();
            $table->string('capacity')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->foreignUuid('contractor_id')->constrained('contractors');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('status');
            $table->string('name')->nullable();
            $table->string('licence', 20)->nullable();
            $table->unsignedInteger('year')->nullable();
            $table->string('engine')->nullable();
            $table->date('insurance_expires')->nullable();
            $table->string('insurer')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('fixed_wireless_access');
        Schema::dropIfExists('microwave_farends');
        Schema::dropIfExists('microwaves');
        Schema::dropIfExists('radios');
        Schema::dropIfExists('ports');
        Schema::dropIfExists('antennas');
        Schema::dropIfExists('client_site');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('antenna_models');
    }
};
