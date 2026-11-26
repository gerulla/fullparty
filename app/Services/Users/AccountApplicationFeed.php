<?php

namespace App\Services\Users;

use App\Http\Resources\ActivityPartyFinderInfoResource;
use App\Models\ActivityApplication;
use App\Models\ActivitySlotAssignment;
use App\Models\CharacterClass;
use App\Models\PhantomJob;
use App\Models\User;
use App\Services\Groups\ActivityApplicationWithdrawalService;
use App\Services\Runs\RunParticipationService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

final class AccountApplicationFeed
{
    private const PAGE_SIZE = 20;

    private const SORT_TIME = "COALESCE(submitted_at, created_at, '1970-01-01 00:00:00')";

    private EloquentCollection $classes;

    private EloquentCollection $phantomJobs;

    public function __construct(
        private readonly ActivityApplicationWithdrawalService $applicationWithdrawalService,
        private readonly RunParticipationService $participation,
        private readonly AccountApplicationSearch $search,
    ) {}

    public function page(User $user, array $filters = []): array
    {
        $query = ActivityApplication::query()->where('user_id', $user->id)
            ->select('activity_applications.*')->selectRaw(self::SORT_TIME.' AS sort_time');

        if (filled($filters['search'] ?? null)) {
            $this->search->apply($query, trim($filters['search']));
        }
        if (isset($filters['before_id'], $filters['before_time'])) {
            $query->whereRowValues([DB::raw(self::SORT_TIME), 'id'], '<', [$filters['before_time'], $filters['before_id']]);
        }

        $items = $query->orderByDesc('sort_time')->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
        $cursor = null;
        if ($items->count() > self::PAGE_SIZE) {
            $items->pop();
            $last = $items->last();
            $cursor = ['before_time' => $last->sort_time, 'before_id' => $last->id];
        }

        $items->load([
            'activity:id,group_id,activity_type_version_id,title,description,status,starts_at,duration_hours,needs_application,is_public,target_prog_point_key',
            'activity.group:id,slug,name', 'activity.group.features', 'activity.group.availabilitySettings:id,group_id,minimum_role',
            'activity.activityTypeVersion:id,name,prog_points', 'activity.partyFinderInfo',
            'selectedCharacter:id,name,world,datacenter,avatar_url',
        ]);

        return ['data' => $this->serializeApplications($items, $user), 'next_cursor' => $cursor];
    }

