<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SavesBrandFields;
use App\Models\Contractor;
use App\Models\User;
use App\Services\OrganizationNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminContractorController extends Controller
{
    use SavesBrandFields;

    public function __construct(private OrganizationNotifier $organizations) {}

    public function contractorList(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/contractor/List');
    }

    public function contractorData(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $query = Contractor::query()->select(['id', 'name', 'email', 'domain', 'active', 'updated_at']);
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('name', 'like', '%'.$request->string('name').'%');
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['name', 'domain', 'active', 'updated_at'], true)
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

    public function contractorNew(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/contractor/Edit', $this->formProps(null));
    }

    public function contractorCreate(Request $request): RedirectResponse
    {
        $this->ensureAdmin($request);
        $contractor = Contractor::query()->create($this->validated($request));
        $this->applyBrandImages($request, $contractor);
        $this->organizations->organizationCreated($contractor, $request->user());

        return redirect()->route('admin.contractor.edit', $contractor)->with('success', 'Contractor created.');
    }

    public function contractorEdit(Request $request, Contractor $contractor): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/contractor/Edit', $this->formProps($contractor));
    }

    public function contractorUpdate(Request $request, Contractor $contractor): RedirectResponse
    {
        $this->ensureAdmin($request);
        $contractor->update($this->validated($request));
        $this->applyBrandImages($request, $contractor);

        return redirect()->route('admin.contractor.edit', $contractor)->with('success', 'Contractor saved.');
    }

    public function contractorDelete(Request $request, Contractor $contractor): RedirectResponse
    {
        $this->ensureAdmin($request);
        $contractor->delete();

        return redirect()->route('admin.contractor.list')->with('success', 'Contractor deleted.');
    }

    public function contractorGoto(Request $request, Contractor $contractor): RedirectResponse
    {
        $this->ensureAdmin($request);
        $this->switchRoleable($request, Contractor::class, $contractor->id, 'contractor');

        return redirect()->route('contractor.dashboard');
    }

    /**
     * @return array{contractor: ?array<string, mixed>, units: array<string, string>, currencies: list<array{id: string, name: string}>}
     */
    private function formProps(?Contractor $contractor): array
    {
        return [
            'contractor' => $contractor === null ? null : [
                ...$contractor->only([
                    'id', 'name', 'email', 'telephone', 'domain', 'domain2', 'active', 'units', 'currency_id', 'background_color',
                ]),
                'logo_url' => $contractor->logoUrl(),
                'icon_url' => $contractor->faviconUrl(),
            ],
            'units' => User::$unitSelect,
            'currencies' => $this->currencyChoices(),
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
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:255'],
            'domain' => ['nullable', 'string', 'max:255'],
            'domain2' => ['nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
            'units' => ['nullable', Rule::in(array_keys(User::$unitSelect))],
            ...$this->brandRules(),
        ]));
    }

    private function ensureAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(401);
        }
    }

    private function switchRoleable(Request $request, string $type, string $id, string $mode): void
    {
        $request->session()->put('ui.mode', $mode);
        $request->session()->put('current_roleable_type', $type);
        $request->session()->put('current_roleable_id', $id);

        $user = $request->user();
        $user->current_roleable_type = $type;
        $user->current_roleable_id = $id;
        $user->timestamps = false;
        $user->save();
    }
}
