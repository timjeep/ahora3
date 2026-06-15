<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\UpdateSiteRequest;
use App\Models\ClientSite;
use App\Models\Site;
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

        if ($request->has('search')) {
            $query->where('name', 'like', '%'.$request->search.'%')
                ->orWhere('identifier', 'like', '%'.$request->search.'%');
        }
        $this->orderBy($query, $request);

        $filtered = (clone $query)->count();
        $sites = $query->get();
        $sites->load('antennas', 'clients', 'country');

        return response()->json(['data' => $sites, 'pagination' => $this->paginate($query, $request, $total, $filtered)]);
    }

    public function siteList(Request $request): Response
    {
        return Inertia::render('site/List', []);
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
