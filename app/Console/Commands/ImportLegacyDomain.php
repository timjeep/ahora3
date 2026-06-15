<?php

namespace App\Console\Commands;

use App\Console\Concerns\ImportsLegacyReferenceData;
use App\Models\Antenna;
use App\Models\AntennaModel;
use App\Models\FixedWirelessAccess;
use App\Models\Microwave;
use App\Models\Port;
use App\Models\Radio;
use App\Models\Site;
use App\Models\Vehicle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\Point;

class ImportLegacyDomain extends Command
{
    use ImportsLegacyReferenceData;

    protected $signature = 'legacy:import-domain {--fresh : Truncate domain and reference tables (countries preserved) before import}';

    protected $description = 'Import legacy MySQL (connection old_mysql) site topology into the new UUID schema';

    /** @var array<int, string> */
    protected array $legacyCountryIdToCode = [];

    /** @var array<int, string> */
    protected array $antennaModelMap = [];

    /** @var array<int, string> */
    protected array $siteMap = [];

    /** @var array<int, string> */
    protected array $clientMap = [];

    /** @var array<int, string> */
    protected array $antennaMap = [];

    /** @var array<int, string> */
    protected array $microwaveMap = [];

    /** @var array<string> */
    protected array $warnings = [];

    /** @var array<int, string> */
    protected array $contractorByCompany = [];

    public function handle(): int
    {
        $connectionName = 'old_mysql';

        try {
            DB::connection($connectionName)->getPdo();
        } catch (\Throwable $e) {
            $this->error('Cannot connect to legacy database. Configure DB_OLD_DATABASE / DB_OLD_USERNAME / DB_OLD_PASSWORD (connection old_mysql).');

            return self::FAILURE;
        }

        $legacy = DB::connection($connectionName);

        return DB::transaction(function () use ($legacy) {
            if ($this->option('fresh')) {
                $this->truncateDomainTables();
                $this->truncateReferenceTables();
            }

            $this->antennaModelMap = [];
            $this->siteMap = [];
            $this->clientMap = [];
            $this->antennaMap = [];
            $this->microwaveMap = [];
            $this->warnings = [];

            $this->importReferenceData($legacy);
            $this->importAntennaModels($legacy);
            $this->importSites($legacy);
            $this->importClientSite($legacy);
            $this->importAntennas($legacy);
            $this->importPorts($legacy);
            $this->importRadios($legacy);
            $this->importMicrowaves($legacy);
            $this->importMicrowaveFarends($legacy);
            $this->importFixedWirelessAccess($legacy);
            $this->importVehicles($legacy);

            foreach ($this->warnings as $w) {
                $this->warn($w);
            }

            $this->info('Legacy domain import finished.');

            return self::SUCCESS;
        });
    }

