<?php

namespace App\Console\Concerns;

use App\Models\Address;
use App\Models\Client;
use App\Models\Contractor;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Legacy\Field;
use Illuminate\Support\Facades\DB;

trait ImportsLegacyReferenceData
{
    /** ISO 3166-1 alpha-3 → alpha-2 (full list). */
    protected static function iso3166Alpha3ToAlpha2Map(): array
    {
        static $map;

        return $map ??= require base_path('app/Support/iso3166_alpha3_to_alpha2.php');
    }

    /**
     * Resolve a 2-letter ISO code from legacy `countries.code` (alpha-2, alpha-3, or junk).
     * Uses ISO user-assigned code ZZ when nothing else matches so FK chains keep working.
     */
    protected function resolveLegacyCountryAlpha2(object $row): string
    {
        $raw = isset($row->code) ? trim((string) $row->code) : '';
        $upper = strtoupper($raw);

        if ($upper !== '' && strlen($upper) === 2 && ctype_alpha($upper)) {
            return $upper;
        }

        if ($upper !== '' && strlen($upper) === 3 && ctype_alpha($upper)) {
            $alpha2 = self::iso3166Alpha3ToAlpha2Map()[$upper] ?? null;
            if ($alpha2 !== null) {
                return $alpha2;
            }
        }

        $this->warnings[] = sprintf(
            'Legacy country id %d (%s): code %s could not be mapped to ISO 3166-1 alpha-2; using ZZ.',
            (int) $row->id,
            (string) ($row->name ?? ''),
            json_encode($row->code ?? null)
        );

        return 'ZZ';
    }

    protected function importCountries($legacy): void
    {
        $this->legacyCountryIdToCode = [];

        foreach ($legacy->table('countries')->orderBy('id')->get() as $row) {
            $code = $this->resolveLegacyCountryAlpha2($row);

            Country::query()->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $row->name ?? 'Unknown',
                    'units' => null,
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $this->legacyCountryIdToCode[(int) $row->id] = $code;
        }
    }

    /** @var array<int, string> */
    protected array $legacyCurrencyIdToUuid = [];

    /** @var array<int, string> */
    protected array $legacyAddressIdToUuid = [];

    protected function importReferenceData($legacy): void
    {
        $this->importCountries($legacy);
        $this->importCurrencies($legacy);
        $this->importAddresses($legacy);
        $this->importContractorsFromCompanies($legacy);
        $this->importClientsFromCustomers($legacy);
        $this->importContractorClientRelationships($legacy);
        $this->rebuildContractorAndClientMapsFromDatabase();
    }

    protected function importCurrencies($legacy): void
    {
        $this->legacyCurrencyIdToUuid = [];

        foreach ($legacy->table('currencies')->orderBy('id')->get() as $row) {
            $currency = Currency::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'name' => $row->name,
                    'symbol' => $row->symbol,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]
            );

