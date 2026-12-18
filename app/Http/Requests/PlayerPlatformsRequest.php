<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlayerPlatformsRequest extends FormRequest
{
    private const PLATFORMS = ['pc', 'mac', 'ps5', 'steam', 'xbox', 'switch'];

    public function rules(): array
    {
        return self::platformRules();
    }

    public static function platformRules(): array
    {
        return [
            'platforms' => ['required', 'array', 'list', 'min:1', 'max:'.count(self::PLATFORMS)],
            'platforms.*' => ['required', 'string', 'distinct', Rule::in(self::PLATFORMS)],
        ];
    }
}
