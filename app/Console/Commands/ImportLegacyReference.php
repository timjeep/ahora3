<?php

namespace App\Console\Commands;

use App\Console\Concerns\ImportsLegacyReferenceData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportLegacyReference extends Command
{
    use ImportsLegacyReferenceData;

    protected $signature = 'legacy:import-reference {--fresh : Truncate reference tables before import; run when domain data is already cleared }';

    protected $description = 'Import countries, currencies, addresses, contractors, clients, and contractor↔client links from old_mysql';

    /** @var array<int, string> */
    protected array $legacyCountryIdToCode = [];

    /** @var array<string> */
    protected array $warnings = [];

    /** @var array<int, string> */
    protected array $clientMap = [];

    /** @var array<int, string> */
    protected array $contractorByCompany = [];

    public function handle(): int
    {
        try {
            DB::connection('old_mysql')->getPdo();
        } catch (\Throwable $e) {
            $this->error('Cannot connect to legacy database. Configure DB_OLD_* for connection old_mysql.');

            return self::FAILURE;
        }

        $legacy = DB::connection('old_mysql');

        return DB::transaction(function () use ($legacy) {
            if ($this->option('fresh')) {
                $this->truncateReferenceTables();
            }

            $this->importReferenceData($legacy);

            foreach ($this->warnings as $w) {
                $this->warn($w);
            }

            $this->info('Legacy reference import finished.');

            return self::SUCCESS;
        });
    }
}
