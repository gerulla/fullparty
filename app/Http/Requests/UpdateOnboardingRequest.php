<?php

namespace App\Http\Requests;

use App\Models\UserOnboardingState;
use App\Rules\SafeImageDimensions;
use App\Support\Input\RequestTextInputSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOnboardingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        app(RequestTextInputSanitizer::class)->sanitize($this, ['name']);
    }

    public function rules(): array
    {
        $rules = [
            'from_step' => ['required', Rule::in(UserOnboardingState::STEPS)],
            'current_step' => ['required', Rule::in(UserOnboardingState::STEPS)],
        ];
        if ($this->input('from_step') === 'profile' && $this->input('current_step') === 'platforms') {
            $rules['name'] = ['sometimes', 'required', 'string', 'max:255'];
            $image = ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', new SafeImageDimensions];
            $rules['profile_picture'] = $rules['background_image'] = $image;
        }
        if ($this->input('from_step') === 'platforms' && $this->input('current_step') === 'email') {
            $rules += PlayerPlatformsRequest::platformRules();
        }
        if ($this->input('from_step') === 'email' && $this->input('current_step') === 'overview') {
            $rules['email_notifications'] = ['required', 'boolean'];
        }

        return $rules;
    }
}