            $this->legacyCurrencyIdToUuid[(int) $row->id] = $currency->id;
        }
    }

    protected function importAddresses($legacy): void
    {
        $this->legacyAddressIdToUuid = [];

        foreach ($legacy->table('addresses')->orderBy('id')->get() as $row) {
            $legacyCountryId = data_get($row, 'country_id');
            if ($legacyCountryId === null || $legacyCountryId === '') {
                $countryCode = null;
            } else {
                $countryCode = $this->legacyCountryIdToCode[(int) $legacyCountryId] ?? null;
            }

            if ($legacyCountryId !== null && $legacyCountryId !== '' && $countryCode === null) {
                $this->warnings[] = "Address legacy id {$row->id}: unknown country_id {$legacyCountryId}; skipped.";

                continue;
            }

            $address = Address::query()->updateOrCreate(
                ['legacy_id' => (int) $row->id],
                [
                    'street1' => $row->street1,
                    'street2' => $row->street2,
                    'city' => $row->city,
                    'state' => $row->state,
                    'postal_code' => $row->postal_code,
                    'country_code' => $countryCode,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]
            );

            $this->legacyAddressIdToUuid[(int) $row->id] = $address->id;
        }
    }

    protected function importContractorsFromCompanies($legacy): void
    {
        foreach ($legacy->table('companies')->orderBy('id')->get() as $row) {
            $billingLegacyId = data_get($row, 'billing_address_id');
            $shippingLegacyId = data_get($row, 'shipping_address_id');

            $billingId = $billingLegacyId
                ? ($this->legacyAddressIdToUuid[(int) $billingLegacyId] ?? null)
                : null;
            $shippingId = $shippingLegacyId
                ? ($this->legacyAddressIdToUuid[(int) $shippingLegacyId] ?? null)
                : null;

            if ($billingLegacyId && $billingId === null) {
                $this->warnings[] = "Company legacy id {$row->id}: billing_address_id {$billingLegacyId} not imported.";
            }
            if ($shippingLegacyId && $shippingId === null) {
                $this->warnings[] = "Company legacy id {$row->id}: shipping_address_id {$shippingLegacyId} not imported.";
            }

            $countryCode = data_get($row, 'country_id')
                ? ($this->legacyCountryIdToCode[(int) data_get($row, 'country_id')] ?? null)
                : null;

            $legacyCurrencyId = data_get($row, 'currency_id');
            $currencyId = $legacyCurrencyId !== null && $legacyCurrencyId !== ''
                ? ($this->legacyCurrencyIdToUuid[(int) $legacyCurrencyId] ?? null)
                : null;

            $units = (int) $row->units === Field::UNITS_SAE ? 'sae' : 'metric';

            Contractor::query()->updateOrCreate(
                ['old_company_id' => (int) $row->id],
                [
                    'name' => $row->name,
                    'active' => (bool) $row->active,
                    'url' => $row->url,
                    'domain' => $row->domain,
                    'domain2' => $row->domain2,
                    'slug' => $row->slug,
                    's3' => $row->s3,
                    'logo' => null,
                    'favicon' => null,
                    'email' => $row->email,
                    'telephone' => $row->telephone,
                    'country_code' => $countryCode,
                    'currency_id' => $currencyId,
                    'billing_address_id' => $billingId,
                    'shipping_address_id' => $shippingId,
                    'business_number' => $row->business_number,
                    'tax_number' => $row->tax_number,
                    'certification_id' => $row->certification_id,
                    'google_apikey' => $row->google_apikey,
                    'google_analytics' => $row->google_analytics,
                    'mail_host' => $row->mail_host,
                    'mail_username' => $row->mail_username,
                    'mail_password' => $row->mail_password,
                    'mail_address' => $row->mail_address,
                    'mail_name' => $row->mail_name,
                    'admin_email' => $row->admin_email,
                    'accounts_email' => $row->accounts_email,
                    'background_color' => data_get($row, 'background_color'),
                    'logo_legacy_media_id' => data_get($row, 'logo_id'),
                    'favicon_legacy_media_id' => data_get($row, 'favicon_id'),
                    'letterhead_top_legacy_media_id' => data_get($row, 'letterhead_top_id'),
                    'letterhead_bottom_legacy_media_id' => data_get($row, 'letterhead_bottom_id'),
                    'units' => $units,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );
        }
    }

    protected function importClientsFromCustomers($legacy): void
    {
        foreach ($legacy->table('customers')->orderBy('id')->get() as $row) {
            $billingLegacyId = data_get($row, 'billing_address_id');
            $shippingLegacyId = data_get($row, 'shipping_address_id');

            $billingId = $billingLegacyId
                ? ($this->legacyAddressIdToUuid[(int) $billingLegacyId] ?? null)
                : null;
            $shippingId = $shippingLegacyId
                ? ($this->legacyAddressIdToUuid[(int) $shippingLegacyId] ?? null)
                : null;

            $countryCode = data_get($row, 'country_id')
                ? ($this->legacyCountryIdToCode[(int) data_get($row, 'country_id')] ?? null)
                : null;

            $legacyCurrencyId = data_get($row, 'currency_id');
            $currencyId = $legacyCurrencyId !== null && $legacyCurrencyId !== ''
                ? ($this->legacyCurrencyIdToUuid[(int) $legacyCurrencyId] ?? null)
                : null;

            $units = (int) $row->units === Field::UNITS_SAE ? 'sae' : 'metric';

            Client::query()->updateOrCreate(
                ['old_customer_id' => (int) $row->id],
                [
                    'name' => $row->name,
                    'long_name' => data_get($row, 'long_name'),
                    'slug' => $row->slug,
                    'email' => $row->email,
                    'telephone' => $row->telephone,
                    'country_code' => $countryCode,
                    'currency_id' => $currencyId,
                    'billing_address_id' => $billingId,
                    'shipping_address_id' => $shippingId,
                    'logo' => null,
                    'logo_legacy_media_id' => data_get($row, 'logo_id'),
                    'units' => $units,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                    'deleted_at' => $row->deleted_at,
                ]
            );
        }
    }

    protected function importContractorClientRelationships($legacy): void
    {
        $this->rebuildContractorAndClientMapsFromDatabase();

        foreach ($legacy->table('customers')->orderBy('id')->get() as $row) {
            $contractorId = $this->contractorByCompany[(int) $row->company_id] ?? null;
            $clientId = $this->clientMap[(int) $row->id] ?? null;

            if ($contractorId === null || $clientId === null) {
                $this->warnings[] = "contractor_client skipped for customer legacy id {$row->id}: missing contractor or client UUID.";

                continue;
            }

            DB::table('contractor_client')->updateOrInsert(
                [
                    'contractor_id' => $contractorId,
                    'client_id' => $clientId,
                ],
                [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    protected function rebuildContractorAndClientMapsFromDatabase(): void
    {
        $this->clientMap = [];
        $this->contractorByCompany = [];

        foreach (Client::query()->whereNotNull('old_customer_id')->get() as $client) {
            $this->clientMap[(int) $client->old_customer_id] = $client->id;
        }

        foreach (Contractor::query()->whereNotNull('old_company_id')->get() as $contractor) {
            $this->contractorByCompany[(int) $contractor->old_company_id] = $contractor->id;
        }
    }

    protected function truncateReferenceTables(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }

        DB::table('contractor_client')->truncate();
        DB::table('clients')->truncate();
        DB::table('contractors')->truncate();
        DB::table('addresses')->truncate();
        DB::table('currencies')->truncate();

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->info('Truncated reference tables (contractors, clients, addresses, currencies, pivot).');
    }
}
