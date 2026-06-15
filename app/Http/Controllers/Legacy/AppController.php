<?php

namespace App\Http\Controllers;

use App\Http\Traits\AppVersion;
use App\Models\Address;
use App\Models\Antenna;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Job;
use App\Models\Legacy\FixedWirelessAccess;
use App\Models\Legacy\Site;
use App\Models\Media;
use App\Models\Microwave;
use App\Models\Port;
use App\Models\Radio;
use App\Models\Report;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AppController extends Controller
{
    use AppVersion;

    public function addressView(Request $request, int $address_id)
    {
        if (! Auth::user()->can('company info read')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $address = Address::where('id', $address_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($address)) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No address_id='.$address_id], 422);
        }

        return response()->json(['pass' => true, 'address' => $address->apiAddressInfo()]);
    }

    public function addressUpdate(Request $request, int $address_id)
    {
        if (! Auth::user()->can('company info write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $address = Address::where('id', $address_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($address)) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No address_id='.$address_id], 422);
        }

        return response()->json(['pass' => true, 'address' => $address->apiAddressInfo()]);
    }

    public function addressDelete(Request $request, int $address_id)
    {
        if (! Auth::user()->can('company info write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $address = Address::where('id', $address_id)->whereRelation('companies', 'companies.id', config('company.id'))->first();
        if (empty($address)) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No address_id='.$address_id], 422);
        }

        $address->delete();

        return response()->json(['pass' => true]);
    }

    public function customerList()
    {
        if (! Auth::user()->can('company client read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $customers = [];
        foreach (Customer::where('company_id', config('company.id'))->get() as $customer) {
            if ($customer->logo) {
                $logo = $customer->logo->image(Media::MEDIASCALE_100, 'png', false);
            } else {
                $logo = null;
            }

            $customers[] = $customer->apiCustomerInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'customers' => $customers])->getContent();
        } else {
            return response()->json(['pass' => true, 'customers' => $customers]);
        }
    }

    public function customerView(int $customer_id)
    {
        if (! Auth::user()->can('company client read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $customer = Customer::find($customer_id);
        if (! $customer) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'customer' => $customer->apiCustomerInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'customer' => $customer->apiCustomerInfo()]);
        }
    }

    public function customerAdd(Request $request)
    {
        return $this->customerUpdate($request, 0);
    }

    public function customerUpdate(Request $request, int $customer_id)
    {
        if (! Auth::user()->can('company client write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        if ($customer_id) {
            $customer = Customer::find($customer_id);
            if (! $customer) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id], 422);
                }
            }
        } else {
            $customer = new Customer;
            $customer->company_id = config('company.id');
        }

        if (request()->has('name')) {
            $name = trim(request()->input('name'));
            $customer->name = $name;
        } elseif (empty($customer->name)) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'The customer name is required'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'The customer name is required'], 422);
            }
        }

        if (request()->has('slug')) {
            $slug = trim(request()->input('slug'));
            $customer->slug = Str::slug($slug);
        } elseif (empty($customer->slug)) {
            $customer->slug = Str::slug($customer->name);
        }

        if (request()->has('email')) {
            $email = trim(request()->input('email'));
            $customer->email = $email;
        }

        if (request()->has('telephone')) {
            $telephone = trim(request()->input('telephone'));
            $customer->telephone = $telephone;
        }

        if (isset($_FILES) && ! empty($_FILES)) {
            $file = $request->file('logo');
            if ($file) {
                if (! $customer->id) {// Need to have a saved customer to put the media (logo) against
                    try {
                        $customer->save();
                    } catch (Exception $e) {
                        return response()->json(['pass' => false, 'error' => $e->getMessage()]);
                    }
                }

                $media = new Media;
                $media->put_customer_logo($customer->id, $file);
                $customer->logo_id = $media->id;
            }
        }

        try {
            $customer->save();
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => $e->getMessage()]);
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'customer' => $customer->apiCustomerInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'customer' => $customer->apiCustomerInfo()]);
        }
    }

    public function customerDelete(int $customer_id)
    {
        if (! Auth::user()->can('company client write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $customer = Customer::find($customer_id);
        if (! $customer) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id], 422);
            }
        }

        try {
            $customer->delete();
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => $e->getMessage()], 422);
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function siteList(Request $request)
    {
        Log::info('AppController::siteList');
        if (! Auth::user()->can('company site read') && ! Auth::user()->can('client client-site read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'offset' => ['integer'],
            'limit' => ['integer'],
            'geofence' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $query = Site::where('company_id', config('company.id'));

        if ($request->has('geofence')) {
            try {
                $geofence = json_decode($request->geofence);
                if (! isset($geofence->latitude) || ! isset($geofence->longitude) || ! isset($geofence->radius)) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'Geofence requires "latitude", "longitude" & "radius" parameters'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'Geofence requires "latitude", "longitude" & "radius" parameters'], 422);
                    }
                }
                $query->geofence(floatval($geofence->latitude), floatval($geofence->longitude), 0, floatval($geofence->radius));
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()], 422);
                }
            }
        }

        $sites = $query->get();

        $siteList = [];
        foreach ($sites as $site) {
            $siteList[] = $site->apiSiteInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'sites' => $siteList])->getContent();
        } else {
            return response()->json(['pass' => true, 'sites' => $siteList]);
        }
    }

    public function siteCustomerList(int $customer_id)
    {
        if (! Auth::user()->can('company site read') && ! Auth::user()->can('client client-site read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $customer = Customer::find($customer_id);
        if (! $customer) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown customer_id='.$customer_id], 422);
            }
        }

        $sites = $customer->sites;

        $siteList = [];
        foreach ($sites as $site) {
            $siteList[] = $site->apiSiteInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'sites' => $siteList])->getContent();
        } else {
            return response()->json(['pass' => true, 'sites' => $siteList]);
        }
    }

    public function siteView(Request $request, int $site_id, int $customer_id)
    {
        if (! Auth::user()->can('company site read') && ! Auth::user()->can('client client-site read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        $site = Site::find($site_id);
        if (! $site) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No site_id='.$site_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No site_id='.$site_id], 422);
            }
        }
        $customer = Customer::find($customer_id);
        if (! $customer) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No customer_id='.$customer_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No customer_id='.$customer_id], 422);
            }
        }

        $siteInfo = $site->apiSiteInfo();

        $antennas = [];
        foreach ($site->customerAntennas($customer_id) as $antenna) {
            $antennas[] = $antenna->apiAntennaInfo();
        }
        $siteInfo['antennas'] = $antennas;

        $microwaves = [];
        foreach ($site->customerMicrowaves($customer_id) as $microwave) {
            $microwaves[] = $microwave->apiMicrowaveInfo();
        }
        $siteInfo['microwaves'] = $microwaves;

        $fixedWirelessAccess = [];
        foreach ($site->customerFixedWirelessAccess($customer_id) as $installation) {
            $fixedWirelessAccess[] = $this->fixedWirelessAccessSummary($installation);
        }
        $siteInfo['fixed_wireless_access'] = $fixedWirelessAccess;

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'site' => $siteInfo])->getContent();
        } else {
            return response()->json(['pass' => true, 'site' => $siteInfo]);
        }
    }

    public function siteAdd(Request $request)
    {
        return $this->siteUpdate($request, 0);
    }

    public function siteUpdate(Request $request, int $site_id)
    {
        Log::info('AppController::siteUpdate', ['request' => $request->all(), 'site_id' => $site_id]);
        if (! Auth::user()->can('company site write') && ! Auth::user()->can('client client-site write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        if (! $site_id) {
            $validator = Validator::make($request->all(), [
                'identifier' => ['required'],
                'name' => ['required'],
                'owner_id' => ['required', 'integer'],
            ]);

            if ($validator->fails()) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
                }
            }
        }

        if ($site_id) {
            $site = Site::find($site_id);
            if (empty($site)) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid site_id='.$site_id])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid site_id='.$site_id], 422);
                }
            }
        } else {
            $site = new Site;
            $site->company_id = config('company.id');
        }

        if (request()->has('identifier')) {
            $site->identifier = request()->input('identifier');
        }
        if (request()->has('name')) {
            $site->name = request()->input('name');
        }
        if (request()->has('island')) {
            $site->island = request()->input('island');
        }
        if (request()->has('latitude')) {
            $site->latitude = floatval(request()->input('latitude'));
        }
        if (request()->has('longitude')) {
            $site->longitude = floatval(request()->input('longitude'));
        }
        if (request()->has('country')) {
            $countryName = trim(request()->input('country'));
            $country = Country::where('name', 'LIKE', $countryName)->first();
            if ($country) {
                $site->country_id = $country->id;
            } else {
                Log::info('AppController::siteUpdate -- Creating country='.$countryName);
                $country = Country::create(['name' => $countryName]);
                $site->country_id = $country->id;
            }
        }
        if (request()->has('owner_id')) {
            $owner_id = intval(request()->input('owner_id'));
        }
        if (request()->has('colocate_ids')) {
            $colocate_ids = request()->input('colocate_ids');
            if (empty($colocate_ids)) {
                $colocate_ids = [];
            } elseif (! is_array($colocate_ids)) {
                try {
                    $colocate_ids = explode(',', $colocate_ids);
                } catch (Exception $e) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Invalid colocate_ids'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Invalid colocate_ids'], 422);
                    }
                }
            }
        }

        try {
            $site->save();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Could not save Site. '.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Could not save Site. '.$e->getMessage()], 422);
            }
        }

        if ((isset($owner_id) && ($owner_id != $site->owner_id())) || (isset($colocate_ids) && ($colocate_ids != $site->colocate_ids()))) {
            if (! isset($owner_id)) {
                $owner_id = $site->owner_id();
            }
            if (! isset($colocate_ids)) {
                $colocate_ids = $site->colocate_ids();
            }
            $site->customers()->detach();
            $site->customers()->attach($owner_id, ['owner' => CustomerSite::OWNER_MAIN]);
            foreach ($colocate_ids as $customer_id) {
                if ($owner_id != $customer_id) {
                    $site->customers()->attach($customer_id, ['owner' => CustomerSite::OWNER_SECONDARY]);
                }
            }
            $site->load('customers');
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'site' => $site->apiSiteInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'site' => $site->apiSiteInfo()]);
        }
    }

    public function siteDelete(Request $request, int $site_id)
    {
        if (! Auth::user()->can('company site write') && ! Auth::user()->can('client client-site write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        $site = Site::find($site_id);
        if (! $site) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid site_id='.$site_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid site_id='.$site_id], 422);
            }
        }

        try {
            $site->delete();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Could not delete site_id='.$site_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Could not delete site_id='.$site_id], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function antennaAdd(Request $request)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $validator = Validator::make($request->all(), [
            'site_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
        ]);

        if ($validator->fails()) {
            return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
        }

        $antenna = new Antenna;
        $antenna->site_id = intval(request()->input('site_id'));
        $antenna->customer_id = intval(request()->input('customer_id'));
        $antenna->status = Antenna::STATUS_TECHADD;

        if (request()->has('identifier')) {
            $antenna->identifier = request()->input('identifier');
        } else {
            $antenna->identifier = '';
        }
        if (request()->has('sector')) {
            $antenna->sector = request()->input('sector');
        } else {
            $antenna->sector = '';
        }
        if (request()->has('height')) {
            $antenna->height = intval(request()->input('height'));
        } else {
            $antenna->height = 0;
        }
        if (request()->has('azimuth')) {
            $antenna->azimuth = floatval(request()->input('azimuth'));
        } else {
            $antenna->azimuth = 0;
        }
        if (request()->has('mdt')) {
            $antenna->mdt = intval(request()->input('mdt'));
        } else {
            $antenna->mdt = 0;
        }

        try {
            $site = Site::findorFail($antenna->site_id);
            $customer = Customer::findOrFail($antenna->customer_id);

            $antenna->antenna_order = Antenna::nextOrder($antenna->site_id, $antenna->customer_id);
            $antenna->save();

            return response()->json(['pass' => true, 'antenna' => ['id' => $antenna->id, 'site_id' => $antenna->site_id, 'customer_id' => $antenna->customer_id, 'sector' => $antenna->sector, 'height' => $antenna->height, 'azimuth' => $antenna->azimuth, 'mdt' => $antenna->mdt]]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }

    public function antennaUpdate($antenna_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $antenna = Antenna::find($antenna_id);
        if (! $antenna) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No antenna_id='.$antenna_id], 422);
        }

        if (request()->has('sector')) {
            $antenna->sector = request()->input('sector');
        }
        if (request()->has('height')) {
            $antenna->height = intval(request()->input('height'));
        }
        if (request()->has('azimuth')) {
            $antenna->azimuth = floatval(request()->input('azimuth'));
        }
        if (request()->has('mdt')) {
            $antenna->mdt = intval(request()->input('mdt'));
        }

        try {
            $antenna->save();

            return response()->json(['pass' => true, 'antenna' => ['id' => $antenna->id, 'site_id' => $antenna->site_id, 'customer_id' => $antenna->customer_id, 'sector' => $antenna->sector, 'height' => $antenna->height, 'azimuth' => $antenna->azimuth, 'mdt' => $antenna->mdt]]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }

    public function antennaMove($antenna_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        if (! request()->has('order')) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }

        $order = intval(request()->input('order'));

        try {
            $antenna = Antenna::findOrFail($antenna_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No antenna_id='.$antenna_id], 422);
        }

        try {
            $antenna->move($order);

            return response()->json(['pass' => true]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }

    public function antennaDelete($antenna_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $antenna = Antenna::findOrFail($antenna_id);

            $antenna->delete();

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No antenna_id='.$antenna_id], 422);
        }

        return response()->json(['pass' => true]);
    }

    public function portAdd()
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        if (! request()->has('antenna_id')) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }

        $port = new Port;
        $port->antenna_id = intval(request()->input('antenna_id'));
        $port->status = Port::STATUS_TECHADD;

        if (request()->has('identifier')) {
            $port->identifier = request()->input('identifier');
        } else {
            $port->identifier = '';
        }
        if (request()->has('mapping')) {
            $mapping = request()->input('mapping');
            if (isset(Port::$techBackMappings[$mapping])) {
                $port->generation = Port::$techBackMappings[$mapping]['generation'];
                $port->technology = Port::$techBackMappings[$mapping]['technology'];
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters']);
            }
        }
        if (request()->has('edt')) {
            $port->edt = intval(request()->input('edt'));
        } else {
            $port->edt = 0;
        }

        try {
            $antenna = Antenna::findOrFail($port->antenna_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No antenna_id='.$port->antenna_id], 422);
        }

        try {
            $port->save();

            return response()->json(['pass' => true, 'port' => ['id' => $port->id, 'identifier' => $port->identifier, 'generation' => $port->generation, 'technology' => $port->technology, 'edt' => $port->edt]]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }

    public function portUpdate($port_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $port = Port::findOrFail($port_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No port_id='.$port_id], 422);
        }
        if (request()->has('identifier')) {
            $port->identifier = request()->input('identifier');
        }
        if (request()->has('mapping')) {
            $mapping = request()->input('mapping');
            if (isset(Port::$techBackMappings[$mapping])) {
                $port->generation = Port::$techBackMappings[$mapping]['generation'];
                $port->technology = Port::$techBackMappings[$mapping]['technology'];
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
            }
        }
        if (request()->has('edt')) {
            $port->edt = intval(request()->input('edt'));
        }

        try {
            $port->save();

            return response()->json(['pass' => true, 'port' => ['id' => $port->id, 'identifier' => $port->identifier, 'generation' => $port->generation, 'technology' => $port->technology, 'edt' => $port->edt]]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }
    /*
        public function portMove($port_id)
        {
            if(!Auth::user()->can('api write')){
                return response()->json(['pass'=>false,'error'=>'No Permissions']);
            }

            if(!request()->has('order')){
                return response()->json(['pass'=>false,'error'=>'Invalid Parameters']);
            }

            $order = intval(request()->input('order'));

            try{
                $port = Port::findOrFail($port_id);
            } catch (Exception $e){
                return response()->json(['pass'=>false,'error'=>'Invalid Parameters']);
            }

            try {
                $port->move($order);

                return response()->json(['pass'=>true]);

            } catch (Exception $e){
                return response()->json(['pass'=>false,'error'=>'Internal Error']);
            }
        }*/

    public function portDelete($port_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $port = Port::findOrFail($port_id);
            $port->delete();

            return response()->json(['pass' => true]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }
    }

    public function radioAdd()
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        if (! request()->has('antenna_id')) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }

        $radio = new Radio;
        $radio->antenna_id = intval(request()->input('antenna_id'));
        $radio->status = Radio::STATUS_TECHADD;

        if (request()->has('mapping')) {
            $mapping = request()->input('mapping');
            if (isset(Port::$techBackMappings[$mapping])) {
                $radio->generation = Port::$techBackMappings[$mapping]['generation'];
                $radio->technology = Port::$techBackMappings[$mapping]['technology'];
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
            }
        }

        try {
            $antenna = Antenna::findOrFail($radio->antenna_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }

        try {
            $radio->save();

            return response()->json(['pass' => true, 'radio' => ['id' => $radio->id, 'generation' => $radio->generation, 'technology' => $radio->technology]]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }

    public function radioUpdate($radio_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $radio = Radio::findOrFail($radio_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }

        if (request()->has('mapping')) {
            $mapping = request()->input('mapping');
            if (isset(Port::$techBackMappings[$mapping])) {
                $radio->generation = Port::$techBackMappings[$mapping]['generation'];
                $radio->technology = Port::$techBackMappings[$mapping]['technology'];
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
            }
        }

        try {
            $radio->save();

            return response()->json(['pass' => true, 'radio' => ['id' => $radio->id, 'generation' => $radio->generation, 'technology' => $radio->technology]]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }
    /*
        public function radioMove($radio_id)
        {
            if(!Auth::user()->can('api write')){
                return response()->json(['pass'=>false,'error'=>'No Permissions']);
            }

            if(!request()->has('order')){
                return response()->json(['pass'=>false,'error'=>'Invalid Parameters']);
            }

            $order = intval(request()->input('order'));

            try{
                $radio = Radio::findOrFail($radio_id);
            } catch (Exception $e){
                return response()->json(['pass'=>false,'error'=>'Invalid Parameters']);
            }

            try {
                $radio->move($order);

                return response()->json(['pass'=>true]);

            } catch (Exception $e){
                return response()->json(['pass'=>false,'error'=>'Internal Error']);
            }
        }*/

    public function radioDelete($radio_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $radio = Radio::findOrFail($radio_id);
            $radio->delete();

            return response()->json(['pass' => true]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }
    }

    public function microwaveView(Request $request, int $microwave_id)
    {
        if (! Auth::user()->can('company microwave read')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $microwave = Microwave::findOrFail($microwave_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters no such microwave_id='.$microwave_id], 422);
        }

        return response()->json(['pass' => true, 'microwave' => $microwave->apiMicrowaveInfo()]);
    }

    public function microwaveAdd(Request $request)
    {
        if (! Auth::user()->can('company microwave write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $validator = Validator::make($request->all(), [
            'site_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'status' => ['string'],
            'model' => ['string'],
            'height' => ['numeric'],
            'txlinetype' => ['string'],
            'txlinelength' => ['numeric'],
            'size' => ['numeric'],
            'polarization' => ['string'],
            'azimuth' => ['numeric'],
            'farend' => ['integer'],
        ]);

        if ($validator->fails()) {
            return response()->json(['pass' => false, 'error' => $validator->errors()], 200);
        }

        if (! request()->has('site_id')) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }

        $microwave = new Microwave;
        $microwave->site_id = intval(request()->input('site_id'));
        $microwave->status = Microwave::STATUS_TECHADD;

        if (request()->has('customer_id')) {
            $microwave->customer_id = intval(request()->input('customer_id'));
            try {
                $customer = Customer::findOrFail($microwave->customer_id);
            } catch (Exception $e) {
                return response()->json(['pass' => false, 'error' => 'Invalid customer_id='.$microwave->customer_id], 422);
            }
        }
        if (request()->has('site_id')) {
            $microwave->site_id = intval(request()->input('site_id'));
            try {
                $site = Site::findOrFail($microwave->site_id);
            } catch (Exception $e) {
                return response()->json(['pass' => false, 'error' => 'Invalid site_id='.$microwave->site_id], 422);
            }
        }
        if (request()->has('status')) {
            $microwave->status = array_search(request()->input('status'), Microwave::$statusStrings);
            if ($microwave->status === false) {
                return response()->json(['pass' => false, 'error' => 'Invalid status='.request()->input('status')], 422);
            }
        } else {
            $microwave->status = Microwave::STATUS_TECHADD;
        }
        if (request()->has('model')) {
            $microwave->model = request()->input('model');
        }
        if (request()->has('height')) {
            $microwave->height = floatval(request()->input('height'));
        }
        if (request()->has('txlinetype')) {
            $microwave->txlinetype = request()->input('txlinetype');
        }
        if (request()->has('txlinelength')) {
            $microwave->txlinelength = request()->input('txlinelength');
        }
        if (request()->has('size')) {
            $microwave->size = floatval(request()->input('size'));
        }
        if (request()->has('polarization')) {
            $microwave->polarization = array_search(request()->input('polarization'), Microwave::$polarizationStrings);
            if ($microwave->polarization === false) {
                return response()->json(['pass' => false, 'error' => 'Invalid polarization='.request()->input('polarization')], 422);
            }
        }
        if (request()->has('azimuth')) {
            $microwave->azimuth = floatval(request()->input('azimuth'));
        }
        if (request()->has('farend')) {
            $microwave->farend_microwave_id = intval(request()->input('farend'));
            try {
                $farend_microwave = Microwave::findOrFail($microwave->farend_microwave_id);
            } catch (Exception $e) {
                return response()->json(['pass' => false, 'error' => 'Invalid farend='.$microwave->farend_microwave_id], 422);
            }
        }

        try {
            $microwave->microwave_order = Microwave::nextOrder($microwave->site_id, $microwave->customer_id);
            $microwave->save();

            return response()->json(['pass' => true, 'microwave' => $microwave->apiMicrowaveInfo()]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error='.$e->getMessage()], 422);
        }
    }

    public function microwaveUpdate(Request $request, int $microwave_id)
    {
        if (! Auth::user()->can('company microwave write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $validator = Validator::make($request->all(), [
            'site_id' => ['integer'],
            'customer_id' => ['integer'],
            'status' => ['string'],
            'model' => ['string'],
            'height' => ['numeric'],
            'txlinetype' => ['string'],
            'txlinelength' => ['numeric'],
            'size' => ['numeric'],
            'polarization' => ['string'],
            'azimuth' => ['numeric'],
            'farend' => ['integer'],
        ]);

        if ($validator->fails()) {
            return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
        }

        try {
            $microwave = Microwave::findOrFail($microwave_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters no such microwave_id='.$microwave_id], 422);
        }

        if (request()->has('customer_id')) {
            $microwave->customer_id = intval(request()->input('customer_id'));
            try {
                $customer = Customer::findOrFail($microwave->customer_id);
            } catch (Exception $e) {
                return response()->json(['pass' => false, 'error' => 'Invalid customer_id='.$microwave->customer_id], 422);
            }
        }
        if (request()->has('site_id')) {
            $microwave->site_id = intval(request()->input('site_id'));
            try {
                $site = Site::findOrFail($microwave->site_id);
            } catch (Exception $e) {
                return response()->json(['pass' => false, 'error' => 'Invalid site_id='.$microwave->site_id], 422);
            }
        }
        if (request()->has('status')) {
            $microwave->status = array_search(request()->input('status'), Microwave::$statusStrings);
            if ($microwave->status === false) {
                return response()->json(['pass' => false, 'error' => 'Invalid status='.request()->input('status')], 422);
            }
        }
        if (request()->has('model')) {
            $microwave->model = request()->input('model');
        }
        if (request()->has('height')) {
            $microwave->height = floatval(request()->input('height'));
        }
        if (request()->has('txlinetype')) {
            $microwave->txlinetype = request()->input('txlinetype');
        }
        if (request()->has('txlinelength')) {
            $microwave->txlinelength = request()->input('txlinelength');
        }
        if (request()->has('size')) {
            $microwave->size = floatval(request()->input('size'));
        }
        if (request()->has('polarization')) {
            $microwave->polarization = array_search(request()->input('polarization'), Microwave::$polarizationStrings);
            if ($microwave->polarization === false) {
                return response()->json(['pass' => false, 'error' => 'Invalid polarization='.request()->input('polarization')], 422);
            }
        }
        if (request()->has('azimuth')) {
            $microwave->azimuth = floatval(request()->input('azimuth'));
        }
        if (request()->has('farend')) {
            $microwave->farend_microwave_id = intval(request()->input('farend'));
            try {
                $farend_microwave = Microwave::findOrFail($microwave->farend_microwave_id);
            } catch (Exception $e) {
                return response()->json(['pass' => false, 'error' => 'Invalid farend='.$microwave->farend_microwave_id], 422);
            }
        }

        try {
            $microwave->save();

            return response()->json(['pass' => true, 'microwave' => $microwave->apiMicrowaveInfo()]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
        }
    }

    public function microwaveDelete($microwave_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $microwave = Microwave::findOrFail($microwave_id);
            $microwave->delete();

            return response()->json(['pass' => true]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }
    }

    private function fixedWirelessAccessSummary(FixedWirelessAccess $installation): array
    {
        return ['id' => $installation->id,
            'site_id' => $installation->site_id,
            'customer_id' => $installation->customer_id,
            'identifier' => $installation->identifier,
            'sector' => $installation->sector,
            'frequency' => $installation->frequency,
            'dlul_ratio' => $installation->dlul_ratio,
            'range' => $installation->range,
            'bn_model' => $installation->bn_model,
            'carrier0' => $installation->carrier0,
            'carrier1' => $installation->carrier1,
            'bandwidth' => $installation->bandwidth,
            'height' => $installation->height,
            'tilt' => $installation->tilt,
            'azimuth' => $installation->azimuth,
            'link' => $installation->link,
            'capacity' => $installation->capacity,
        ];
    }

    public function fwaView(int $fwa_id)
    {
        if (! Auth::user()->can('company antenna read')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $installation = FixedWirelessAccess::findOrFail($fwa_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters no such fwa_id='.$fwa_id], 422);
        }

        return response()->json(['pass' => true, 'fixed_wireless_access' => $this->fixedWirelessAccessSummary($installation)]);
    }

    public function fwaAdd(Request $request, int $fwa_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $validator = Validator::make($request->all(), [
            'site_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'identifier' => ['required', 'string', 'max:20'],
            'sector' => ['required', 'integer'],
            'frequency' => ['required', 'numeric'],
            'dlul_ratio' => ['required', 'string', 'max:20'],
            'range' => ['required', 'numeric'],
            'bn_model' => ['required', 'string', 'max:50'],
            'carrier0' => ['required', 'integer'],
            'carrier1' => ['required', 'integer'],
            'bandwidth' => ['required', 'integer'],
            'height' => ['required', 'integer'],
            'tilt' => ['required', 'numeric'],
            'azimuth' => ['required', 'integer'],
            'link' => ['string', 'max:200'],
            'capacity' => ['string', 'max:200'],
        ]);

        if ($validator->fails()) {
            return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
        }

        $installation = new FixedWirelessAccess;
        $installation->site_id = intval(request()->input('site_id'));
        $installation->customer_id = intval(request()->input('customer_id'));
        $installation->status = FixedWirelessAccess::STATUS_TECHADD;
        $installation->identifier = trim(request()->input('identifier'));
        $installation->sector = intval(request()->input('sector'));
        $installation->frequency = floatval(request()->input('frequency'));
        $installation->dlul_ratio = trim(request()->input('dlul_ratio'));
        $installation->range = floatval(request()->input('range'));
        $installation->bn_model = trim(request()->input('bn_model'));
        $installation->carrier0 = intval(request()->input('carrier0'));
        $installation->carrier1 = intval(request()->input('carrier1'));
        $installation->bandwidth = intval(request()->input('bandwidth'));
        $installation->height = intval(request()->input('height'));
        $installation->tilt = floatval(request()->input('tilt'));
        $installation->azimuth = intval(request()->input('azimuth'));
        $installation->link = request()->has('link') ? trim(request()->input('link')) : null;
        $installation->capacity = request()->has('capacity') ? trim(request()->input('capacity')) : null;

        try {
            $installation->save();

            return response()->json(['pass' => true, 'fixed_wireless_access' => $this->fixedWirelessAccessSummary($installation)]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error='.$e->getMessage()], 422);
        }
    }

    public function fwaUpdate(Request $request, int $fwa_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        $validator = Validator::make($request->all(), [
            'identifier' => ['string', 'max:20'],
            'sector' => ['integer'],
            'frequency' => ['numeric'],
            'dlul_ratio' => ['string', 'max:20'],
            'range' => ['numeric'],
            'bn_model' => ['string', 'max:50'],
            'carrier0' => ['integer'],
            'carrier1' => ['integer'],
            'bandwidth' => ['integer'],
            'height' => ['integer'],
            'tilt' => ['numeric'],
            'azimuth' => ['integer'],
            'link' => ['string', 'max:200'],
            'capacity' => ['string', 'max:200'],
        ]);

        if ($validator->fails()) {
            return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
        }

        try {
            $installation = FixedWirelessAccess::findOrFail($fwa_id);
        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters no such fwa_id='.$fwa_id], 422);
        }

        if (request()->has('site_id')) {
            $installation->site_id = intval(request()->input('site_id'));
        }

        if (request()->has('customer_id')) {
            $installation->customer_id = intval(request()->input('customer_id'));
        }

        if (request()->has('identifier')) {
            $installation->identifier = trim(request()->input('identifier'));
        }

        if (request()->has('sector')) {
            $installation->sector = intval(request()->input('sector'));
        }

        if (request()->has('frequency')) {
            $installation->frequency = floatval(request()->input('frequency'));
        }

        if (request()->has('dlul_ratio')) {
            $installation->dlul_ratio = trim(request()->input('dlul_ratio'));
        }

        if (request()->has('range')) {
            $installation->range = floatval(request()->input('range'));
        }

        if (request()->has('bn_model')) {
            $installation->bn_model = trim(request()->input('bn_model'));
        }

        if (request()->has('carrier0')) {
            $installation->carrier0 = intval(request()->input('carrier0'));
        }

        if (request()->has('carrier1')) {
            $installation->carrier1 = intval(request()->input('carrier1'));
        }

        if (request()->has('bandwidth')) {
            $installation->bandwidth = intval(request()->input('bandwidth'));
        }

        if (request()->has('height')) {
            $installation->height = intval(request()->input('height'));
        }

        if (request()->has('tilt')) {
            $installation->tilt = floatval(request()->input('tilt'));
        }

        if (request()->has('azimuth')) {
            $installation->azimuth = intval(request()->input('azimuth'));
        }

        if (request()->has('link')) {
            $installation->link = trim(request()->input('link'));
        }

        if (request()->has('capacity')) {
            $installation->capacity = trim(request()->input('capacity'));
        }

        try {
            $installation->save();

            return response()->json(['pass' => true, 'fixed_wireless_access' => $this->fixedWirelessAccessSummary($installation)]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Internal Error='.$e->getMessage()], 422);
        }

    }

    public function fwaDelete(int $fwa_id)
    {
        if (! Auth::user()->can('company antenna write')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
        }

        try {
            $installation = FixedWirelessAccess::findOrFail($fwa_id);
            $installation->delete();

            return response()->json(['pass' => true]);

        } catch (Exception $e) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters'], 422);
        }
    }

    /*
    * Shows past and future jobs for the given date range
    */
    public function analyticJob(Request $request)
    {
        if (! Auth::user()->can('company analytic read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'start' => ['required', 'date'],
            'finish' => ['required', 'date'],
            'client_id' => ['integer'],
            'task_id' => ['integer'],
            'granularity' => ['string'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $start = request()->input('start');
        $finish = request()->input('finish');

        $query = Job::whereBetween('jobs.completed', [$start, $finish]);

        if (request()->has('client_id')) {
            $client_id = intval(request()->input('client_id'));
            $query->where('customer_id', $client_id);
        }

        if (request()->has('task_id')) {
            $query->join('job_task', 'job_task.job_id', '=', 'jobs.id');
        }

        if (request()->has('task_id')) {
            $task_id = intval(request()->input('task_id'));
            $query->where('job_task.task_id', $task_id);
        }

        if (request()->has('granularity')) {
            $granularity = request()->input('granularity');
        } else {
            $granularity = 'month';
        }

        $data = [];
        $range_finish = new Carbon($finish);
        $int_start = $int_finish = new Carbon($start);
        while ($int_finish < $range_finish) {
            $int_start = clone $int_finish;
            $gran_query = clone $query;
            switch ($granularity) {
                case 'day':
                    $int_finish = $int_finish->addDays(1);
                    break;
                case 'week':
                    $int_finish = $int_finish->addWeeks(1);
                    break;
                case 'month':
                    $int_finish = $int_finish->addMonths(1);
                    break;
                case 'year':
                    $int_finish = $int_finish->addYears(1);
                    break;
                default:
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Unknown granularity='.$granularity], 200)->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Unknown granularity='.$granularity], 422);
                    }
            }
            $gran_query = $gran_query->where('jobs.completed', '>=', $int_start->toDateString())->where('jobs.completed', '<', $int_finish->toDateString());
            //    $sql = vsprintf(str_replace(array('?'), array('\'%s\''), $gran_query->toSql()), $gran_query->getBindings());
            $count = $gran_query->count();
            $data[] = ['start' => $int_start->format('Y-m-d'), 'count' => $count];
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'granularity' => $granularity, 'start' => $start, 'finish' => $finish, 'data' => $data])->getContent();
        } else {
            return response()->json(['pass' => true, 'granularity' => $granularity, 'start' => $start, 'finish' => $finish, 'data' => $data]);
        }
    }

    /*
    * Shows average time to complete tasks
    */
    public function analyticTask(Request $request)
    {
        if (! Auth::user()->can('company analytic read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'start' => ['required', 'date'],
            'finish' => ['required', 'date'],
            'user_id' => ['integer'],
            'task_id' => ['integer'],
            'granularity' => ['string'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $start = request()->input('start');
        $finish = request()->input('finish');

        $query = DB::table('job_task')->whereBetween('job_task.completed', [$start, $finish]);

        if (request()->has('user_id') || request()->has('task_id')) {
            $query->join('job_user', 'job_task.job_id', '=', 'job_user.job_id');
        }

        if (request()->has('user_id')) {
            $user_id = intval(request()->input('user_id'));
            $query->where('job_user.user_id', $user_id);
        }

        if (request()->has('task_id')) {
            $task_id = intval(request()->input('task_id'));
            $query->where('job_task.task_id', $task_id);
        }

        if (request()->has('granularity')) {
            $granularity = request()->input('granularity');
        } else {
            $granularity = 'month';
        }

        $data = [];
        $range_finish = new Carbon($finish);
        $int_start = $int_finish = new Carbon($start);
        while ($int_finish < $range_finish) {
            $int_start = clone $int_finish;
            $gran_query = clone $query;
            switch ($granularity) {
                case 'day':
                    $int_finish = $int_finish->addDays(1);
                    break;
                case 'week':
                    $int_finish = $int_finish->addWeeks(1);
                    break;
                case 'month':
                    $int_finish = $int_finish->addMonths(1);
                    break;
                case 'year':
                    $int_finish = $int_finish->addYears(1);
                    break;
                default:
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Unknown granularity='.$granularity], 200)->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Unknown granularity='.$granularity], 422);
                    }
            }
            $gran_query = $gran_query->where('job_task.completed', '>=', $int_start->toDateString())->where('job_task.completed', '<', $int_finish->toDateString());
            //    $sql = vsprintf(str_replace(array('?'), array('\'%s\''), $gran_query->toSql()), $gran_query->getBindings());
            $minutes = $gran_query->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, job_task.first_answer, job_task.last_answer)) as minutes')->first();
            $min = ($minutes->minutes) ? round($minutes->minutes) : 0;
            $data[] = ['start' => $int_start->format('Y-m-d'), 'minutes' => $min];
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'granularity' => $granularity, 'start' => $start, 'finish' => $finish, 'data' => $data])->getContent();
        } else {
            return response()->json(['pass' => true, 'granularity' => $granularity, 'start' => $start, 'finish' => $finish, 'data' => $data]);
        }
    }

    /*
    * Shows #/percent of sites visited per client for the given date range
    */
    public function analyticVisit(Request $request)
    {
        if (! Auth::user()->can('company analytic read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'start' => ['required', 'date'],
            'finish' => ['required', 'date'],
            'client_id' => ['integer'],
            'task_ids' => [],
            'granularity' => ['string'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $start = request()->input('start');
        $finish = request()->input('finish');

        $query = Job::whereBetween('completed', [$start, $finish]);

        if (request()->has('client_id')) {
            $client_id = intval(request()->input('client_id'));
            $query->where('customer_id', $client_id);
        }

        if (request()->has('task_ids')) {
            try {
                $task_ids = explode(',', request()->input('task_ids'));
            } catch (Exception $e) {

            }
            $query->whereIn('task_id', $task_ids);
        }

        if (request()->has('granularity')) {
            $granularity = request()->input('granularity');
        } else {
            $granularity = 'month';
        }

        $totalSites = Site::where('created_at', '<', $finish)->count();

        $data = [];
        $range_finish = new Carbon($finish);
        $int_start = $int_finish = new Carbon($start);
        while ($int_finish < $range_finish) {
            $int_start = clone $int_finish;
            $gran_query = clone $query;
            switch ($granularity) {
                case 'day':
                    $int_finish = $int_finish->addDays(1);
                    break;
                case 'week':
                    $int_finish = $int_finish->addWeeks(1);
                    break;
                case 'month':
                    $int_finish = $int_finish->addMonths(1);
                    break;
                case 'year':
                    $int_finish = $int_finish->addYears(1);
                    break;
                default:
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Unknown granularity='.$granularity], 200)->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Unknown granularity='.$granularity], 422);
                    }
            }
            $gran_query = $gran_query->where('completed', '>=', $int_start->toDateString())->where('completed', '<', $int_finish->toDateString());
            $sites = $gran_query->selectRaw('DISTINCT(site_id) as sites')->count();
            $data[] = ['start' => $int_start->format('Y-m-d'), 'sites' => $sites];
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'granularity' => $granularity, 'start' => $start, 'finish' => $finish, 'totalSites' => $totalSites,   'data' => $data])->getContent();
        } else {
            return response()->json(['pass' => true, 'granularity' => $granularity, 'start' => $start, 'finish' => $finish, 'totalSites' => $totalSites,   'data' => $data]);
        }
    }

    public function currencyList(Request $request)
    {
        if (! Auth::user()->can('company currency read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $currencies = [];
        foreach (Currency::all() as $currency) {
            $currencies[] = $currency->apiCurrencyInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'currencies' => $currencies])->getContent();
        } else {
            return response()->json(['pass' => true, 'currencies' => $currencies]);
        }

    }

    public function vehicleView(int $vehicle_id)
    {
        if (! Auth::user()->can('company vehicle read') && ! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $vehicle = Vehicle::where('id', $vehicle_id)->where('company_id', config('company.id'))->first();
        if (! $vehicle) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown vehicle_id='.$vehicle_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown vehicle_id='.$vehicle_id], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'vehicle' => $vehicle->apiVehicleInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'vehicle' => $vehicle->apiVehicleInfo()]);
        }
    }

    public function vehicleList()
    {
        if (! Auth::user()->can('company vehicle read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $vehicles = [];

        foreach (Vehicle::where('company_id', config('company.id'))->get() as $vehicle) {
            $vehicles[] = $vehicle->apiVehicleInfo();
        }

        return response()->json(['pass' => true, 'vehicles' => $vehicles]);
    }

    public function vehicleAdd(Request $request)
    {
        if (! Auth::user()->can('company vehicle write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'status' => ['string'],
            'name' => ['required', 'string', 'max:255'],
            'licence' => ['string', 'max:20'],
            'user_id' => ['numeric'],
            'year' => ['numeric'],
            'engine' => ['string', 'max:20'],
            'insurer' => ['string', 'max:20'],
            'insurance_expiry' => ['date'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $vehicle = new Vehicle;
        $vehicle->company_id = config('company.id');

        if ($request->has('status')) {
            $vehicle->status = Vehicle::apiStrStatus($request->input('status'));
        } else {
            $vehicle->status = Vehicle::STATUS_ACTIVE;
        }
        if ($request->has('name')) {
            $vehicle->name = $request->input('name');
        }
        if ($request->has('licence')) {
            $vehicle->licence = $request->input('licence');
        }
        if ($request->has('user_id')) {
            $vehicle->user_id = $request->input('user_id');
        }
        if ($request->has('year')) {
            $vehicle->year = $request->year;
        }
        if ($request->has('engine')) {
            $vehicle->engine = $request->input('engine');
        }
        if ($request->has('insurer')) {
            $vehicle->insurer = $request->input('insurer');
        }
        if ($request->has('insurance_expires')) {
            $vehicle->insurance_expires = $request->input('insurance_expires');
        }

        try {
            $vehicle->save();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Exception. Error='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Exception. Error='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'vehicle' => $vehicle->apiVehicleInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'vehicle' => $vehicle->apiVehicleInfo()]);
        }
    }

    public function vehicleUpdate(Request $request, int $vehicle_id)
    {
        if (! Auth::user()->can('company vehicle write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'status' => ['string'],
            'name' => ['string', 'max:255'],
            'licence' => ['string', 'max:20'],
            'user_id' => ['numeric'],
            'year' => ['numeric'],
            'engine' => ['string', 'max:20'],
            'insurer' => ['string', 'max:20'],
            'insurance_expiry' => ['date'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $vehicle = Vehicle::where('id', $vehicle_id)->where('company_id', config('company.id'))->first();
        if (! $vehicle) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown vehicle_id='.$vehicle_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown vehicle_id='.$vehicle_id], 422);
            }
        }

        if ($request->has('status')) {
            $vehicle->status = Vehicle::apiStrStatus($request->input('status'));
        } else {
            $vehicle->status = Vehicle::STATUS_ACTIVE;
        }
        if ($request->has('name')) {
            $vehicle->name = $request->input('name');
        }
        if ($request->has('licence')) {
            $vehicle->licence = $request->input('licence');
        }
        if ($request->has('user_id')) {
            $vehicle->user_id = $request->input('user_id');
        }
        if ($request->has('year')) {
            $vehicle->year = $request->year;
        }
        if ($request->has('engine')) {
            $vehicle->engine = $request->input('engine');
        }
        if ($request->has('insurer')) {
            $vehicle->insurer = $request->input('insurer');
        }
        if ($request->has('insurance_expires')) {
            $vehicle->insurance_expires = $request->input('insurance_expires');
        }

        try {
            $vehicle->save();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Exception. Error='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Exception. Error='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'vehicle' => $vehicle->apiVehicleInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'vehicle' => $vehicle->apiVehicleInfo()]);
        }
    }

    public function vehicleDelete($vehicle_id)
    {
        if (! Auth::user()->can('company vehicle write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $vehicle = Vehicle::where('id', $vehicle_id)->where('company_id', config('company.id'))->first();

        if (! $vehicle) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown vehicle_id='.$vehicle_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Unknown vehicle_id='.$vehicle_id], 422);
            }
        }

        try {
            $vehicle->delete();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Exception. Error='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Exception. Error='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    private function reportInfo($job, $task)
    {
        $report = Report::where('job_id', $job->id)->where('task_id', $task->id)->orderby('updated_at', 'desc')->first();
        if ($report) {
            if ($report->media) {
                $pdf = $report->media->url;
            } else {
                $pdf = null;
            }
        } else {
            $pdf = null;
        }

        return ['job_id' => $job->id, 'client' => ['id' => $job->customer_id, 'name' => $job->customer->name], 'task' => ['id' => $task->id, 'name' => $task->name], 'site' => ['id' => $job->site_id, 'name' => $job->site->name], 'report' => $pdf];
    }

    public function reportList(Request $request)
    {
        if (! Auth::user()->can('company report read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'fromdate' => ['date_format:Y-m-d H:i:s'],
            'todate' => ['date_format:Y-m-d H:i:s'],
            'site_id' => ['integer'],
            'client_id' => ['integer'],
            'task_ids' => [],
            'offset' => ['integer'],
            'limit' => ['integer'],
            'order' => ['string', 'in:asc,desc'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $query = Job::where('status', Job::STATUS_COMPLETED);

        if ($request->has('fromdate')) {
            $query->where('completed', '>=', $request->input('fromdate'));
        }
        if ($request->has('todate')) {
            $query->where('completed', '<=', $request->input('todate'));
        }
        if ($request->has('site_id')) {
            $query->where('site_id', $request->input('site_id'));
        }
        if ($request->has('client_id')) {
            $query->where('customer_id', $request->client_id);
        }
        if ($request->has('task_ids')) {
            $query->whereIn('customer_id', $request->input('task_ids'));
        }

        $offset = $request->has('offset') ? intval($request->input('offset')) : 0;
        $limit = $request->has('limit') ? intval($request->input('limit')) : 10;
        $order = $request->has('order') ? $request->input('order') : 'desc';
        $query->orderBy('completed', $order)->offset($offset)->limit($limit);

        $reports = [];
        foreach ($query->get() as $job) {
            foreach ($job->tasks as $task) {
                $reports[] = $this->reportInfo($job, $task);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'reports' => $reports])->getContent();
        } else {
            return response()->json(['pass' => true, 'reports' => $reports]);
        }
    }
}
