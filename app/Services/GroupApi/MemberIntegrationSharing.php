<?php

namespace App\Services\GroupApi;

use App\Models\Group;
use App\Models\GroupIntegration;
use App\Models\GroupIntegrationConsent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MemberIntegrationSharing
{
    public const WORDING_VERSION = 'medas-discord-v1';

    public function __construct(private readonly AuditLogger $audit) {}

    /** Present one decision at a time, including on the first visit after joining. */
    public function next(User $user): ?array
    {
        if (! $user->hasVerifiedEmail() || ! $user->discordUserIntegration()->exists()) {
            return null;
        }
        $integration = $this->requesting(GroupIntegration::query())
            ->whereHas('group', fn (Builder $groups) => $groups
                ->whereDoesntHave('bans', fn (Builder $bans) => $bans->where('user_id', $user->id))
                ->where(fn (Builder $members) => $members->where('owner_id', $user->id)
                    ->orWhereHas('memberships', fn (Builder $query) => $query->where('user_id', $user->id))))
            ->whereDoesntHave('consents', fn (Builder $consents) => $consents->where('user_id', $user->id))
            ->with('group:id,name,slug')->orderBy('id')->first();

        return $integration ? [
            'id' => $integration->id,
            'name' => $integration->name,
            'group' => $integration->group->only(['name', 'slug']),
        ] : null;
    }

    public function choices(Group $group, User $user): array
    {
        abort_unless($group->hasMember($user->id) && ! $group->isBanned($user->id), 403);
        $connected = $user->discordUserIntegration()->exists();

        return GroupIntegration::query()->where('group_id', $group->id)
            ->where(fn (Builder $query) => $this->requesting($query)->orWhereHas('consents', fn (Builder $decisions) => $decisions->where('user_id', $user->id)))
            ->with(['consents' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderBy('name')->orderBy('id')->get()->map(fn (GroupIntegration $integration) => [
                'id' => $integration->id,
                'name' => $integration->name,
                'granted' => $integration->consents->first()?->granted,
                'can_share' => $connected && $integration->mode === 'production' && $integration->permits('members:read') && $integration->permits('discord:read'),
            ])->all();
    }

    public function decide(Group $group, User $user, int $id, bool $granted): void
    {
        DB::transaction(function () use ($group, $user, $id, $granted) {
            abort_unless($group->hasMember($user->id) && ! $group->isBanned($user->id), 403);
            $integration = GroupIntegration::query()->where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
            $previous = $integration->consents()->where('user_id', $user->id)->first();
            $canShare = $integration->mode === 'production' && $integration->permits('members:read')
                && $integration->permits('discord:read') && $user->discordUserIntegration()->exists();
            // A member can withdraw a saved grant even while the integration is paused or Discord is disconnected.
            abort_unless($canShare || (! $granted && $previous !== null), 409);
            if ($previous?->granted === $granted && $previous->wording_version === self::WORDING_VERSION) {
                return;
            }

            GroupIntegrationConsent::query()->updateOrCreate(['group_integration_id' => $id, 'user_id' => $user->id], [
                'granted' => $granted, 'decided_at' => now(), 'wording_version' => self::WORDING_VERSION,
            ]);
            $this->audit->log(
                action: 'user.integration.discord_sharing',
                severity: AuditSeverity::INFO,
                scopeType: AuditScope::USER,
                scopeId: $user->id,
                message: 'group_api_consent.audit',
                actor: $user,
                subject: $integration,
                metadata: [
                    'group_id' => $group->id, 'integration_name' => $integration->name,
                    'granted' => $granted, 'wording_version' => self::WORDING_VERSION,
                ],
            );
        });
    }

    private function requesting(Builder $query): Builder
    {
        return $query->where('mode', 'production')->whereJsonContains('scopes', 'members:read')->whereJsonContains('scopes', 'discord:read');
    }
}
