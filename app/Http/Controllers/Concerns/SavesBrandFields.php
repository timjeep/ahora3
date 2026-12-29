<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Currency;
use App\Support\BrandAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

trait SavesBrandFields
{
    /**
     * @return list<array{id: string, name: string}>
     */
    protected function currencyChoices(): array
    {
        return Currency::query()
            ->orderBy('name')
            ->get(['id', 'name', 'symbol'])
            ->map(fn (Currency $currency): array => [
                'id' => $currency->id,
                'name' => trim($currency->name.' '.$currency->symbol),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function brandFileRules(): array
    {
        return [
            'logo' => ['nullable', File::types(['png', 'jpg', 'jpeg', 'webp'])->max(2048)],
            'icon' => ['nullable', File::types(['png', 'jpg', 'jpeg', 'webp'])->max(2048)],
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_icon' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function brandRules(): array
    {
        return [
            'currency_id' => ['nullable', 'uuid', Rule::exists('currencies', 'id')],
            'background_color' => ['nullable', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            ...$this->brandFileRules(),
        ];
    }

    protected function blankBrandInputs(Request $request): void
    {
        $this->clearEmptyBrandFiles($request);

        $blank = [];
        foreach (['currency_id', 'background_color'] as $field) {
            if ($request->exists($field) && $request->input($field) === '') {
                $blank[$field] = null;
            }
        }

        if ($blank !== []) {
            $request->merge($blank);
        }
    }

    protected function clearEmptyBrandFiles(Request $request): void
    {
        foreach (['logo', 'icon'] as $field) {
            if ($request->hasFile($field)) {
                continue;
            }

            $request->files->remove($field);
            $request->request->remove($field);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function withoutBrandFiles(array $validated): array
    {
        unset($validated['logo'], $validated['icon'], $validated['remove_logo'], $validated['remove_icon']);

        return $validated;
    }

    protected function applyBrandImages(Request $request, Model $record): void
    {
        $assets = app(BrandAsset::class);
        $changed = false;

        if ($request->hasFile('logo')) {
            $assets->forget($record, 'logo');
            $record->logo = $assets->store($request->file('logo'), $record, 'logo');
            $changed = true;
        } elseif ($request->boolean('remove_logo')) {
            $assets->forget($record, 'logo');
            $record->logo = null;
            $changed = true;
        }

        if ($request->hasFile('icon')) {
            $assets->forget($record, 'icon');
            $record->favicon = $assets->store($request->file('icon'), $record, 'icon');
            $changed = true;
        } elseif ($request->boolean('remove_icon')) {
            $assets->forget($record, 'icon');
            $record->favicon = null;
            $changed = true;
        }

        if ($changed) {
            $record->save();
        }
    }
}
