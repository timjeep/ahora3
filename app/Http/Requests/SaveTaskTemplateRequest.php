<?php

namespace App\Http\Requests;

use App\Models\Form;
use App\Support\FormDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTaskTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('form.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contractorId = $this->user()?->current_roleable_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'form_id' => [
                'required',
                'uuid',
                Rule::exists('forms', 'id')->where(function ($query) use ($contractorId): void {
                    $query->where('contractor_id', $contractorId)
                        ->whereNotNull('published_version_id');
                }),
            ],
            'section_kinds' => ['nullable', 'array'],
            'section_kinds.*' => ['string', Rule::in(FormDefinition::KINDS)],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $form = Form::query()->find($this->input('form_id'));
            if (! $form) {
                return;
            }

            $available = FormDefinition::kinds($form->publishedVersion?->definition ?? $form->definition ?? []);
            foreach ($this->input('section_kinds', []) as $kind) {
                if (! in_array($kind, $available, true)) {
                    $validator->errors()->add('section_kinds', 'The form does not include a '.$kind.' section.');
                }
            }
        });
    }
}
