<?php

namespace App\Http\Requests;

use App\Models\SiteEvent;
use App\Rules\SafeImageDimensions;
use App\Services\SiteEvents\SiteEventOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSiteEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    public function rules(): array
    {
        $event = $this->route('siteEvent');
        $key = ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_-]*$/D', 'distinct:strict'];
        $date = 'date_format:Y-m-d\\TH:i';

        return [
            'revision' => [$event ? 'required' : 'nullable', 'integer', 'min:1'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('site_events')->ignore($event?->id)],
            'page_key' => ['nullable', 'string', 'max:100'],
            'translations' => ['required', 'array:en,de,fr,ja'],
            'translations.en.title' => ['required', 'string', 'max:160'],
            'translations.*' => ['array:title,description'],
            'translations.*.title' => ['nullable', 'string', 'max:160'],
            'translations.*.description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['nullable', $date],
            'ends_at' => ['nullable', $date, Rule::when($this->filled('starts_at'), 'after:starts_at')],
            'group_mode' => ['required', Rule::in(SiteEvent::GROUP_MODES)],
            'group_ids' => ['array', 'list', 'max:250'],
            'group_ids.*' => ['integer', 'min:1', 'distinct'],
            'public_only' => ['required', 'boolean'],
            'allow_external' => ['required', 'boolean'],
            'require_tag' => ['required', 'boolean'],
            'activity_type_ids' => ['array', 'list'],
            'activity_type_ids.*' => ['integer', 'min:1', 'distinct'],
            'tracking_sets' => ['array', 'list', 'max:30'],
            'tracking_sets.*' => ['array:key,stat,rank_by,activity_type_id,milestone_key,achievement_id'],
            'tracking_sets.*.key' => $key,
            'tracking_sets.*.stat' => ['required', Rule::in(array_keys(SiteEventOptions::STATS))],
            'tracking_sets.*.rank_by' => ['required', 'string'],
            'tracking_sets.*.activity_type_id' => ['nullable', 'integer', 'min:1'],
            'tracking_sets.*.milestone_key' => ['nullable', 'string', 'max:150'],
            'tracking_sets.*.achievement_id' => ['required_if:tracking_sets.*.stat,achievement', 'nullable', 'integer', 'min:1'],
            'images' => ['array', 'list', 'max:20'],
            'images.*' => ['array:key,source,file'],
            'images.*.key' => $key,
            'images.*.source' => ['nullable', 'string', 'distinct:strict', Rule::in(array_keys($event?->images ?? []))],
            'images.*.file' => ['required_without:images.*.source', 'nullable', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp', new SafeImageDimensions],
        ];
    }
}
