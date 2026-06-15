<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\ReorderAntennaRequest;
use App\Http\Requests\StoreAntennaRequest;
use App\Http\Requests\UpdateAntennaRequest;
use App\Models\Antenna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AntennaController extends Controller
{
    use InteractsWithSiteEquipment;

    public function antennaData(Request $request, string $site): JsonResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.view');
        $clientId = $this->equipmentClientId($request, $siteModel);

        $query = Antenna::query()
            ->where('site_id', $siteModel->id)
            ->where('client_id', $clientId)
            ->orderBy('antenna_order')
            ->orderBy('identifier');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($builder) use ($search): void {
                $builder->where('identifier', 'like', "%{$search}%")
                    ->orWhere('sector', 'like', "%{$search}%");
            });
        }

        $total = (clone $query)->count();
        $this->orderBy($query, $request);
        $filtered = (clone $query)->count();
        $items = $query->get();

        return response()->json([
            'data' => $items,
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function antennaNew(Request $request, string $site): Response
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');

        return Inertia::render('antenna/Edit', [
            'site' => $siteModel->only(['id', 'identifier', 'name']),
            'antenna' => null,
        ]);
    }

    public function antennaView(Request $request, string $site, string $antenna): Response
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.view');

        return Inertia::render('antenna/View', [
            'site' => $antennaModel->site->only(['id', 'identifier', 'name']),
            'antenna' => $antennaModel,
        ]);
    }

    public function antennaEdit(Request $request, string $site, string $antenna): Response
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');

        return Inertia::render('antenna/Edit', [
            'site' => $antennaModel->site->only(['id', 'identifier', 'name']),
            'antenna' => $antennaModel,
        ]);
    }

    public function antennaCreate(StoreAntennaRequest $request, string $site): RedirectResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');
        $validated = $request->validated();
        $clientId = $this->siteOwnerClientId($siteModel);

        $antenna = new Antenna($validated);
        $antenna->site_id = $siteModel->id;
        $antenna->client_id = $clientId;
        $antenna->antenna_order = Antenna::nextOrder($siteModel->id, $clientId);
        $antenna->status = $validated['status'] ?? Antenna::STATUS_TECHADD;
        $antenna->mdt = $validated['mdt'] ?? 0;
        $antenna->save();

        return redirect()
            ->route('antenna.view', [$siteModel->id, $antenna->id])
            ->with('success', 'Antenna created successfully');
    }

    public function antennaUpdate(UpdateAntennaRequest $request, string $site, string $antenna): RedirectResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');
        $antennaModel->fill($request->validated());
        $antennaModel->save();

        return redirect()
            ->route('antenna.view', [$site, $antennaModel->id])
            ->with('success', 'Antenna updated successfully');
    }

    public function antennaDelete(Request $request, string $site, string $antenna): RedirectResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');
        $antennaModel->shiftOrdersDownAfterDelete();
        $antennaModel->delete();

        return redirect()
            ->route('site.view', $site)
            ->with('success', 'Antenna deleted successfully');
    }

    public function antennaReorder(ReorderAntennaRequest $request, string $site, string $antenna): RedirectResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');
        $antennaModel->moveToOrder((int) $request->validated('order'));

        return back()->with('success', 'Antenna order updated');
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
}
