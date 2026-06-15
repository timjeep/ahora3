<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\MdcClient;
use App\Models\MdcSite;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use MatanYadaev\EloquentSpatial\Objects\Point;

class AhoraMigrate extends Command
{
    protected $signature = 'ahora:migrate {--sync= : Run sync operation (all, empty, or table name)} {--new-only : Only sync new records (skip existing)} {--help-sync : Show sync help}';

    protected $description = 'Sync Ahora database tables';

    protected $contractorId = null;

    protected $clientId = null;

    protected $syncTables = [
        'users' => 'syncUsers',
        'contractors' => 'syncContractors',
        'clients' => 'syncClients',
        'sites' => 'syncSites',
    ];

    public function handle()
    {
        if ($this->option('help-sync')) {
            $this->showSyncHelp();

            return 0;
        }

        $this->contractorId = Contractor::first()?->id;
        $this->clientId = Client::first()?->id;

        $syncOption = $this->option('sync');

        if ($syncOption) {
            $this->info('Running ahora:migrate sync for '.$syncOption);

            if ($syncOption === 'all') {
                $this->syncAllTables();
            } elseif ($syncOption === 'empty') {
                $this->syncEmptyTablesOnly();
            } elseif (array_key_exists($syncOption, $this->syncTables)) {
                $this->syncTable($syncOption);
            } else {
                $this->error("Unknown sync option: {$syncOption}");
                $this->showSyncHelp();

                return 1;
            }

            $this->info('Sync complete.');
        } else {
            $this->info('Running ahora:migrate command without sync option. Use --help-sync for options.');
        }

        return 0;
    }

    private function showSyncHelp(): void
    {
        $this->info('');
        $this->info('<fg=yellow>Ahora Migrate Options:</>');
        $this->info('');
        $this->info('  <fg=green>--sync=all</>           Sync all tables from Ahora database');
        $this->info('  <fg=green>--sync=empty</>         Only sync tables that are currently empty (skip tables with data)');
        $this->info('  <fg=green>--sync=<table></>       Sync a specific table');
        $this->info('');
        $this->info('  <fg=green>--new-only</>           Only sync new records (skip existing)');
        $this->info('');
        $this->info('<fg=yellow>Available tables:</>');
        $this->info('');
        foreach (array_keys($this->syncTables) as $table) {
            $this->info("  - {$table}");
        }
        $this->info('');
        $this->info('<fg=yellow>Examples:</>');
        $this->info('');
        $this->info('  php artisan ahora:migrate --sync=all');
        $this->info('  php artisan ahora:migrate --sync=empty');
        $this->info('  php artisan ahora:migrate --sync=clients');
        $this->info('  php artisan ahora:migrate --sync=images --new-only');
        $this->info('');
    }

    private function syncAllTables(): void
    {
        foreach ($this->syncTables as $table => $method) {
            $this->syncTable($table);
        }
    }

    private function syncTable(string $table): void
    {
        $method = $this->syncTables[$table];
        $this->info("Syncing {$table}...");

        if ($method === 'syncImages') {
            $this->{$method}($this->option('new-only'));
        } else {
            $this->{$method}();
        }
    }

    private function syncEmptyTablesOnly(): void
    {
        $this->info('Syncing only empty tables...');

        $tableModels = [
            'users' => User::class,
            'contractors' => Contractor::class,
            'clients' => Client::class,
            'sites' => Site::class,
        ];

        foreach ($this->syncTables as $table => $method) {
            // Check if table has data (skip pivot table check)
            $modelClass = $tableModels[$table] ?? null;
            $count = $modelClass ? $modelClass::count() : 0;

            if ($count === 0) {
                $this->syncTable($table);
            } else {
                $this->info("  Skipping {$table} (has {$count} records)");
            }
        }
    }

    private function syncUsers()
    {
        foreach (DB::connection('old_mysql')->table('users')->get() as $user) {
            Log::info('Syncing user: '.json_encode($user));
            User::updateOrCreate(
                ['old_id' => $user->id],
                ['name' => $user->name, 'email' => $user->email, 'password' => $user->password, 'super_role' => User::SUPERNONE],
            );
        }

        foreach (DB::connection('old_mysql')->table('roles')->get() as $role) {
            if ($role->name === 'Super Admin') {
                continue;
            }

            $slug = strtolower(str_replace(' ', '-', trim($role->name)));
            $slug = str_replace('company', 'contractor', $slug);
            $slug = str_replace('customer', 'client', $slug);

            Role::updateOrCreate(
                ['old_id' => $role->id],
                ['name' => $role->name, 'slug' => $slug, 'permissions' => []],
            );
        }
    }

    private function syncContractors()
    {
        foreach (DB::connection('old_mysql')->table('companies')->get() as $company) {
            Contractor::updateOrCreate(
                ['id' => $company->id],
                ['name' => $company->name],
            );
        }
    }

