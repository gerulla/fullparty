<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\User;
use App\Rules\DiscordInviteUrl;
use App\Services\AuditLogger;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use Illuminate\Support\Arr;

final class RunJoiningInstructions
{
    public static function rules(): array
    {
        return [
            'joining_instructions' => ['sometimes', 'nullable', 'array:discord_required,invite_url,voice,channel,gather_minutes,extra_steps'],
            'joining_instructions.discord_required' => ['required_with:joining_instructions', 'boolean'],
            'joining_instructions.invite_url' => ['required_if:joining_instructions.discord_required,true', 'nullable', 'url:http,https', 'max:500', new DiscordInviteUrl],
            'joining_instructions.voice' => ['required_with:joining_instructions', 'in:none,listen,mic'],
            'joining_instructions.channel' => ['required_if:joining_instructions.voice,listen,mic', 'nullable', 'string', 'max:100'],
            'joining_instructions.gather_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'joining_instructions.extra_steps' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function normalize(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        $discord = (bool) ($data['discord_required'] ?? false);
        $voice = $data['voice'] ?? 'none';

        return [
            'discord_required' => $discord,
            'invite_url' => $discord ? ($data['invite_url'] ?? null) : null,
            'voice' => $voice,
            'channel' => $voice === 'none' ? null : $data['channel'],
            'gather_minutes' => isset($data['gather_minutes']) ? (int) $data['gather_minutes'] : null,
            'extra_steps' => $data['extra_steps'] ?? null,
        ];
    }

    public static function forOverview(array $instructions, bool $placed): array
    {
        return $placed ? $instructions : Arr::only($instructions, ['discord_required', 'voice', 'gather_minutes']);
    }

    public function __construct(private readonly AuditLogger $audit) {}

    public function saveDefaults(Group $group, User $actor, ?array $instructions): void
    {
        abort_unless($group->hasAdminAccess($actor->id), 403);
        $group->default_joining_instructions = $instructions;
        if ($group->isDirty('default_joining_instructions')) {
            $group->save();
            $this->audit->log(action: 'group.updated', severity: AuditSeverity::MODERATION_CHANGE,
                scopeType: AuditScope::GROUP, scopeId: $group->id, message: 'audit_log.events.group.updated',
                actor: $actor, subject: $group, metadata: ['changed_fields' => ['default_joining_instructions']]);
        }
    }
}
