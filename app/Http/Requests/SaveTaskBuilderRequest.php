<?php

namespace App\Http\Requests;

use App\Models\Form;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTaskBuilderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('form.edit');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'report_format_id' => $this->input('report_format_id') ?: null,
            'task_type' => $this->input('task_type') ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contractorId = $this->user()?->current_roleable_id;
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'definition' => ['required', 'array'],
            'placement' => ['nullable', 'array'],
            'task_type' => ['required', Rule::in(array_keys(TaskTemplate::TYPES))],
            'report_format_id' => [
                'nullable',
                'uuid',
                Rule::exists('report_formats', 'id')->where('contractor_id', $contractorId),
            ],
        ];

        $task = $this->route('task');
        if ($this->routeIs('task.builder') && $task instanceof TaskTemplate && $task->form?->status === Form::STATUS_PUBLISHED && ! $this->boolean('autosave')) {
            $rules['apply_to'] = ['required', Rule::in(['new', 'open', 'all'])];
        }
        $rules['autosave'] = ['sometimes', 'boolean'];

        foreach (FormDefinition::rules() as $key => $rule) {
            $rules['definition.'.$key] = $rule;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter a task name.',
            'task_type.required' => 'Select a task type.',
        ];
    }
}