    protected function truncateDomainTables(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }
        foreach ([
            'vehicles',
            'fixed_wireless_access',
            'microwave_farends',
            'microwaves',
            'radios',
            'ports',
            'antennas',
            'client_site',
            'sites',
            'antenna_models',
        ] as $table) {
            DB::table($table)->truncate();
        }
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        $this->info('Truncated domain tables.');
    }

    protected function importAntennaModels($legacy): void
    {
        foreach ($legacy->table('antenna_models')->orderBy('id')->get() as $row) {
            $model = AntennaModel::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'name' => $row->name,
                    'manufacturer' => $row->manufacturer,
                    'ports' => (int) $row->ports,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );

            $this->antennaModelMap[(int) $row->id] = $model->id;
        }
    }

    protected function importSites($legacy): void
    {
        foreach ($legacy->table('sites')->orderBy('id')->get() as $row) {
            $contractorId = $this->contractorByCompany[(int) $row->company_id] ?? null;
            if ($contractorId === null) {
                $this->warnings[] = "Site legacy id {$row->id}: no contractor with old_company_id {$row->company_id}; skipped.";

                continue;
            }

            $countryCode = null;
            if ($row->country_id !== null) {
                $countryCode = $this->legacyCountryIdToCode[(int) $row->country_id] ?? null;
                if ($countryCode === null) {
                    $this->warnings[] = "Site legacy id {$row->id}: unknown legacy country_id {$row->country_id}; country_code left null.";
                }
            }

            $location = null;
            if ($row->latitude !== null && $row->longitude !== null) {
                $location = new Point((float) $row->latitude, (float) $row->longitude, 4326);
            }

            $legacySiteId = (int) $row->id;
            $baseIdentifier = (string) $row->identifier;
            $identifier = $baseIdentifier;

            $predecessor = Site::withTrashed()
                ->where('contractor_id', $contractorId)
                ->where('identifier', $baseIdentifier)
                ->whereNotNull('legacy_id')
                ->where('legacy_id', '<', $legacySiteId)
                ->orderBy('legacy_id')
                ->first();

            if ($predecessor !== null) {
                $this->siteMap[$legacySiteId] = $predecessor->id;

                continue;
            }

            if (Site::withTrashed()
                ->where('contractor_id', $contractorId)
                ->where('identifier', $identifier)
                ->where(function ($q) use ($legacySiteId) {
                    $q->where('legacy_id', '<>', $legacySiteId)
                        ->orWhereNull('legacy_id');
                })
                ->exists()
            ) {
                $identifier = $baseIdentifier.'-L'.$legacySiteId;
                $this->warnings[] = "Site legacy id {$legacySiteId}: identifier {$baseIdentifier} already used for this contractor; stored as {$identifier}.";
            }

            $site = Site::withTrashed()->updateOrCreate(
                ['legacy_id' => $legacySiteId],
                [
                    'contractor_id' => $contractorId,
                    'identifier' => $identifier,
                    'name' => $row->name,
                    'country_code' => $countryCode,
                    'island' => $row->island,
                    'location' => $location,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]
            );

            if ($row->deleted_at) {
                if (! $site->trashed()) {
                    $site->delete();
                }
            } elseif ($site->trashed()) {
                $site->restore();
            }

            $this->siteMap[$legacySiteId] = $site->id;
        }
    }

    protected function importClientSite($legacy): void
    {
        foreach ($legacy->table('customer_site')->get() as $row) {
            $clientId = $this->clientMap[(int) $row->customer_id] ?? null;
            $siteId = $this->siteMap[(int) $row->site_id] ?? null;

            if ($clientId === null || $siteId === null) {
                $this->warnings[] = 'customer_site row skipped (missing client or site mapping): customer '.$row->customer_id.', site '.$row->site_id;

                continue;
            }

            DB::table('client_site')->updateOrInsert(
                ['client_id' => $clientId, 'site_id' => $siteId],
                ['owner' => (int) $row->owner]
            );
        }
    }

    protected function importAntennas($legacy): void
    {
        foreach ($legacy->table('antennas')->orderBy('id')->get() as $row) {
            $siteId = $this->siteMap[(int) $row->site_id] ?? null;
            if ($siteId === null) {
                $this->warnings[] = "Antenna legacy id {$row->id}: site {$row->site_id} not imported; skipped.";

                continue;
            }

            $clientId = null;
            if ($row->customer_id !== null) {
                $clientId = $this->clientMap[(int) $row->customer_id] ?? null;
                if ($clientId === null) {
                    $this->warnings[] = "Antenna legacy id {$row->id}: client old_customer_id {$row->customer_id} missing.";
                }
            }

            $antennaModelId = null;
            if ($row->antenna_model_id !== null) {
                $antennaModelId = $this->antennaModelMap[(int) $row->antenna_model_id] ?? null;
                if ($antennaModelId === null) {
                    $this->warnings[] = "Antenna legacy id {$row->id}: antenna_model {$row->antenna_model_id} missing.";
                }
            }

            $antenna = Antenna::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'site_id' => $siteId,
                    'client_id' => $clientId,
                    'antenna_model_id' => $antennaModelId,
                    'antenna_order' => $row->antenna_order,
                    'identifier' => $row->identifier,
                    'generation' => $row->generation,
                    'height' => (float) $row->height,
                    'azimuth' => (float) $row->azimuth,
                    'sector' => (string) $row->sector,
                    'mdt' => (float) $row->mdt,
                    'status' => (int) $row->status,
                    'model' => $row->model,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );

            $this->antennaMap[(int) $row->id] = $antenna->id;
        }
    }

    protected function importPorts($legacy): void
    {
        foreach ($legacy->table('ports')->orderBy('id')->get() as $row) {
            $antennaId = $this->antennaMap[(int) $row->antenna_id] ?? null;
            if ($antennaId === null) {
                $this->warnings[] = "Port legacy id {$row->id}: antenna {$row->antenna_id} missing; skipped.";

                continue;
            }

            Port::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'antenna_id' => $antennaId,
                    'identifier' => $row->identifier,
                    'generation' => $row->generation,
                    'technology' => $row->technology,
                    'edt' => (int) $row->edt,
                    'status' => (int) $row->status,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );
        }
    }

    protected function importRadios($legacy): void
    {
        foreach ($legacy->table('radios')->orderBy('id')->get() as $row) {
            $antennaId = $this->antennaMap[(int) $row->antenna_id] ?? null;
            if ($antennaId === null) {
                $this->warnings[] = "Radio legacy id {$row->id}: antenna {$row->antenna_id} missing; skipped.";

                continue;
            }

            Radio::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'antenna_id' => $antennaId,
                    'status' => (int) $row->status,
                    'generation' => $row->generation,
                    'technology' => $row->technology,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );
        }
    }

    protected function importMicrowaves($legacy): void
    {
        foreach ($legacy->table('microwaves')->orderBy('id')->get() as $row) {
            $siteId = $this->siteMap[(int) $row->site_id] ?? null;
            $clientId = $this->clientMap[(int) $row->customer_id] ?? null;

            if ($siteId === null || $clientId === null) {
                $this->warnings[] = "Microwave legacy id {$row->id}: missing site or client mapping; skipped.";

                continue;
            }

            $mw = Microwave::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'site_id' => $siteId,
                    'client_id' => $clientId,
                    'identifier' => $row->identifier,
                    'status' => (int) $row->status,
                    'microwave_order' => $row->microwave_order,
                    'model' => $row->model,
                    'height' => $row->height !== null ? (int) $row->height : null,
                    'txlinetype' => $row->txlinetype,
                    'txlinelength' => $row->txlinelength !== null ? (int) $row->txlinelength : null,
                    'size' => $row->size !== null ? (int) $row->size : null,
                    'polarization' => $row->polarization !== null ? (int) $row->polarization : null,
                    'azimuth' => $row->azimuth !== null ? (int) $row->azimuth : null,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );

            $this->microwaveMap[(int) $row->id] = $mw->id;
        }
    }

    protected function importMicrowaveFarends($legacy): void
    {
        foreach ($legacy->table('microwave_farends')->get() as $row) {
            $u1 = $this->microwaveMap[(int) $row->microwave1_id] ?? null;
            $u2 = $this->microwaveMap[(int) $row->microwave2_id] ?? null;

            if ($u1 === null || $u2 === null) {
                $this->warnings[] = 'microwave_farends row skipped: '.$row->microwave1_id.' / '.$row->microwave2_id;

                continue;
            }

            DB::table('microwave_farends')->updateOrInsert(
                ['microwave1_id' => $u1, 'microwave2_id' => $u2],
                []
            );
        }

        foreach ($legacy->table('microwaves')->whereNotNull('farend_microwave_id')->get() as $row) {
            $u1 = $this->microwaveMap[(int) $row->id] ?? null;
            $u2 = $this->microwaveMap[(int) $row->farend_microwave_id] ?? null;

            if ($u1 === null || $u2 === null) {
                continue;
            }

            DB::table('microwave_farends')->updateOrInsert(
                ['microwave1_id' => $u1, 'microwave2_id' => $u2],
                []
            );
        }
    }

    protected function importFixedWirelessAccess($legacy): void
    {
        foreach ($legacy->table('fw_antennas')->orderBy('id')->get() as $row) {
            $siteId = $this->siteMap[(int) $row->site_id] ?? null;
            $clientId = $this->clientMap[(int) $row->customer_id] ?? null;

            if ($siteId === null || $clientId === null) {
                $this->warnings[] = "Fixed Wireless Access (FWA) installation legacy id {$row->id}: missing site or client; skipped.";

                continue;
            }

            FixedWirelessAccess::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'site_id' => $siteId,
                    'client_id' => $clientId,
                    'status' => (int) $row->status,
                    'identifier' => $row->identifier,
                    'sector' => (int) $row->sector,
                    'frequency' => $row->frequency,
                    'dlul_ratio' => $row->dlul_ratio,
                    'range' => $row->range,
                    'bn_model' => $row->bn_model,
                    'carrier0' => $row->carrier0,
                    'carrier1' => $row->carrier1,
                    'bandwidth' => $row->bandwidth,
                    'height' => $row->height,
                    'tilt' => $row->tilt,
                    'azimuth' => $row->azimuth,
                    'link' => $row->link,
                    'capacity' => $row->capacity,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );
        }
    }

    protected function importVehicles($legacy): void
    {
        foreach ($legacy->table('vehicles')->orderBy('id')->get() as $row) {
            $contractorId = $this->contractorByCompany[(int) $row->company_id] ?? null;
            if ($contractorId === null) {
                $this->warnings[] = "Vehicle legacy id {$row->id}: contractor for company {$row->company_id} missing; skipped.";

                continue;
            }

            Vehicle::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'contractor_id' => $contractorId,
                    'user_id' => null,
                    'status' => (int) $row->status,
                    'name' => $row->name,
                    'licence' => $row->licence,
                    'year' => $row->year,
                    'engine' => $row->engine,
                    'insurance_expires' => $row->insurance_expires,
                    'insurer' => $row->insurer,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );
        }
    }
}
