<?php

namespace App\Http\Requests;

use App\Rules\RecaptchaRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreContactRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'subject' => ['required', 'string', 'max:200'],
            'details' => ['required', 'string', 'max:5000'],
            'grecaptcha_response' => ['required', 'string', new RecaptchaRule],
        ];

        if ($this->user() === null) {
            $rules['name'] = ['required', 'string', 'max:200'];
            $rules['email'] = ['required', 'string', 'email', 'max:255'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('contact.name_required'),
            'email.required' => __('contact.email_required'),
            'email.email' => __('contact.email_invalid'),
            'subject.required' => __('contact.subject_required'),
            'details.required' => __('contact.details_required'),
        ];
    }
}
