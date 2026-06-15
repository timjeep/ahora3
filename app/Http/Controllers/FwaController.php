<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\ReorderFwaRequest;
use App\Http\Requests\StoreFwaRequest;
use App\Http\Requests\UpdateFwaRequest;
use App\Models\FixedWirelessAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FwaController extends Controller
{
    use InteractsWithSiteEquipment;

    public function fwaData(Request $request, string $site): JsonResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.view');
        $clientId = $this->equipmentClientId($request, $siteModel);

        $query = FixedWirelessAccess::query()
            ->where('site_id', $siteModel->id)
            ->where('client_id', $clientId)
            ->orderBy('fwa_order')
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

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function fwaNew(Request $request, string $site): Response
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');

        return Inertia::render('fwa/Edit', [
            'site' => $siteModel->only(['id', 'identifier', 'name']),
            'fwa' => null,
        ]);
    }

    public function fwaView(Request $request, string $site, string $fwa): Response
    {
        $fwaModel = $this->findFwaForUser($request, $site, $fwa, 'site.view');

        return Inertia::render('fwa/View', [
            'site' => $fwaModel->site->only(['id', 'identifier', 'name']),
            'fwa' => $fwaModel,
        ]);
    }

    public function fwaEdit(Request $request, string $site, string $fwa): Response
    {
        $fwaModel = $this->findFwaForUser($request, $site, $fwa, 'site.edit');

        return Inertia::render('fwa/Edit', [
            'site' => $fwaModel->site->only(['id', 'identifier', 'name']),
            'fwa' => $fwaModel,
        ]);
    }

    public function fwaCreate(StoreFwaRequest $request, string $site): RedirectResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');
        $validated = $request->validated();
        $clientId = $this->siteOwnerClientId($siteModel);

        $fwa = new FixedWirelessAccess($validated);
        $fwa->site_id = $siteModel->id;
        $fwa->client_id = $clientId;
        $fwa->fwa_order = FixedWirelessAccess::nextOrder($siteModel->id, $clientId);
        $fwa->status = $validated['status'] ?? FixedWirelessAccess::STATUS_TECHADD;
        $fwa->save();

        return redirect()
            ->route('fwa.view', [$siteModel->id, $fwa->id])
            ->with('success', 'FWA created successfully');
    }

    public function fwaUpdate(UpdateFwaRequest $request, string $site, string $fwa): RedirectResponse
    {
        $fwaModel = $this->findFwaForUser($request, $site, $fwa, 'site.edit');
        $fwaModel->fill($request->validated());
        $fwaModel->save();

        return redirect()
            ->route('fwa.view', [$site, $fwaModel->id])
            ->with('success', 'FWA updated successfully');
    }

    public function fwaDelete(Request $request, string $site, string $fwa): RedirectResponse
    {
        $fwaModel = $this->findFwaForUser($request, $site, $fwa, 'site.edit');
        $fwaModel->shiftOrdersDownAfterDelete();
        $fwaModel->delete();

        return redirect()
            ->route('site.view', $site)
            ->with('success', 'FWA deleted successfully');
    }

    public function fwaReorder(ReorderFwaRequest $request, string $site, string $fwa): RedirectResponse
    {
        $fwaModel = $this->findFwaForUser($request, $site, $fwa, 'site.edit');
        $fwaModel->moveToOrder((int) $request->validated('order'));

        return back()->with('success', 'FWA order updated');
    }

    protected function findFwaForUser(Request $request, string $siteId, string $fwaId, string $permission): FixedWirelessAccess
    {
        $siteModel = $this->findSiteForUser($request, $siteId, $permission);
        $clientId = $this->equipmentClientId($request, $siteModel);

        $fwa = FixedWirelessAccess::query()
            ->where('site_id', $siteModel->id)
            ->where('client_id', $clientId)
            ->with('site')
            ->find($fwaId);

        if (! $fwa) {
            abort(404);
        }

        return $fwa;
    }
}
