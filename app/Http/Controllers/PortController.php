<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\StorePortRequest;
use App\Http\Requests\UpdatePortRequest;
use App\Models\Port;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortController extends Controller
{
    use InteractsWithSiteEquipment;

    public function portData(Request $request, string $site, string $antenna): JsonResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.view');

        $total = Port::query()->where('antenna_id', $antennaModel->id)->count();
        $query = Port::query()
            ->where('antenna_id', $antennaModel->id)
            ->orderBy('identifier');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($builder) use ($search): void {
                $builder->where('identifier', 'like', "%{$search}%")
                    ->orWhere('technology', 'like', "%{$search}%");
            });
        }

        $filtered = (clone $query)->count();
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function portNew(Request $request, string $site, string $antenna): Response
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');

        return Inertia::render('port/Edit', $this->pageProps($antennaModel, null));
    }

    public function portView(Request $request, string $site, string $antenna, string $port): Response
    {
        $portModel = $this->findPortForUser($request, $site, $antenna, $port, 'site.view');

        return Inertia::render('port/View', $this->pageProps($portModel->antenna, $portModel));
    }

    public function portEdit(Request $request, string $site, string $antenna, string $port): Response
    {
        $portModel = $this->findPortForUser($request, $site, $antenna, $port, 'site.edit');

        return Inertia::render('port/Edit', $this->pageProps($portModel->antenna, $portModel));
    }

    public function portCreate(StorePortRequest $request, string $site, string $antenna): RedirectResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');
        $validated = $request->validated();

        $port = new Port($validated);
        $port->antenna_id = $antennaModel->id;
        $port->status = $validated['status'] ?? Port::STATUS_TECHADD;
        $port->save();

        return redirect()
            ->route('port.view', [$site, $antennaModel->id, $port->id])
            ->with('success', 'Port created successfully');
    }

    public function portUpdate(UpdatePortRequest $request, string $site, string $antenna, string $port): RedirectResponse
    {
        $portModel = $this->findPortForUser($request, $site, $antenna, $port, 'site.edit');
        $portModel->fill($request->validated());
        $portModel->save();

        return redirect()
            ->route('port.view', [$site, $antenna, $portModel->id])
            ->with('success', 'Port updated successfully');
    }

    public function portDelete(Request $request, string $site, string $antenna, string $port): RedirectResponse
    {
        $portModel = $this->findPortForUser($request, $site, $antenna, $port, 'site.edit');
        $portModel->delete();

        return redirect()
            ->route('antenna.view', [$site, $antenna])
            ->with('success', 'Port deleted successfully');
    }

    protected function findPortForUser(Request $request, string $siteId, string $antennaId, string $portId, string $permission): Port
    {
        $antennaModel = $this->findAntennaForUser($request, $siteId, $antennaId, $permission);

        $port = Port::query()
            ->where('antenna_id', $antennaModel->id)
            ->with('antenna.site')
            ->find($portId);

        if (! $port) {
            abort(404);
        }

        return $port;
    }

    /**
     * @return array<string, mixed>
     */
    private function pageProps($antenna, ?Port $port): array
    {
        return [
            'site' => $antenna->site->only(['id', 'identifier', 'name']),
            'antenna' => $antenna->only(['id', 'identifier']),
            'port' => $port,
        ];
    }
}
