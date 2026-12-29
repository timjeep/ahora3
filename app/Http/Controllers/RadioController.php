<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithSiteEquipment;
use App\Http\Requests\StoreRadioRequest;
use App\Http\Requests\UpdateRadioRequest;
use App\Models\Radio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RadioController extends Controller
{
    use InteractsWithSiteEquipment;

    public function radioData(Request $request, string $site, string $antenna): JsonResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.view');

        $total = Radio::query()->where('antenna_id', $antennaModel->id)->count();
        $query = Radio::query()
            ->where('antenna_id', $antennaModel->id)
            ->orderBy('technology');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('technology', 'like', "%{$search}%");
        }

        $filtered = (clone $query)->count();
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function radioNew(Request $request, string $site, string $antenna): Response
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');

        return Inertia::render('radio/Edit', $this->pageProps($antennaModel, null));
    }

    public function radioView(Request $request, string $site, string $antenna, string $radio): Response
    {
        $radioModel = $this->findRadioForUser($request, $site, $antenna, $radio, 'site.view');

        return Inertia::render('radio/View', $this->pageProps($radioModel->antenna, $radioModel));
    }

    public function radioEdit(Request $request, string $site, string $antenna, string $radio): Response
    {
        $radioModel = $this->findRadioForUser($request, $site, $antenna, $radio, 'site.edit');

        return Inertia::render('radio/Edit', $this->pageProps($radioModel->antenna, $radioModel));
    }

    public function radioCreate(StoreRadioRequest $request, string $site, string $antenna): RedirectResponse
    {
        $antennaModel = $this->findAntennaForUser($request, $site, $antenna, 'site.edit');
        $validated = $request->validated();

        $radio = new Radio($validated);
        $radio->antenna_id = $antennaModel->id;
        $radio->status = $validated['status'] ?? Radio::STATUS_TECHADD;
        $radio->save();

        return redirect()
            ->route('radio.view', [$site, $antennaModel->id, $radio->id])
            ->with('success', 'Radio created successfully');
    }

    public function radioUpdate(UpdateRadioRequest $request, string $site, string $antenna, string $radio): RedirectResponse
    {
        $radioModel = $this->findRadioForUser($request, $site, $antenna, $radio, 'site.edit');
        $radioModel->fill($request->validated());
        $radioModel->save();

        return redirect()
            ->route('radio.view', [$site, $antenna, $radioModel->id])
            ->with('success', 'Radio updated successfully');
    }

    public function radioDelete(Request $request, string $site, string $antenna, string $radio): RedirectResponse
    {
        $radioModel = $this->findRadioForUser($request, $site, $antenna, $radio, 'site.edit');
        $radioModel->delete();

        return redirect()
            ->route('antenna.view', [$site, $antenna])
            ->with('success', 'Radio deleted successfully');
    }

    protected function findRadioForUser(Request $request, string $siteId, string $antennaId, string $radioId, string $permission): Radio
    {
        $antennaModel = $this->findAntennaForUser($request, $siteId, $antennaId, $permission);

        $radio = Radio::query()
            ->where('antenna_id', $antennaModel->id)
            ->with('antenna.site')
            ->find($radioId);

        if (! $radio) {
            abort(404);
        }

        return $radio;
    }

    /**
     * @return array<string, mixed>
     */
    private function pageProps($antenna, ?Radio $radio): array
    {
        return [
            'site' => $antenna->site->only(['id', 'identifier', 'name']),
            'antenna' => $antenna->only(['id', 'identifier']),
            'radio' => $radio,
        ];
    }
}