    /**
     * @param  EloquentCollection<int, ActivityApplication>  $applications
     * @return array<int, array<string, mixed>>
     */
    private function serializeApplications(EloquentCollection $applications, User $user): array
    {
        $assignments = $this->activeAssignmentsFor($applications);
        $statuses = $this->participation->statusesFor(new EloquentCollection($applications->pluck('activity')->filter()->unique('id')->all()), $user->id);

        if ($assignments->isNotEmpty()) {
            $this->classes = CharacterClass::all(['id', 'name', 'shorthand', 'role'])->keyBy('id');
            $this->phantomJobs = PhantomJob::all(['id', 'name'])->keyBy('id');
        }

        return $applications
            ->map(fn (ActivityApplication $application) => $this->serializeApplication(
                $application,
                $assignments->get($application->id),
                $statuses[$application->activity_id] ?? null,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  EloquentCollection<int, ActivityApplication>  $applications
     * @return EloquentCollection<int, ActivitySlotAssignment>
     */
    private function activeAssignmentsFor(EloquentCollection $applications): EloquentCollection
    {
        $applicationIds = $applications
            ->pluck('id')
            ->filter()
            ->values()
            ->all();

        if ($applicationIds === []) {
            return new EloquentCollection;
        }

        return ActivitySlotAssignment::query()
            ->with(['slot.fieldValues'])
            ->whereIn('application_id', $applicationIds)
            ->whereNull('ended_at')
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get()
            ->unique('application_id')
            ->keyBy('application_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeApplication(ActivityApplication $application, ?ActivitySlotAssignment $assignment, ?string $participationStatus): array
    {
        $activity = $application->activity;
        $character = $application->selectedCharacter;
        // Each withdrawn submission keeps its own state when the character reapplies.
        $status = in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)
            ? ($participationStatus ?? ActivityApplication::STATUS_PENDING)
            : $application->status;
        $isRostered = in_array($status, ['assigned', 'on_bench', 'filled_in', 'checked_in', 'late'], true);
        $canWithdraw = $activity
            ? $this->applicationWithdrawalService->applicationCanBeWithdrawn($activity, $application)
            : false;
        $assignmentPayload = $this->serializeAssignment($assignment);
        $targetProgPoint = $activity?->targetProgPoint();
        $canViewPartyFinderInfo = $assignmentPayload !== null
            || in_array($application->status, [
                ActivityApplication::STATUS_APPROVED,
                ActivityApplication::STATUS_ON_BENCH,
            ], true);

        return [
            'id' => $application->id,
            'status' => $application->status,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'review_reason' => $application->localizedReviewReason(),
            'notes' => $application->notes,
            'participation_status' => $status,
            'can_withdraw' => $canWithdraw,
            'is_rostered' => $isRostered || $assignmentPayload !== null,
            'assignment' => $assignmentPayload,
            'group' => [
                'name' => $activity?->group?->name,
                'slug' => $activity?->group?->slug,
                'calendar_sync_enabled' => $activity?->group?->featureEnabled('calendar_sync_enabled') ?? false,
            ],
            'activity' => [
                'id' => $activity?->id,
                'title' => $activity?->title,
                'description' => $activity?->description,
                'status' => $activity?->status,
                'starts_at' => $activity?->starts_at?->toIso8601String(),
                'duration_hours' => $activity?->duration_hours,
                'needs_application' => (bool) $activity?->needs_application,
                'is_public' => (bool) ($activity?->is_public ?? false),
                'type_name' => $activity?->activityTypeVersion?->name,
                'target_prog_point_key' => $activity?->target_prog_point_key,
                'target_prog_point_label' => $targetProgPoint['label'] ?? null,
                'party_finder_info' => $canViewPartyFinderInfo && $activity?->partyFinderInfo
                    ? ActivityPartyFinderInfoResource::make($activity->partyFinderInfo)->resolve()
                    : null,
            ],
            'character' => [
                'name' => $character?->name ?? $application->applicant_character_name,
                'world' => $character?->world ?? $application->applicant_world,
                'datacenter' => $character?->datacenter ?? $application->applicant_datacenter,
                'avatar_url' => $character?->avatar_url ?? $application->applicant_avatar_url,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeAssignment(?ActivitySlotAssignment $assignment): ?array
    {
        if (! $assignment || ! $assignment->slot) {
            return null;
        }

        return [
            'group_key' => $assignment->slot->group_key,
            'group_label' => $assignment->slot->group_label,
            'slot_key' => $assignment->slot->slot_key,
            'slot_label' => $assignment->slot->slot_label,
            'character_class' => $this->serializeCharacterClass($this->assignmentFieldValue($assignment, 'character_class') ?? $this->firstSnapshotItem($assignment, 'class')),
            'phantom_job' => $this->serializePhantomJob($this->assignmentFieldValue($assignment, 'phantom_job') ?? $this->firstSnapshotItem($assignment, 'phantom_job')),
            'raid_position' => $this->serializeRaidPosition($this->assignmentFieldValue($assignment, 'raid_position')),
            'attendance_status' => $assignment->attendance_status,
            'assigned_at' => $assignment->assigned_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function assignmentFieldValue(ActivitySlotAssignment $assignment, string $key): ?array
    {
        $snapshot = is_array($assignment->field_values_snapshot)
            ? $assignment->field_values_snapshot
            : [];

        $snapshotValue = $snapshot[$key] ?? null;

        if (is_array($snapshotValue)) {
            return $snapshotValue;
        }

        $slotValue = $assignment->slot?->fieldValues?->firstWhere('field_key', $key)?->value;

        return is_array($slotValue) ? $slotValue : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function firstSnapshotItem(ActivitySlotAssignment $assignment, string $kind): ?array
    {
        $snapshot = is_array($assignment->field_values_snapshot)
            ? $assignment->field_values_snapshot
            : [];

        foreach ($snapshot as $fieldKey => $value) {
            if (! is_array($value)) {
                continue;
            }

            $values = array_is_list($value) && isset($value[0]) && is_array($value[0])
                ? $value
                : [$value];

            foreach ($values as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                if ($kind === 'class' && $this->isClassSnapshotEntry((string) $fieldKey, $entry)) {
                    return $entry;
                }

                if ($kind === 'phantom_job' && $this->isPhantomJobSnapshotEntry((string) $fieldKey, $entry)) {
                    return $entry;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function isClassSnapshotEntry(string $fieldKey, array $entry): bool
    {
        return str_contains($fieldKey, 'class')
            || array_key_exists('role', $entry)
            || array_key_exists('shorthand', $entry);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function isPhantomJobSnapshotEntry(string $fieldKey, array $entry): bool
    {
        return str_contains($fieldKey, 'phantom')
            || (str_contains($fieldKey, 'job') && ! $this->isClassSnapshotEntry($fieldKey, $entry));
    }

    /**
     * @param  array<string, mixed>|null  $value
     * @return array{id: int|null, name: string|null, shorthand: string|null, role: string|null}|null
     */
    private function serializeCharacterClass(?array $value): ?array
    {
        if (! $value) {
            return null;
        }

        $characterClass = filled($value['id'] ?? null)
            ? $this->classes->get((int) $value['id'])
            : null;

        return [
            'id' => $characterClass?->id ?? (isset($value['id']) ? (int) $value['id'] : null),
            'name' => $characterClass?->name ?? ($value['name'] ?? $value['label'] ?? null),
            'shorthand' => $characterClass?->shorthand ?? ($value['shorthand'] ?? null),
            'role' => $characterClass?->role ?? ($value['role'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $value
     * @return array{id: int|null, name: string|null}|null
     */
    private function serializePhantomJob(?array $value): ?array
    {
        if (! $value) {
            return null;
        }

        $phantomJob = filled($value['id'] ?? null)
            ? $this->phantomJobs->get((int) $value['id'])
            : null;

        return [
            'id' => $phantomJob?->id ?? (isset($value['id']) ? (int) $value['id'] : null),
            'name' => $phantomJob?->name ?? ($value['name'] ?? $value['label'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $value
     * @return array{key: string|null, label: array<string, string>|string|null}|null
     */
    private function serializeRaidPosition(?array $value): ?array
    {
        if (! $value) {
            return null;
        }

        return [
            'key' => isset($value['key']) ? (string) $value['key'] : ($value['value'] ?? null),
            'label' => $value['label'] ?? null,
        ];
    }
}
