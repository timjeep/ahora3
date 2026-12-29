<?php

namespace App\Http\Requests;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Site;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UpdateSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user?->hasPermission('site.edit')) {
            return false;
        }

        $site = Site::find($this->route('site'));
        if (! $site) {
            return false;
        }

        $roleable = $user->currentRoleable;

        return match (true) {
            $roleable instanceof Contractor => $roleable->sites()->whereKey($site->id)->exists(),
            $roleable instanceof Client => $roleable->sites()->whereKey($site->id)->exists(),
            default => false,
        };
    }

    protected function prepareForValidation(): void
    {
        $ownerId = $this->input('owner_id');
        if (is_array($ownerId)) {
            $this->merge(['owner_id' => $ownerId['id'] ?? null]);
        }

        $colocateIds = $this->input('colocate_ids', []);
        if (is_array($colocateIds)) {
            $this->merge([
                'colocate_ids' => collect($colocateIds)
                    ->map(fn ($item) => is_array($item) ? ($item['id'] ?? null) : $item)
                    ->filter()
                    ->values()
                    ->all(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $site = Site::findOrFail($this->route('site'));

        $contractorId = $site->contractor_id;

        $allowedClientIds = DB::table('contractor_client')
            ->where('contractor_id', $contractorId)
            ->pluck('client_id')
            ->all();

        return [
            'identifier' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sites', 'identifier')
                    ->where('contractor_id', $contractorId)
                    ->ignore($site->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'island' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'size:2', 'exists:countries,code'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'owner_id' => ['required', 'uuid', Rule::in($allowedClientIds)],
            'colocate_ids' => ['nullable', 'array'],
            'colocate_ids.*' => ['uuid', 'distinct', Rule::in($allowedClientIds), Rule::notIn([$this->input('owner_id')])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'owner_id.required' => 'A client owner is required.',
            'colocate_ids.*.not_in' => 'A colocation client cannot be the same as the owner.',
        ];
    }
}
