<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSettingRequest;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminSettingController extends Controller
{
    public function settingList(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/setting/List');
    }

    public function settingData(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $query = Setting::query();
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('key', 'like', '%'.$request->string('name').'%');
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['key', 'type', 'updated_at'], true)
            ? $request->input('sortBy')
            : 'key';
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

    public function settingNew(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/setting/Edit', $this->formProps());
    }

    public function settingCreate(SaveSettingRequest $request): RedirectResponse
    {
        $this->ensureAdmin($request);
        $setting = Setting::query()->create($request->settingAttributes());

        return redirect()->route('admin.setting.edit', $setting)->with('success', 'Setting saved.');
    }

    public function settingEdit(Request $request, Setting $setting): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/setting/Edit', $this->formProps($setting));
    }

    public function settingUpdate(SaveSettingRequest $request, Setting $setting): RedirectResponse
    {
        $this->ensureAdmin($request);
        $setting->update($request->settingAttributes());

        return redirect()->route('admin.setting.edit', $setting)->with('success', 'Setting saved.');
    }

    public function settingDelete(Request $request, Setting $setting): RedirectResponse
    {
        $this->ensureAdmin($request);
        $setting->delete();

        return redirect()->route('admin.setting.list')->with('success', 'Setting deleted.');
    }

    public function settingOptions(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $model = $request->validate([
            'model' => ['required', 'string', Rule::in(array_keys(Setting::MODELS))],
        ])['model'];

        $class = Setting::MODELS[$model];
        $keyName = (new $class)->getKeyName();

        $options = $class::query()
            ->orderBy('name')
            ->get([$keyName, 'name'])
            ->map(fn (object $record): array => [
                'id' => (string) $record->getAttribute($keyName),
                'name' => (string) $record->getAttribute('name'),
            ])
            ->values();

        return response()->json($options);
    }

    /**
     * @return array{setting: ?array<string, mixed>, types: list<array{value: string, name: string}>, models: list<array{value: string, name: string}>}
     */
    private function formProps(?Setting $setting = null): array
    {
        return [
            'setting' => $setting ? [
                'id' => $setting->id,
                'key' => $setting->key,
                'type' => $setting->type,
                'value' => $setting->type === Setting::TYPE_BOOLEAN ? $setting->value === '1' : $setting->value,
                'model' => $setting->model_type,
                'model_id' => $setting->model_id,
            ] : null,
            'types' => Setting::typeChoices(),
            'models' => Setting::modelChoices(),
        ];
    }

    private function ensureAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(401);
        }
    }
}
