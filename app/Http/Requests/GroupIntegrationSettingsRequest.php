<?php

namespace App\Http\Requests;

use App\Models\GroupIntegration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GroupIntegrationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('group')->isOwnedBy($this->user()?->id);
    }

    public function rules(): array
    {
        $create = $this->isMethod('post');

        return [
            'name' => $create ? ['required', 'string', 'max:100'] : ['prohibited'],
            'mode' => $create ? ['prohibited'] : ['required', Rule::in(['development', 'production'])],
            'scopes' => ['required', 'array', 'min:1', 'max:'.count(GroupIntegration::SCOPES),
                function ($attribute, $value, $fail) {
                    if (is_array($value) && in_array('discord:read', $value, true) && ! in_array('members:read', $value, true)) {
                        $fail(__('group_api_settings.members_required'));
                    }
                }],
            'scopes.*' => ['required', 'string', 'distinct', Rule::in(GroupIntegration::SCOPES)],
            'confirm_member_prompt' => ['sometimes', 'boolean'],
        ];
    }
}