    private function syncSites()
    {
        foreach (MdcSite::all() as $mdcSite) {
            $site = Site::where('mdc_site_id', $mdcSite->id)->first();
            if ($site) {
                $site->update([
                    'name' => $mdcSite->site_name,
                    'contact_name' => $mdcSite->pm_first_name.' '.$mdcSite->pm_last_name,
                    'polygon' => $mdcSite->site_polygon,
                ]);
                DB::table('surveyor_site')->updateOrCreate([
                    'surveyor_id' => $this->surveyorId,
                    'site_id' => $site->id,
                ]);

            } else {
                $mdcClient = MdcClient::where('id', $mdcSite->client_id)->first();
                $client = Client::where('mdc_client_id', $mdcClient?->id)->first();
                $site = Site::create([
                    'name' => $mdcSite->site_name,
                    'mdc_site_id' => $mdcSite->id,
                    'client_id' => $client->id,
                    'contact_name' => $mdcSite->pm_first_name.' '.$mdcSite->pm_last_name,
                    'display_name' => $mdcSite->description,
                    'polygon' => $mdcSite->site_polygon,
                ]);
                DB::table('surveyor_site')->updateOrCreate([
                    'surveyor_id' => $this->surveyorId,
                    'site_id' => $site->id,
                ]);
                DB::table('contractor_site')->updateOrCreate([
                    'contractor_id' => $this->defaultContractor->id,
                    'site_id' => $site->id,
                ]);
                $address = $mdcSite->description;
                if (! $address || $address == '' || $address == 'Federal offices') {
                    $address = $mdcSite->site_name;
                }
                $address .= ', Ottawa, ON, Canada';
                $result = $this->googleGeocode($address);
                if ($result) {
                    $site->update([
                        'location' => new Point(
                            $result['location']['lat'],
                            $result['location']['lng'],
                            4326
                        ),
                        'place_id' => $result['place_id'],
                        'display_name' => $result['display_name'],
                        'formatted_address' => $result['formatted_address'],
                        'street_number' => $result['street_number'],
                        'route' => $result['route'],
                        'sublocality' => $result['sublocality'],
                        'locality' => $result['locality'],
                        'administrative_area_level_1' => $result['administrative_area_level_1'],
                        'state' => $result['state'],
                        'postal_code' => $result['postal_code'],
                        'country_code' => $result['country_code'],
                        'timezone' => $result['timezone'],
                    ]);
                } else {
                    Log::error('Geocode failed for site: '.$mdcSite->site_name, ['result' => json_encode($result)]);
                }
            }
        }
    }

    /**
     * Geocode an address via Google, returning normalized fields for your Site model.
     *
     * Requires:
     *  - Geocoding API enabled
     *  - Time Zone API enabled (optional but used for timezone)
     *
     * @return array<string,mixed>|null
     */
    private function googleGeocode(string $address): ?array
    {
        $apiKey = config('services.google.unrestrictedkey');
        if (! $apiKey) {
            Log::error('Missing GOOGLE_UNRESTRICTEDKEY (or services.google.unrestrictedkey).');

            return null;
        }

        // 1) Geocode
        $geo = Http::retry(3, 200)
            ->timeout(15)
            ->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $address,
                'key' => $apiKey,
                // If you only want Canada results, keep this:
                'components' => 'country:CA',
            ]);

        if (! $geo->ok()) {
            Log::error("Geocode HTTP error: {$geo->status()}");

            return null;
        }

        $payload = $geo->json();
        if (($payload['status'] ?? null) !== 'OK' || empty($payload['results'][0])) {
            Log::error('Geocode failed: '.json_encode([
                'status' => $payload['status'] ?? null,
                'error_message' => $payload['error_message'] ?? null,
            ]));

            return null;
        }

        $top = $payload['results'][0];

        $lat = data_get($top, 'geometry.location.lat');
        $lng = data_get($top, 'geometry.location.lng');
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        $components = $top['address_components'] ?? [];
        $get = function (string $type, bool $short = false) use ($components): ?string {
            foreach ($components as $c) {
                $types = $c['types'] ?? [];
                if (in_array($type, $types, true)) {
                    return $short ? ($c['short_name'] ?? null) : ($c['long_name'] ?? null);
                }
            }

            return null;
        };

        $displayName = $top['formatted_address'] ?? null;
        // You could build a friendlier display_name if you prefer:
        // $displayName = trim(implode(' ', array_filter([$get('street_number'), $get('route')])));

        $result = [
            'location' => ['lat' => (float) $lat, 'lng' => (float) $lng],
            'place_id' => $top['place_id'] ?? null,

            'display_name' => $displayName,
            'formatted_address' => $top['formatted_address'] ?? null,

            'street_number' => $get('street_number'),
            'route' => $get('route'),
            'sublocality' => $get('sublocality') ?? $get('sublocality_level_1'),
            'locality' => $get('locality'),
            'administrative_area_level_1' => $get('administrative_area_level_1'),
            // Your code has both admin_area_level_1 and state; often they’re the same in Canada.
            'state' => $get('administrative_area_level_1'),
            'postal_code' => $get('postal_code'),
            'country_code' => $get('country', true),
            'timezone' => null,
        ];

        // 2) Timezone (optional but you want it)
        $tz = $this->googleTimezoneFromLatLng((float) $lat, (float) $lng, $apiKey);
        if ($tz) {
            $result['timezone'] = $tz;
        }

        return $result;
    }

    private function googleTimezoneFromLatLng(float $lat, float $lng, string $apiKey): ?string
    {
        // Google Time Zone API requires a "timestamp" (seconds since epoch).
        $timestamp = time();

        $resp = Http::retry(3, 200)
            ->timeout(15)
            ->get('https://maps.googleapis.com/maps/api/timezone/json', [
                'location' => $lat.','.$lng,
                'timestamp' => $timestamp,
                'key' => $apiKey,
            ]);

        if (! $resp->ok()) {
            return null;
        }

        $data = $resp->json();
        if (($data['status'] ?? null) !== 'OK') {
            return null;
        }

        return $data['timeZoneId'] ?? null; // e.g., "America/Toronto"
    }
}
