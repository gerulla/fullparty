<?php

namespace App\Services\SiteEvents;

use App\Models\SiteEvent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ManagedImageStorage;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class SiteEventService
{
    public function __construct(
        private readonly SiteEventOptions $options,
        private readonly ManagedImageStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function save(User $actor, array $data, ?SiteEvent $existing = null): SiteEvent
    {
        try {
            return DB::transaction(function () use ($actor, $data, $existing) {
                $event = $existing ? $this->lock($existing, (int) $data['revision']) : new SiteEvent;
                $event->fill([
                    'slug' => $data['slug'],
                    'page_key' => $data['page_key'] ?? null,
                    'translations' => $data['translations'],
                    'starts_at' => $data['starts_at'] ?? null,
                    'ends_at' => $data['ends_at'] ?? null,
                    'group_mode' => $data['group_mode'],
                    'group_ids' => $data['group_mode'] === 'selected' ? array_map('intval', $data['group_ids'] ?? []) : [],
                    'public_only' => $data['public_only'],
                    'allow_external' => $data['allow_external'],
                    'require_tag' => $data['require_tag'],
                    'activity_type_ids' => array_map('intval', $data['activity_type_ids'] ?? []),
                    'tracking_sets' => array_map(static fn ($set) => [
                        'key' => $set['key'],
                        'stat' => $set['stat'],
                        'rank_by' => $set['rank_by'],
                        'activity_type_id' => isset($set['activity_type_id']) ? (int) $set['activity_type_id'] : null,
                        'milestone_key' => $set['stat'] === 'milestone_kills' ? ($set['milestone_key'] ?? null) : null,
                        'achievement_id' => $set['stat'] === 'achievement' ? (int) $set['achievement_id'] : null,
                    ], $data['tracking_sets'] ?? []),
                ]);
                $this->options->validate($event, $event->published_at !== null);
                $event->images = $this->syncImages($event->images ?? [], $data['images'] ?? []);
                $event->revision = ($event->revision ?? 0) + 1;
                $event->save();
                $this->record($actor, $event, $existing ? 'updated' : 'created');

                return $event;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (SiteEvent::where('slug', $data['slug'])->exists()) {
                throw ValidationException::withMessages(['slug' => __('site_events.errors.slug')]);
            }
            throw $exception;
        }
    }

    public function transition(User $actor, SiteEvent $existing, int $revision, string $action): void
    {
        DB::transaction(function () use ($actor, $existing, $revision, $action) {
            $event = $this->lock($existing, $revision);
            if ($action === 'delete') {
                $this->syncImages($event->images, []);
                $this->record($actor, $event, 'deleted');
                $event->delete();

                return;
            }

            $publish = $action === 'publish';
            if ($publish) {
                $this->options->validate($event, true);
            }
            $event->published_at = $publish ? now() : null;
            $event->revision++;
            $event->save();
            $this->record($actor, $event, $publish ? 'published' : 'unpublished');
        });
    }

    private function lock(SiteEvent $existing, int $revision): SiteEvent
    {
        $event = SiteEvent::query()->lockForUpdate()->findOrFail($existing->id);
        if ($revision !== $event->revision) {
            throw ValidationException::withMessages(['revision' => __('site_events.errors.conflict')]);
        }

        return $event;
    }

    private function syncImages(array $previous, array $rows): array
    {
        $images = [];
        foreach ($rows as $row) {
            if (isset($row['file'])) {
                $path = $this->storage->storeUploadedFile($row['file'], 'site-events', 'local');
                DB::afterRollBack(fn () => Storage::disk('local')->delete($path));
            } else {
                // Source keys may only point at images owned by this event.
                $path = $previous[$row['source']];
            }
            $images[$row['key']] = $path;
        }

        $removed = array_values(array_diff($previous, $images));
        if ($removed) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($removed));
        }

        return $images;
    }

    private function record(User $actor, SiteEvent $event, string $action): void
    {
        $this->audit->log(
            action: 'admin.events.'.$action,
            severity: AuditSeverity::INFO,
            scopeType: AuditScope::ADMIN,
            scopeId: null,
            message: 'site_events.audit.'.$action,
            actor: $actor,
            subject: $event,
            metadata: ['slug' => $event->slug, 'revision' => $event->revision],
        );
    }
}
