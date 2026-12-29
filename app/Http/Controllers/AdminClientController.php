<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SavesBrandFields;
use App\Models\Client;
use App\Models\User;
use App\Services\OrganizationNotifier;
use App\Support\ClientDateFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminClientController extends Controller
{
    use SavesBrandFields;

    public function __construct(private OrganizationNotifier $organizations) {}

    public function clientList(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/client/List');
    }

    public function clientData(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $query = Client::query()->select(['id', 'name', 'email', 'telephone', 'updated_at']);
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('name', 'like', '%'.$request->string('name').'%');
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['name', 'email', 'updated_at'], true)
            ? $request->input('sortBy')
            : 'name';
        $request->merge([
            'sortBy' => $sortBy,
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
        $this->ensureAdmin($request);

        return Inertia::render('admin/client/Edit', $this->formProps(null));
    }

    public function clientCreate(Request $request): RedirectResponse
    {
        $this->ensureAdmin($request);
        $client = Client::query()->create($this->validated($request));
        $this->applyBrandImages($request, $client);
        $this->organizations->organizationCreated($client, $request->user());

        return redirect()->route('admin.client.edit', $client)->with('success', 'Client created.');
    }

    public function clientEdit(Request $request, Client $client): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/client/Edit', $this->formProps($client));
    }

    public function clientUpdate(Request $request, Client $client): RedirectResponse
    {
        $this->ensureAdmin($request);
        $client->update($this->validated($request));
        $this->applyBrandImages($request, $client);

        return redirect()->route('admin.client.edit', $client)->with('success', 'Client saved.');
    }

    public function clientDelete(Request $request, Client $client): RedirectResponse
    {
        $this->ensureAdmin($request);
        $client->delete();

        return redirect()->route('admin.client.list')->with('success', 'Client deleted.');
    }

    public function clientGoto(Request $request, Client $client): RedirectResponse
    {
        $this->ensureAdmin($request);
        $request->session()->put('ui.mode', 'client');
        $request->session()->put('current_roleable_type', Client::class);
        $request->session()->put('current_roleable_id', $client->id);

        $user = $request->user();
        $user->current_roleable_type = Client::class;
        $user->current_roleable_id = $client->id;
        $user->timestamps = false;
        $user->save();

        return redirect()->route('client.dashboard');
    }

    /**
     * @return array{client: ?array<string, mixed>, units: array<string, string>, currencies: list<array{id: string, name: string}>}
     */
    private function formProps(?Client $client): array
    {
        return [
            'client' => $client === null ? null : [
                ...$client->only([
                    'id', 'name', 'long_name', 'email', 'telephone', 'units', 'date_format', 'time_format', 'currency_id', 'background_color',
                ]),
                'logo_url' => $client->logoUrl(),
                'icon_url' => $client->faviconUrl(),
            ],
            'units' => User::$unitSelect,
            'currencies' => $this->currencyChoices(),
            'dateFormats' => ClientDateFormat::dateChoices(),
            'timeFormats' => ClientDateFormat::timeChoices(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $this->blankBrandInputs($request);

        return $this->withoutBrandFiles($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'long_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:255'],
            'units' => ['nullable', Rule::in(array_keys(User::$unitSelect))],
            'date_format' => ['nullable', 'string', Rule::in(array_keys(ClientDateFormat::dateChoices()))],
            'time_format' => ['nullable', 'string', Rule::in(array_keys(ClientDateFormat::timeChoices()))],
            ...$this->brandRules(),
        ]));
    }

    private function ensureAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(401);
        }
    }
}
