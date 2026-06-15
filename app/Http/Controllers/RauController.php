<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\StoreRauRequest;
use App\Http\Requests\UpdateRauRequest;
use App\Models\Microwave;
use App\Models\Rau;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RauController extends Controller
{
    use InteractsWithSiteEquipment;

    public function rauData(Request $request, string $site, string $microwave): JsonResponse
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.view');

        $query = Rau::query()
            ->where('microwave_id', $microwaveModel->id)
            ->orderBy('identifier');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('identifier', 'like', "%{$search}%");
        }

        $total = (clone $query)->count();
        $this->orderBy($query, $request);
        $filtered = (clone $query)->count();

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function rauNew(Request $request, string $site, string $microwave): Response
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.edit');

        return Inertia::render('rau/Edit', [
            'site' => $microwaveModel->site->only(['id', 'identifier', 'name']),
            'microwave' => $microwaveModel->only(['id', 'identifier']),
            'rau' => null,
        ]);
    }

    public function rauView(Request $request, string $site, string $microwave, string $rau): Response
    {
        $rauModel = $this->findRauForUser($request, $site, $microwave, $rau, 'site.view');

        return Inertia::render('rau/View', [
            'site' => $rauModel->microwave->site->only(['id', 'identifier', 'name']),
            'microwave' => $rauModel->microwave->only(['id', 'identifier']),
            'rau' => $rauModel,
        ]);
    }

    public function rauEdit(Request $request, string $site, string $microwave, string $rau): Response
    {
        $rauModel = $this->findRauForUser($request, $site, $microwave, $rau, 'site.edit');

        return Inertia::render('rau/Edit', [
            'site' => $rauModel->microwave->site->only(['id', 'identifier', 'name']),
            'microwave' => $rauModel->microwave->only(['id', 'identifier']),
            'rau' => $rauModel,
        ]);
    }

    public function rauCreate(StoreRauRequest $request, string $site, string $microwave): RedirectResponse
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.edit');

        $rau = new Rau($request->validated());
        $rau->microwave_id = $microwaveModel->id;
        $rau->save();

        return redirect()
            ->route('rau.view', [$site, $microwaveModel->id, $rau->id])
            ->with('success', 'RAU created successfully');
    }

    public function rauUpdate(UpdateRauRequest $request, string $site, string $microwave, string $rau): RedirectResponse
    {
        $rauModel = $this->findRauForUser($request, $site, $microwave, $rau, 'site.edit');
        $rauModel->fill($request->validated());
        $rauModel->save();

        return redirect()
            ->route('rau.view', [$site, $microwave, $rauModel->id])
            ->with('success', 'RAU updated successfully');
    }

    public function rauDelete(Request $request, string $site, string $microwave, string $rau): RedirectResponse
    {
        $rauModel = $this->findRauForUser($request, $site, $microwave, $rau, 'site.edit');
        $rauModel->delete();

        return redirect()
            ->route('microwave.view', [$site, $microwave])
            ->with('success', 'RAU deleted successfully');
    }

    protected function findMicrowaveForUser(Request $request, string $siteId, string $microwaveId, string $permission): Microwave
    {
        $siteModel = $this->findSiteForUser($request, $siteId, $permission);
        $clientId = $this->equipmentClientId($request, $siteModel);

        $microwave = Microwave::query()
            ->where('site_id', $siteModel->id)
            ->where('client_id', $clientId)
            ->with('site')
            ->find($microwaveId);

        if (! $microwave) {
            abort(404);
        }

        return $microwave;
    }

    protected function findRauForUser(
        Request $request,
        string $siteId,
        string $microwaveId,
        string $rauId,
        string $permission,
    ): Rau {
        $microwaveModel = $this->findMicrowaveForUser($request, $siteId, $microwaveId, $permission);

        $rau = Rau::query()
            ->where('microwave_id', $microwaveModel->id)
            ->with(['microwave.site'])
            ->find($rauId);

        if (! $rau) {
            abort(404);
        }

        return $rau;
    }
}
