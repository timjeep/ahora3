<?php

namespace App\Http\Requests;

use App\Models\Contractor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->hasPermission('site.edit') === true
            && $user->currentRoleable instanceof Contractor;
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
        /** @var Contractor $contractor */
        $contractor = $this->user()->currentRoleable;

        $allowedClientIds = DB::table('contractor_client')
            ->where('contractor_id', $contractor->id)
            ->pluck('client_id')
            ->all();

        return [
            'identifier' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sites', 'identifier')->where('contractor_id', $contractor->id),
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
