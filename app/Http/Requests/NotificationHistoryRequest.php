<?php

namespace App\Http\Requests;

use App\Support\Notifications\NotificationCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NotificationHistoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['read', 'unread'])],
            'category' => ['nullable', Rule::in(NotificationCategory::VALUES)],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->only(['q', 'status', 'category']);
    }
}
