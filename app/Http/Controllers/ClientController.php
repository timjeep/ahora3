<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ClientController extends Controller
{
    public function dashboard(Request $request)
    {
        return Inertia::render('client/Dashboard');
    }

    public function clientEdit(Request $request)
    {
        return Inertia::render('client/Edit', [
            'client' => $request->user()->currentRoleable,
            'timezones' => timezone_identifiers_list(),
            'units' => User::$unitSelect,
            'currencies' => array_values(config('services.stripe.currencies', [])),
            'discoverableOptions' => Connection::$discoverableSelect,
            'visibilityOptions' => Connection::$visibilitySelect,
        ]);
    }

    public function clientUpdate(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_email' => ['required', 'email', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'units' => ['nullable', 'string', Rule::in(array_keys(User::$unitSelect))],
            'currency' => ['nullable', 'string', Rule::in(config('services.stripe.currencies', []))],
        ]);
        $client = $request->user()->currentRoleable;
        if (! $client) {
            abort(404);
        }
        $client->fill($validated);
        $client->save();

        return redirect()->route('client.dashboard');
    }
}
