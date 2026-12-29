<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\StoreSiteRequest;
use App\Http\Requests\UpdateSiteRequest;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Contractor;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use MatanYadaev\EloquentSpatial\Objects\Point;

class SiteController extends Controller
{
    use InteractsWithSiteEquipment;

    public function siteData(Request $request)
    {
        $user = Auth::user();

        $model = $user->currentRoleable;
        if (! $model) {
            abort(404);
        }

        $total = $model->sites()->count();
        $query = $model->sites();

        if ($request->filled('name')) {
            $search = '%'.$request->string('name').'%';
            $query->where(function ($query) use ($search): void {
                $query->where('sites.name', 'like', $search)
                    ->orWhere('sites.identifier', 'like', $search);
            });
        }

        if ($request->filled('client_id')) {
            $clientId = $request->string('client_id')->toString();
            $query->whereHas('clients', function ($clients) use ($clientId): void {
                $clients->where('clients.id', $clientId)
                    ->whereIn('client_site.owner', [ClientSite::OWNER_MAIN, ClientSite::OWNER_SECONDARY]);
            });
        }

        if ($request->filled('country_code')) {
            $query->where('sites.country_code', $request->string('country_code')->toString());
        }

        if ($request->filled('island')) {
            $query->where('sites.island', 'like', '%'.$request->string('island').'%');
        }

        $filtered = (clone $query)->count();

        if ($request->boolean('map')) {
            $request->merge([
                'page' => null,
                'perPage' => 1000,
            ]);
        }

        $this->orderBy($query, $request);

        $sites = $query->get();
        $sites->load('antennas', 'clients', 'country');
        $sites->each(function (Site $site): void {
            $site->setAttribute('latitude', $site->location?->latitude);
            $site->setAttribute('longitude', $site->location?->longitude);
        });

        return response()->json(['data' => $sites, 'pagination' => $this->paginate($query, $request, $total, $filtered)]);
    }

    public function siteClientOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        $roleable = $user->currentRoleable;
        if (! $roleable) {
            abort(404);
        }

        if ($roleable instanceof Contractor) {
            $query = $roleable->clients();
        } elseif ($roleable instanceof Client) {
            $query = Client::query()->whereHas('sites', function ($sites) use ($roleable): void {
                $sites->whereIn('sites.id', $roleable->sites()->select('sites.id'));
            });
        } else {
            abort(404);
        }

        if ($request->filled('ids')) {
            $ids = array_values(array_filter(explode(',', $request->string('ids')->toString())));
            $query->whereIn('clients.id', $ids);
        }

        $search = trim($request->string('search')->toString());
        if ($search !== '') {
            $query->where('clients.name', 'like', '%'.$search.'%');
        }

        return response()->json(
            $query->orderBy('clients.name')->limit(20)->get(['clients.id', 'clients.name'])
        );
    }

    public function siteList(Request $request): Response
    {
        return Inertia::render('site/List', []);
    }

    public function siteNew(Request $request): Response
    {
        $user = $request->user();
        $user->checkPermission('site.edit');

        if (! $user->currentRoleable instanceof Contractor) {
            abort(403);
        }

        return Inertia::render('site/Edit', [
            'site' => null,
        ]);
    }

    public function siteCreate(StoreSiteRequest $request): RedirectResponse
    {
        /** @var Contractor $contractor */
        $contractor = $request->user()->currentRoleable;
        $validated = $request->validated();

        $site = DB::transaction(function () use ($contractor, $validated): Site {
            $site = $contractor->sites()->create([
                'identifier' => $validated['identifier'],
                'name' => $validated['name'],
                'island' => $validated['island'] ?? null,
                'country_code' => $validated['country_code'] ?? null,
                'location' => $this->locationFromCoordinates(
                    $validated['latitude'] ?? null,
                    $validated['longitude'] ?? null,
                ),
            ]);

            $this->syncSiteClients(
                $site,
                $validated['owner_id'],
                $validated['colocate_ids'] ?? [],
            );

            return $site;
        });

        return redirect()
            ->route('site.view', $site->id)
            ->with('success', 'Site created successfully');
    }

    public function siteDelete(Request $request, string $site): RedirectResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');
        $siteModel->delete();

        return redirect()
            ->route('site.list')
            ->with('success', 'Site deleted successfully');
    }

    public function siteView(Request $request, string $site): Response
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.view');
        $siteModel->load(['clients', 'country']);

        return Inertia::render('site/View', [
            'site' => $siteModel,
        ]);
    }

    public function siteEdit(Request $request, string $site): Response
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');
        $siteModel->load(['clients', 'country']);

        return Inertia::render('site/Edit', ['site' => $siteModel]);
    }

    public function siteUpdate(UpdateSiteRequest $request, string $site): RedirectResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');

        $validated = $request->validated();

        DB::transaction(function () use ($siteModel, $validated): void {
            $siteModel->fill([
                'identifier' => $validated['identifier'],
                'name' => $validated['name'],
                'island' => $validated['island'] ?? null,
                'country_code' => $validated['country_code'] ?? null,
                'location' => $this->locationFromCoordinates(
                    $validated['latitude'] ?? null,
                    $validated['longitude'] ?? null,
                ),
            ]);

            $siteModel->save();

            $this->syncSiteClients(
                $siteModel,
                $validated['owner_id'],
                $validated['colocate_ids'] ?? [],
            );
        });

        return redirect()
            ->route('site.view', $siteModel->id)
            ->with('success', 'Site updated successfully');
    }

    private function locationFromCoordinates(mixed $latitude, mixed $longitude): ?Point
    {
        if ($latitude === null || $latitude === '' || $longitude === null || $longitude === '') {
            return null;
        }

        return new Point((float) $latitude, (float) $longitude, 4326);
    }

    /**
     * @param  list<string>  $colocateIds
     */
    private function syncSiteClients(Site $site, string $ownerId, array $colocateIds): void
    {
        $colocateIds = array_values(array_unique(array_filter(
            $colocateIds,
            fn (string $clientId): bool => $clientId !== $ownerId,
        )));

        $site->clients()->detach();

        $site->clients()->attach($ownerId, ['owner' => ClientSite::OWNER_MAIN]);

        foreach ($colocateIds as $clientId) {
            $site->clients()->attach($clientId, ['owner' => ClientSite::OWNER_SECONDARY]);
        }
    }
}
