<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ContractorController extends Controller
{
    public function dashboard(Request $request)
    {
        return Inertia::render('contractor/Dashboard');
    }

    public function contractorEdit(Request $request)
    {
        return Inertia::render('contractor/Edit', [
            'contractor' => $request->user()->currentRoleable,
            'timezones' => timezone_identifiers_list(),
            'units' => User::$unitSelect,
            'currencies' => array_values(config('services.stripe.currencies', [])),
            'discoverableOptions' => Connection::$discoverableSelect,
            'visibilityOptions' => Connection::$visibilitySelect,
        ]);
    }

    public function contractorUpdate(Request $request)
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
        $contractor = $request->user()->currentRoleable;
        if (! $contractor) {
            abort(404);
        }
        $contractor->fill($validated);
        $contractor->save();

        return redirect()->route('contractor.dashboard');
    }
}
