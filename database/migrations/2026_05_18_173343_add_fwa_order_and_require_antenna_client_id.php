<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('antennas') && Schema::hasColumn('antennas', 'client_id')) {
            foreach (DB::table('antennas')->whereNull('client_id')->orderBy('id')->get() as $row) {
                $ownerId = DB::table('client_site')
                    ->where('site_id', $row->site_id)
                    ->where('owner', 1)
                    ->value('client_id');

                if ($ownerId) {
                    DB::table('antennas')->where('id', $row->id)->update(['client_id' => $ownerId]);
                }
            }

            Schema::table('antennas', function (Blueprint $table) {
                $table->foreignUuid('client_id')->nullable(false)->change();
            });
        }

        if (Schema::hasTable('fixed_wireless_access') && ! Schema::hasColumn('fixed_wireless_access', 'fwa_order')) {
            Schema::table('fixed_wireless_access', function (Blueprint $table) {
                $table->unsignedInteger('fwa_order')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fixed_wireless_access') && Schema::hasColumn('fixed_wireless_access', 'fwa_order')) {
            Schema::table('fixed_wireless_access', function (Blueprint $table) {
                $table->dropColumn('fwa_order');
            });
        }

        if (Schema::hasTable('antennas') && Schema::hasColumn('antennas', 'client_id')) {
            Schema::table('antennas', function (Blueprint $table) {
                $table->foreignUuid('client_id')->nullable()->change();
            });
        }
    }
};
