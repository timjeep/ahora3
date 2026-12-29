<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Antenna;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Contractor;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait InteractsWithSiteEquipment
{
    protected function findSiteForUser(Request $request, string $siteId, string $permission = 'site.view'): Site
    {
        $user = $request->user();
        $user->checkPermission($permission);

        $roleable = $user->currentRoleable;
        if (! $roleable) {
            abort(404);
        }

        $site = match (true) {
            $roleable instanceof Contractor => $roleable->sites()->find($siteId),
            $roleable instanceof Client => $roleable->sites()->find($siteId),
            default => null,
        };

        if (! $site) {
            abort(404);
        }

        return $site;
    }

    protected function findAntennaForUser(Request $request, string $siteId, string $antennaId, string $permission): Antenna
    {
        $siteModel = $this->findSiteForUser($request, $siteId, $permission);
        $clientId = $this->equipmentClientId($request, $siteModel);

        $antenna = Antenna::query()
            ->where('site_id', $siteModel->id)
            ->where('client_id', $clientId)
            ->with('site')
            ->find($antennaId);

        if (! $antenna) {
            abort(404);
        }

        return $antenna;
    }

    protected function siteOwnerClientId(Site $site): string
    {
        $ownerId = $site->clients()
            ->wherePivot('owner', ClientSite::OWNER_MAIN)
            ->value('clients.id');

        if (! $ownerId) {
            abort(422, 'Site has no owner client.');
        }

        return $ownerId;
    }

    /**
     * Client whose equipment the current user may list and manage on this site.
     */
    protected function equipmentClientId(Request $request, Site $site): string
    {
        $roleable = $request->user()->currentRoleable;

        if ($roleable instanceof Client) {
            return $roleable->id;
        }

        return $this->siteOwnerClientId($site);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function scopeEquipmentToClient(Builder $query, string $clientId): Builder
    {
        return $query->where('client_id', $clientId);
    }
}
