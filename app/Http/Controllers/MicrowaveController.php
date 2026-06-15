<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\ReorderMicrowaveRequest;
use App\Http\Requests\StoreMicrowaveRequest;
use App\Http\Requests\UpdateMicrowaveRequest;
use App\Models\Microwave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MicrowaveController extends Controller
{
    use InteractsWithSiteEquipment;

    public function microwaveData(Request $request, string $site): JsonResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.view');
        $clientId = $this->equipmentClientId($request, $siteModel);

        $query = Microwave::query()
            ->where('site_id', $siteModel->id)
            ->where('client_id', $clientId)
            ->orderBy('microwave_order')
            ->orderBy('identifier');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($builder) use ($search): void {
                $builder->where('identifier', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%");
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

    public function microwaveNew(Request $request, string $site): Response
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');

        return Inertia::render('microwave/Edit', [
            'site' => $siteModel->only(['id', 'identifier', 'name']),
            'microwave' => null,
        ]);
    }

    public function microwaveView(Request $request, string $site, string $microwave): Response
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.view');

        return Inertia::render('microwave/View', [
            'site' => $microwaveModel->site->only(['id', 'identifier', 'name']),
            'microwave' => $microwaveModel,
        ]);
    }

    public function microwaveEdit(Request $request, string $site, string $microwave): Response
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.edit');

        return Inertia::render('microwave/Edit', [
            'site' => $microwaveModel->site->only(['id', 'identifier', 'name']),
            'microwave' => $microwaveModel,
        ]);
    }

    public function microwaveCreate(StoreMicrowaveRequest $request, string $site): RedirectResponse
    {
        $siteModel = $this->findSiteForUser($request, $site, 'site.edit');
        $validated = $request->validated();
        $clientId = $this->siteOwnerClientId($siteModel);

        $microwave = new Microwave($validated);
        $microwave->site_id = $siteModel->id;
        $microwave->client_id = $clientId;
        $microwave->microwave_order = Microwave::nextOrder($siteModel->id, $clientId);
        $microwave->status = $validated['status'] ?? Microwave::STATUS_TECHADD;
        $microwave->save();

        return redirect()
            ->route('microwave.view', [$siteModel->id, $microwave->id])
            ->with('success', 'Microwave created successfully');
    }

    public function microwaveUpdate(UpdateMicrowaveRequest $request, string $site, string $microwave): RedirectResponse
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.edit');
        $microwaveModel->fill($request->validated());
        $microwaveModel->save();

        return redirect()
            ->route('microwave.view', [$site, $microwaveModel->id])
            ->with('success', 'Microwave updated successfully');
    }

    public function microwaveDelete(Request $request, string $site, string $microwave): RedirectResponse
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.edit');
        $microwaveModel->shiftOrdersDownAfterDelete();
        $microwaveModel->delete();

        return redirect()
            ->route('site.view', $site)
            ->with('success', 'Microwave deleted successfully');
    }

    public function microwaveReorder(ReorderMicrowaveRequest $request, string $site, string $microwave): RedirectResponse
    {
        $microwaveModel = $this->findMicrowaveForUser($request, $site, $microwave, 'site.edit');
        $microwaveModel->moveToOrder((int) $request->validated('order'));

        return back()->with('success', 'Microwave order updated');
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
}
