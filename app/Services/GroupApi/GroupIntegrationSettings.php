<?php

namespace App\Services\GroupApi;

use App\Models\Group;
use App\Models\GroupIntegration;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GroupIntegrationSettings
{
    public function __construct(private readonly AuditLogger $audit, private readonly GroupApiSandbox $sandbox) {}

    /** A key is disclosed only in the response to the request that minted it. */
    public function create(Group $group, User $owner, string $name, array $scopes): array
    {
        return DB::transaction(function () use ($group, $owner, $name, $scopes) {
            $this->lockOwner($group, $owner);
            $integration = new GroupIntegration([
                'group_id' => $group->id,
                'mode' => 'development',
                'name' => $name,
                'scopes' => $scopes,
            ]);
            $key = $this->issue($integration, 'development');
            $integration->save();
            $this->record($integration, $owner, 'created');

            return ['id' => $integration->id, 'key' => $key, 'environment' => 'development'];
        });
    }

    public function configure(Group $group, User $owner, int $id, array $data): array
    {
        return DB::transaction(function () use ($group, $owner, $id, $data) {
            $integration = $this->lockIntegration($group, $owner, $id);
            $wasRequesting = $integration->mode === 'production' && $integration->permits('discord:read');
            $integration->fill(['mode' => $data['mode'], 'scopes' => $data['scopes']]);
            if (! $wasRequesting && $integration->mode === 'production' && $integration->permits('discord:read')
                && ! ($data['confirm_member_prompt'] ?? false)) {
                throw ValidationException::withMessages(['confirm_member_prompt' => __('group_api_settings.production_warning')]);
            }

            $key = null;
            if ($integration->mode === 'production' && $integration->production_activated_at === null) {
                $key = $this->issue($integration, 'production');
                $integration->production_activated_at = now();
            }
            $integration->save();
            $this->record($integration, $owner, 'configured', ['mode' => $integration->mode, 'scopes' => $integration->scopes]);

            return ['id' => $id, 'key' => $key, 'environment' => $integration->mode];
        });
    }

    public function key(Group $group, User $owner, int $id, string $environment, bool $revoke): array
    {
        return DB::transaction(function () use ($group, $owner, $id, $environment, $revoke) {
            $integration = $this->lockIntegration($group, $owner, $id);
            abort_if(! $revoke && $environment === 'production' && $integration->mode !== 'production', 409);
            $key = null;
            if ($revoke) {
                $column = $environment === 'development' ? 'dev_key_hash' : 'prod_key_hash';
                $integration->{$column} = null;
            } else {
                $key = $this->issue($integration, $environment);
            }
            $integration->save();
            $this->record($integration, $owner, $revoke ? 'key_revoked' : 'key_issued', ['environment' => $environment]);

            return ['id' => $id, 'environment' => $environment, 'key' => $key];
        });
    }

    public function addMockRun(Group $group, User $owner, int $id, string $template, string $status): int
    {
        return DB::transaction(fn () => $this->sandbox->addRun($this->lockIntegration($group, $owner, $id), $template, $status));
    }

    public function delete(Group $group, User $owner, int $id): void
    {
        DB::transaction(function () use ($group, $owner, $id) {
            $integration = $this->lockIntegration($group, $owner, $id);
            $this->record($integration, $owner, 'deleted');
            $integration->delete();

            DB::afterCommit(function () use ($integration) {
                try {
                    $this->sandbox->clear($integration);
                } catch (\Throwable $exception) {
                    // The daily orphan cleanup retries if the separate sandbox store is unavailable.
                    report($exception);
                }
            });
        });
    }

    private function lockOwner(Group $group, User $actor): void
    {
        abort_unless(Group::query()->lockForUpdate()->findOrFail($group->id)->isOwnedBy($actor->id), 403);
    }

    private function lockIntegration(Group $group, User $owner, int $id): GroupIntegration
    {
        $this->lockOwner($group, $owner);

        return GroupIntegration::query()->where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
    }

    private function issue(GroupIntegration $integration, string $environment): string
    {
        $key = GroupIntegration::mintKey($environment);
        $column = $environment === 'development' ? 'dev_key_hash' : 'prod_key_hash';
        $integration->{$column} = hash('sha256', $key);

        return $key;
    }

    private function record(GroupIntegration $integration, User $owner, string $action, array $metadata = []): void
    {
        $this->audit->log(action: 'group.integration.'.$action, severity: AuditSeverity::MODERATION_CHANGE,
            scopeType: AuditScope::GROUP, scopeId: $integration->group_id, message: 'group_api_settings.audit_'.$action,
            actor: $owner, subject: $integration, metadata: $metadata + ['name' => $integration->name]);
    }
}
