<?php

namespace App\Http\Requests;

use App\Models\FieldJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveFieldJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('job.edit');
    }

    protected function prepareForValidation(): void
    {
        $taskIds = $this->input('task_template_ids');
        if (! is_array($taskIds) || $taskIds === []) {
            $taskIds = array_filter([$this->input('task_template_id')]);
        }

        $this->merge([
            'task_template_ids' => array_values($taskIds),
            'client_id' => $this->input('client_id') ?: null,
            'vehicle_id' => $this->input('vehicle_id') ?: null,
            'po_number' => $this->filled('po_number') ? $this->input('po_number') : null,
            'scope' => $this->filled('scope') ? $this->input('scope') : null,
            'notes' => $this->filled('notes') ? $this->input('notes') : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contractorId = $this->user()?->current_roleable_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'task_template_ids' => ['required', 'array', 'min:1'],
            'task_template_ids.*' => [
                'uuid',
                'distinct',
                Rule::exists('task_templates', 'id')->where('contractor_id', $contractorId),
            ],
            'assigned_on' => ['required', 'date_format:Y-m-d'],
            'site_id' => [
                'required',
                'uuid',
                Rule::exists('sites', 'id')->where('contractor_id', $contractorId),
            ],
            'client_id' => [
                'required',
                'uuid',
                Rule::exists('contractor_client', 'client_id')->where('contractor_id', $contractorId),
            ],
            'vehicle_id' => [
                'nullable',
                'uuid',
                Rule::exists('vehicles', 'id')->where('contractor_id', $contractorId),
            ],
            'po_number' => ['nullable', 'string', 'max:255'],
            'scope' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'assignee_ids' => ['required', 'array', 'min:1'],
            'assignee_ids.*' => ['uuid', 'distinct', 'exists:users,id'],
            'status' => ['nullable', Rule::in(FieldJob::STATUSES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee_ids.required' => 'Select at least one crew member.',
            'assignee_ids.min' => 'Select at least one crew member.',
        ];
    }
}
