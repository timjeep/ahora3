<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SavesBrandFields;
use App\Models\Client;
use App\Models\User;
use App\Support\ClientDateFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    use SavesBrandFields;

    public function dashboard(Request $request)
    {
        return Inertia::render('client/Dashboard');
    }

    public function show(Request $request): Response
    {
        return Inertia::render('client/View', $this->brandProps($request));
    }

    public function clientEdit(Request $request): Response
    {
        $request->user()->checkPermission('client.edit');
        $brand = $this->brandProps($request);
        $client = $this->client($request);
        $client->unsetRelation('currency');
        $client->unsetRelation('country');

        return Inertia::render('client/Edit', [
            ...$brand,
            'client' => $client,
            'timezones' => timezone_identifiers_list(),
            'units' => User::$unitSelect,
            'currencies' => $this->currencyChoices(),
            'dateFormats' => ClientDateFormat::dateChoices(),
            'timeFormats' => ClientDateFormat::timeChoices(),
        ]);
    }

    public function clientUpdate(Request $request): RedirectResponse
    {
        $request->user()->checkPermission('client.edit');
        $client = $this->client($request);
        $this->blankBrandInputs($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'units' => ['nullable', 'string', Rule::in(array_keys(User::$unitSelect))],
            'date_format' => ['nullable', 'string', Rule::in(array_keys(ClientDateFormat::dateChoices()))],
            'time_format' => ['nullable', 'string', Rule::in(array_keys(ClientDateFormat::timeChoices()))],
            'currency_id' => ['nullable', 'uuid', Rule::exists('currencies', 'id')],
            'background_color' => ['nullable', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            ...$this->brandFileRules(),
        ]);
        $client->fill($this->withoutBrandFiles($validated));
        $client->save();
        $this->applyBrandImages($request, $client);

        return redirect()->route('client.show');
    }

    /**
     * @return array<string, mixed>
     */
    private function brandProps(Request $request): array
    {
        $client = $this->client($request);
        $client->loadMissing('currency:id,name,symbol', 'country:code,name');

        return [
            'organization' => [
                'name' => $client->name,
                'email' => $client->email,
                'telephone' => $client->telephone,
                'country' => $client->country?->name ?? $client->country_code,
                'units' => User::$unitSelect[$client->units] ?? $client->units,
                'date_format' => ClientDateFormat::label($client->date_format, $client->time_format),
                'currency' => $client->currency === null ? null : trim($client->currency->name.' '.$client->currency->symbol),
                'background_color' => $client->background_color,
            ],
            'logoUrl' => $client->logoUrl(),
            'iconUrl' => $client->faviconUrl(),
            'canEdit' => $request->user()->hasPermission('client.edit'),
        ];
    }

    private function client(Request $request): Client
    {
        $client = $request->user()->currentRoleable;
        if (! $client instanceof Client) {
            abort(404);
        }

        return $client;
    }
}
