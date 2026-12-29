<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SavesBrandFields;
use App\Models\Contractor;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContractorController extends Controller
{
    use SavesBrandFields;

    public function dashboard(Request $request)
    {
        return Inertia::render('contractor/Dashboard');
    }

    public function show(Request $request): Response
    {
        return Inertia::render('contractor/View', $this->brandProps($request));
    }

    public function contractorEdit(Request $request): Response
    {
        $request->user()->checkPermission('contractor.edit');
        $brand = $this->brandProps($request);
        $contractor = $this->contractor($request);
        $contractor->unsetRelation('currency');
        $contractor->unsetRelation('country');

        return Inertia::render('contractor/Edit', [
            ...$brand,
            'contractor' => $contractor,
            'timezones' => timezone_identifiers_list(),
            'units' => User::$unitSelect,
            'currencies' => $this->currencyChoices(),
        ]);
    }

    public function contractorUpdate(Request $request): RedirectResponse
    {
        $request->user()->checkPermission('contractor.edit');
        $contractor = $this->contractor($request);
        $this->blankBrandInputs($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'units' => ['nullable', 'string', Rule::in(array_keys(User::$unitSelect))],
            'currency_id' => ['nullable', 'uuid', Rule::exists('currencies', 'id')],
            'background_color' => ['nullable', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            ...$this->brandFileRules(),
        ]);
        $contractor->fill($this->withoutBrandFiles($validated));
        $contractor->save();
        $this->applyBrandImages($request, $contractor);

        return redirect()->route('contractor.show');
    }

    /**
     * @return array<string, mixed>
     */
    private function brandProps(Request $request): array
    {
        $contractor = $this->contractor($request);
        $contractor->loadMissing('currency:id,name,symbol', 'country:code,name');

        return [
            'organization' => [
                'name' => $contractor->name,
                'email' => $contractor->email,
                'telephone' => $contractor->telephone,
                'country' => $contractor->country?->name ?? $contractor->country_code,
                'units' => User::$unitSelect[$contractor->units] ?? $contractor->units,
                'currency' => $contractor->currency === null ? null : trim($contractor->currency->name.' '.$contractor->currency->symbol),
                'background_color' => $contractor->background_color,
            ],
            'logoUrl' => $contractor->logoUrl(),
            'iconUrl' => $contractor->faviconUrl(),
            'canEdit' => $request->user()->hasPermission('contractor.edit'),
        ];
    }

    private function contractor(Request $request): Contractor
    {
        $contractor = $request->user()->currentRoleable;
        if (! $contractor instanceof Contractor) {
            abort(404);
        }

        return $contractor;
    }
}
