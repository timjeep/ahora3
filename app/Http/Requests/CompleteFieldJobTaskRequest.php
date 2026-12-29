<?php

namespace App\Http\Requests;

use App\Models\FieldJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteFieldJobTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) ($user?->hasPermission('job.do') || $user?->hasPermission('job.edit'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $job = $this->route('job');
        $jobId = $job instanceof FieldJob ? $job->id : $job;

        return [
            'task' => [
                'required',
                'uuid',
                Rule::exists('field_job_task', 'task_template_id')->where('field_job_id', $jobId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'task.required' => 'Choose a task to complete.',
            'task.exists' => 'That task is not on this job.',
        ];
    }
}
