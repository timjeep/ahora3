<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ensures `fixed_wireless_access` exists (heals partial migrations), and removes the
 * superseded `fwa_installations` table left behind when rename logic did not run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fixed_wireless_access')) {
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
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }

        Schema::dropIfExists('fwa_installations');

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function down(): void
    {
        // Do not drop fixed_wireless_access: table may pre-exist from 2026_05_02_155008_sites.
    }
};
