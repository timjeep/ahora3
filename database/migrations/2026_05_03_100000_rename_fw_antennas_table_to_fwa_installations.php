<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Legacy installs that still have old table names before fixed_wireless_access.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fw_antennas') && ! Schema::hasTable('fixed_wireless_access')) {
            Schema::rename('fw_antennas', 'fixed_wireless_access');

            return;
        }

        if (Schema::hasTable('fwa_installations') && ! Schema::hasTable('fixed_wireless_access')) {
            Schema::rename('fwa_installations', 'fixed_wireless_access');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fixed_wireless_access') && ! Schema::hasTable('fwa_installations')) {
            Schema::rename('fixed_wireless_access', 'fwa_installations');
        }
    }
};
