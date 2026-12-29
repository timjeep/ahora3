<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\SaveContractorClientRequest;
use App\Models\Client;
use App\Models\User;
use App\Support\ClientDateFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContractorClientController extends Controller
{
    use RequiresOrganization;

    public function clientList(Request $request): Response
    {
        $request->user()->checkPermission('client.view');

        return Inertia::render('contractor/client/List');
    }

    public function clientData(Request $request): JsonResponse
    {
        $request->user()->checkPermission('client.view');
        $contractor = $this->contractor();

        $total = $contractor->clients()->count();
        $query = $contractor->clients();

        if ($request->filled('name')) {
            $search = '%'.$request->string('name').'%';
            $query->where(function ($query) use ($search): void {
                $query->where('clients.name', 'like', $search)
                    ->orWhere('clients.email', 'like', $search);
            });
        }

        $filtered = (clone $query)->count();

        $sortBy = in_array($request->input('sortBy'), ['name', 'email', 'telephone'], true)
            ? $request->input('sortBy')
            : 'name';
        $request->merge([
            'sortBy' => 'clients.'.$sortBy,
            'sortOrder' => $request->input('sortOrder') === 'desc' ? 'desc' : 'asc',
        ]);
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function clientNew(Request $request): Response
    {
        $request->user()->checkPermission('client.edit');

        return Inertia::render('contractor/client/Edit', [
            'client' => null,
            'siteCount' => 0,
            'units' => User::$unitSelect,
            'formats' => $this->contractor()->reportFormats()->orderBy('name')->get(['id', 'name']),
            'dateFormats' => ClientDateFormat::dateChoices(),
            'timeFormats' => ClientDateFormat::timeChoices(),
        ]);
    }

    public function clientCreate(SaveContractorClientRequest $request): RedirectResponse
    {
        $contractor = $this->contractor();
        $client = Client::query()->create($request->validated());
        $contractor->clients()->attach($client->id);

        return redirect()
            ->route('contractor.client.edit', $client)
            ->with('success', 'Client created successfully');
    }

    public function clientEdit(Request $request, Client $client): Response
    {
        $request->user()->checkPermission('client.view');
        $contractor = $this->contractor();
        $this->ensureContractorClient($contractor->id, $client);

        return Inertia::render('contractor/client/Edit', [
            'client' => $client,
            'siteCount' => $client->sites()->count(),
            'units' => User::$unitSelect,
            'formats' => $contractor->reportFormats()->orderBy('name')->get(['id', 'name']),
            'dateFormats' => ClientDateFormat::dateChoices(),
            'timeFormats' => ClientDateFormat::timeChoices(),
            'canEdit' => $request->user()->hasPermission('client.edit'),
        ]);
    }

    public function clientSiteSearch(Request $request): JsonResponse
    {
        $request->user()->checkPermission('client.view');
        $contractor = $this->contractor();
        $search = trim((string) $request->input('search', ''));

        $query = $contractor->sites()->orderBy('name');

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('identifier', 'like', '%'.$search.'%');
            });
        }

        $sites = $query->limit(20)->get(['id', 'name', 'identifier']);

        return response()->json($sites->map(fn ($site): array => [
            'id' => $site->id,
            'name' => $site->identifier ? $site->name.' ('.$site->identifier.')' : $site->name,
        ])->values());
    }

    public function clientUpdate(SaveContractorClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->validated());

        return redirect()
            ->route('contractor.client.edit', $client)
            ->with('success', 'Client updated successfully');
    }

    public function clientDelete(Request $request, Client $client): RedirectResponse
    {
        $request->user()->checkPermission('client.edit');
        $contractor = $this->contractor();
        $this->ensureContractorClient($contractor->id, $client);

        $contractor->clients()->detach($client->id);

        if ($client->contractors()->doesntExist()) {
            $client->delete();
        }

        return redirect()
            ->route('contractor.client.list')
            ->with('success', 'Client removed successfully');
    }

    public function clientAssignSite(Request $request, Client $client): RedirectResponse
    {
        $request->user()->checkPermission('client.edit');
        $contractor = $this->contractor();
        $this->ensureContractorClient($contractor->id, $client);

        $validated = $request->validate([
            'site_id' => ['required', 'uuid'],
            'owner' => ['required', 'in:1,2'],
        ]);

        $site = $contractor->sites()->whereKey($validated['site_id'])->firstOrFail();
        $owner = (int) $validated['owner'];

        if ($site->clients()->whereKey($client->id)->exists()) {
            $site->clients()->updateExistingPivot($client->id, ['owner' => $owner]);
        } else {
            $site->clients()->attach($client->id, ['owner' => $owner]);
        }

        return redirect()
            ->route('contractor.client.edit', $client)
            ->with('success', 'Client assigned to the site.');
    }

    private function ensureContractorClient(string $contractorId, Client $client): void
    {
        $belongs = $client->contractors()->whereKey($contractorId)->exists();

        if (! $belongs) {
            abort(404);
        }
    }
}
