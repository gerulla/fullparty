<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithGroupActivityAttendees;
use App\Http\Resources\GroupQuickCreateShortcutResource;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Models\Character;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Services\Auth\GuestAccountSession;
use App\Services\Characters\ParticipationVerification;
use App\Services\Groups\ActivityGroupFollowUpService;
use App\Services\Groups\ActivityIndexItemSerializer;
use App\Services\Groups\ActivityRosterLock;
use App\Services\Groups\ActivityRosterSummaryPresetBuilder;
use App\Services\Groups\ActivitySlotFieldDefinitionBuilder;
use App\Services\Groups\ActivitySlotSerializer;
use App\Services\Groups\GroupActivityAuditService;
use App\Services\Groups\GuestSlotRegistration;
use App\Services\Groups\RecurringRunSchedule;
use App\Services\Groups\RemoveScheduledRuns;
use App\Services\Groups\RunCreationCatalog;
use App\Services\Groups\RunJoiningInstructions;
use App\Services\Groups\ScheduleActivity;
use App\Services\Groups\UpdateActivityDetails;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use App\Services\Lodestone\LodestoneCharacterSearchService;
use App\Services\Notifications\AssignmentNotificationService;
use App\Services\Runs\RunAccessService;
use App\Services\Runs\RunBookmarkState;
use App\Services\Runs\RunOverviewParticipation;
use App\Support\Input\RequestTextInputSanitizer;
use App\Support\Seo\ServerMeta;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GroupActivityController extends Controller
{
    use InteractsWithGroupActivityAttendees;

    public function __construct(
        private readonly GroupActivityAuditService $activityAuditService,
        private readonly RequestTextInputSanitizer $requestTextInputSanitizer,
        private readonly ServerMeta $serverMeta,
        private readonly DiscordGuildRunsChangedService $discordRunsChanged,
        private readonly RunAccessService $runAccess,
    ) {}

    public function overview(
        Request $request,
        Group $group,
        Activity $activity,
        ActivitySlotSerializer $slotSerializer,
        ActivityRosterSummaryPresetBuilder $rosterSummaryPresetBuilder,
        ActivitySlotFieldDefinitionBuilder $fieldDefinitionBuilder,
        RunOverviewParticipation $participation,
        ActivityGroupFollowUpService $followUps,
        ParticipationVerification $verification,
        GuestSlotRegistration $guestSlots,
        GuestAccountSession $guestSessions,
        LodestoneCharacterSearchService $characterSearch,
        ?string $secretKey = null,
    ): Response {
        $this->ensureActivityBelongsToGroup($group, $activity);
        $group->loadMissing('memberships');

        if (! $this->canAccessOverview($request, $group, $activity, $secretKey)) {
            abort(404);
        }

        $activity->load(array_merge($this->attendeeActivityRelations(), [
            'slots.assignedCharacter',
            'slots.assignments.application.answers',
            'slots.compositionHints.characterClass',
            'slots.fieldValues',
        ]));
        $activity->loadCount([
            'slots' => fn ($query) => $query->where('slot_kind', '!=', ActivitySlot::SLOT_KIND_FILL_IN),
            'slots as assigned_slot_count' => fn ($query) => $query
                ->where('slot_kind', '!=', ActivitySlot::SLOT_KIND_FILL_IN)
                ->whereNotNull('assigned_character_id'),
            'applications as pending_application_count' => fn ($query) => $query->where('status', ActivityApplication::STATUS_PENDING),
        ]);

        $userId = $request->user()?->id;
        $permissions = [
            ...$this->runAccess->participationPermissions($group, $activity, $userId),
            'can_manage' => $group->hasModeratorAccess($userId),
        ];

        if ($permissions['requires_login']) {
            $request->session()->put('url.intended', route(
                $activity->needs_application ? 'groups.activities.application' : 'groups.activities.overview',
                [$group, $activity],
            ));
        }

        $isMember = $group->hasMember($userId);
        $groupSummary = $isMember ? $this->buildDashboardGroupPayload($group) : $this->serializePublicGroup($group);
        $groupSummary['profile_picture_url'] = $group->profile_picture_url;
        $groupSummary['href'] = $group->profileUrlFor($userId);

        $props = [
            'group' => $groupSummary,
            'activity' => $this->serializeAttendeeActivity(
                $activity,
                $slotSerializer,
                $rosterSummaryPresetBuilder->buildForActivity($activity),
            ),
            'secretKey' => null,
            'permissions' => $permissions,
        ];

        if ($userId && ! $isMember && $activity->group_follow_up_prepared_at && $group->allowsOpenJoin()) {
            $prompt = $followUps->forRun($group, $activity, $request->user());
            if ($prompt && $prompt['should_prompt']) {
                $props['activity']['join_suggestion'] = collect($prompt)->only(['join_url', 'presented_url', 'dismiss_url'])->all();
            }
        }

        $props['activity']['verification_status'] = $userId && $activity->status === Activity::STATUS_COMPLETE
            ? $verification->badges($userId, collect([$activity->id]))->get($activity->id) : null;
        $guest = $guestSessions->current($request);
        if ($activity->isExternal()) {
            $props['activity']['is_following'] = $userId !== null && $activity->followers()->whereKey($userId)->exists();
            $props['activity']['can_follow'] = $userId !== null || $guest === null;
            $props['viewer_participation'] = null;
        } elseif ($activity->needs_application) {
            $key = $userId === null ? 'guest_applications' : 'guest_links_for_'.$userId;
            $guestApplications = $request->session()->get("activities.{$activity->id}.{$key}", []);
            $requestedId = $request->query->has('application_id') ? $request->integer('application_id') : null;
            $guestToken = $guestApplications[$requestedId ?? ($userId === null ? array_key_last($guestApplications) : null)] ?? null;
            $props['viewer_participation'] = $participation->forViewer(
                $group, $activity, $guestToken && $requestedId ? null : $userId, $guestToken, $guest, $requestedId,
            );
        } else {
            $token = $request->session()->get("activities.{$activity->id}.guest_slot") ?? $guest?->applications()
                ->where('activity_id', $activity->id)->where('is_self_assignment', true)
                ->whereNotNull('guest_access_token')->latest('id')->value('guest_access_token');
            $registration = $token && $this->runAccess->canParticipate($group, $activity, null)
                ? $guestSlots->find($activity, $token) : null;
            $props['guestRegistration'] = $registration ? [
                ...$guestSlots->details($registration),
                'manage_url' => $guestSlots->managementUrl($registration),
            ] : null;
            $props['guestWorlds'] = $permissions['can_self_assign_as_guest'] ? $characterSearch->worldOptions() : [];
            $props['slotFieldDefinitions'] = $fieldDefinitionBuilder->build($activity->activityTypeVersion, $group->id);
            $props['selfAssignmentCharacters'] = $request->user()
                ? $this->selfAssignmentCharactersForUser($request->user()->id)
                : [];
        }

        if ($activity->joining_instructions !== null) {
            $hasPlacement = $activity->needs_application
                ? isset($props['viewer_participation']['placement'])
                : ($userId === null ? isset($props['guestRegistration']['slot'])
                    : $activity->slots->contains(fn (ActivitySlot $slot) => $slot->assignedCharacter?->user_id === $userId));
            $props['activity']['joining_instructions'] = RunJoiningInstructions::forOverview($activity->joining_instructions, $hasPlacement);
        }

        return Inertia::render(
            $activity->needs_application
                ? 'Groups/Activities/Overview'
                : 'Groups/Activities/NonApplicationOverview',
            $props,
        )->withViewData('serverMeta', $this->serverMeta->activity($group, $activity));
    }

    public function create(Request $request, Group $group, RunCreationCatalog $catalog): Response
    {
        $group->loadMissing('memberships.user');
        $this->authorizeModeratorAccess($group);

        $page = $request->boolean('legacy') ? 'Create' : 'CreateRun';

        return Inertia::render("Dashboard/Groups/Activities/{$page}", [
            'group' => $this->buildDashboardGroupPayload($group),
            'activityTypes' => $page === 'Create' ? $this->availableActivityTypesForForm()
                : $catalog->suggested($group)->map(fn (ActivityType $type) => $this->serializeActivityTypeForForm($type, $type->currentPublishedVersion)),
            'groupDiscordInvite' => $group->discord_invite_url,
            'joiningDefaults' => $group->default_joining_instructions,
            'canSaveJoiningDefaults' => $group->hasAdminAccess($request->user()->id),
            'difficulties' => ActivityType::DIFFICULTIES,
            'recurrenceLookahead' => RecurringRunSchedule::OCCURRENCES_AHEAD,
            'maxFixedOccurrences' => RecurringRunSchedule::MAX_FIXED_OCCURRENCES,
            'organizerCharacters' => $this->organizerCharactersForUserIds($this->moderatorUserIds($group), preferredUserId: $request->user()->id),
            'activityOptions' => $this->activityOptionsForForm(),
            'prefilledStartsAt' => $this->normalizePrefilledStartsAt($request->query('starts_at')),
        ]);
    }

    public function searchEncounters(Request $request, Group $group, RunCreationCatalog $catalog): JsonResponse
    {
        $this->authorizeModeratorAccess($group);
        $input = $request->validate([
            'q' => ['nullable', 'required_without:difficulty', 'string', 'max:100'],
            'difficulty' => ['nullable', Rule::in(ActivityType::DIFFICULTIES)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ]);
        $matches = $catalog->search($input['q'] ?? '', $input['difficulty'] ?? null, (int) ($input['page'] ?? 1));
        $matches->through(fn (ActivityType $type) => $this->serializeActivityTypeForForm($type, $type->currentPublishedVersion));

        return response()->json(['activities' => $matches->items(), 'hasMore' => $matches->hasMorePages()]);
    }

    public function edit(Group $group, Activity $activity): Response
    {
        $group->loadMissing('memberships.user');
        $this->authorizeModeratorAccess($group);
        $this->ensureActivityBelongsToGroup($group, $activity);
        $this->ensureActivityIsMutable($activity);

        $activity->load([
            'activityType',
            'activityTypeVersion',
            'organizer:id,name',
            'organizerCharacter.user',
        ]);

        $activityType = $activity->activityType;

        return Inertia::render('Dashboard/Groups/Activities/Edit', [
            'group' => $this->buildDashboardGroupPayload($group),
            'groupDiscordInvite' => $group->discord_invite_url,
            'activity' => [
                'id' => $activity->id,
                'activity_type_id' => $activity->activity_type_id,
                'title' => $activity->title,
                'status' => $activity->status,
                'is_recurring' => $activity->activity_series_id !== null,
                'joining_instructions' => $activity->joining_instructions,
                'organizer_name' => $activity->organizer?->name,
                'notes' => $activity->notes,
                'starts_at' => $activity->starts_at?->setTimezone('UTC')->format('Y-m-d\TH:i'),
                'duration_hours' => $activity->duration_hours,
                'datacenter' => $activity->datacenter,
                'intensity' => $activity->intensity,
                'min_item_level' => $activity->min_item_level,
                'beginner_friendly' => $activity->beginner_friendly,
                'run_style' => $activity->run_style,
                'target_prog_point_key' => $activity->target_prog_point_key,
                'is_public' => $activity->is_public,
                'needs_application' => $activity->needs_application,
                'external_signup_url' => $activity->external_signup_url,
                'allow_guest_applications' => $activity->allow_guest_applications,
                'organized_by_user_id' => $activity->organized_by_user_id,
                'organized_by_character_id' => $activity->organized_by_character_id,
            ],
            'activityTypes' => $activityType ? [$this->serializeActivityTypeForForm($activityType, $activity->activityTypeVersion)] : [],
            'organizerCharacters' => $this->organizerCharactersForUserIds($this->moderatorUserIds($group), $activity->organized_by_character_id),
            'activityOptions' => $this->activityOptionsForForm(),
        ]);
    }

    public function index(Group $group, ActivityIndexItemSerializer $serializer): Response
    {
        $currentUserId = auth()->id();
        $group->load([
            'memberships',
            'bans',
            'activities' => fn ($query) => $query->tap(fn ($query) => $this->runAccess->scopeVisibleTo($query, $currentUserId))
                ->withExists(RunBookmarkState::existsRelations($currentUserId)),
            'activities.group.memberships',
            'activities.group.bans',
            'activities.organizer',
            'activities.organizerCharacter',
            'activities.activityType',
            'activities.activityTypeVersion',
            'activities.slots',
            'activities.applications',
            'activities.progressMilestones',
            'quickCreateShortcuts',
        ]);

        $isMember = $group->hasMember($currentUserId);

        if (! $isMember && ! $group->allowsPublicDashboardAccess()) {
            abort(404);
        }

        $canManageActivities = $isMember && $group->hasModeratorAccess($currentUserId);

        return Inertia::render('Dashboard/Groups/Activities/Index', [
            'group' => $this->buildDashboardGroupPayload($group, $canManageActivities),
            'activityTypes' => $this->availableActivityTypesForForm(false),
            'quickCreateShortcuts' => GroupQuickCreateShortcutResource::collection(
                $group->resolvedQuickCreateShortcuts(),
            )->resolve(),
            'activities' => $group->activities
                ->sortByDesc('updated_at')
                ->values()
                ->map(fn (Activity $activity): array => $serializer->serialize(
                    $activity,
                    $currentUserId,
                    $canManageActivities,
                )),
        ]);
    }

    public function store(Request $request, Group $group, RecurringRunSchedule $schedule): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->authorizeModeratorAccess($group);
        $this->sanitizeActivityInput($request);

        $validated = $request->validate($this->rules());
        $validated = $this->normalizeAndValidateOrganizerCharacter($validated, $group);
        $creator = $request->user();
        if ($request->missing('organized_by_character_id') && (int) ($validated['organized_by_user_id'] ?? $creator->id) === $creator->id) {
            $validated['organized_by_character_id'] = $creator->primaryCharacter?->id;
        }
        $validated = $this->normalizeAndValidateStartsAt($validated);

        $activityType = ActivityType::query()
            ->with('currentPublishedVersion')
            ->findOrFail($validated['activity_type_id']);

        $activityTypeVersion = $activityType->currentPublishedVersion;

        if (! $activityType->is_active || ! $activityTypeVersion) {
            abort(422, __('errors.activity_type_unavailable'));
        }

        $validated = $this->normalizeAndValidateTargetProgPoint($validated, $activityTypeVersion);

        $isPublic = $validated['is_public'] ?? true;

        $schedule->create($group, $activityTypeVersion, $creator, [
            'organized_by_user_id' => $validated['organized_by_user_id'] ?? auth()->id(),
            'organized_by_character_id' => $validated['organized_by_character_id'] ?? null,
            'status' => $validated['status'],
            'title' => $validated['title'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'starts_at' => $validated['starts_at'] ?? null,
            'duration_hours' => $validated['duration_hours'] ?? Activity::DEFAULT_DURATION_HOURS,
            'datacenter' => $validated['datacenter'] ?? $group->datacenter,
            'intensity' => $validated['intensity'] ?? Activity::INTENSITY_CASUAL,
            'min_item_level' => array_key_exists('min_item_level', $validated)
                ? $validated['min_item_level']
                : $activityTypeVersion->default_min_item_level,
            'beginner_friendly' => $validated['beginner_friendly'] ?? false,
            'joining_instructions' => array_key_exists('joining_instructions', $validated)
                ? RunJoiningInstructions::normalize($validated['joining_instructions']) : $group->default_joining_instructions,
            'run_style' => $validated['run_style'] ?? Activity::RUN_STYLE_PROGRESSION,
            'target_prog_point_key' => $validated['target_prog_point_key'] ?? null,
            'is_public' => $isPublic,
            'external_signup_url' => $validated['external_signup_url'] ?? null,
            'needs_application' => isset($validated['external_signup_url']) || ($validated['needs_application'] ?? true),
            'allow_guest_applications' => ! isset($validated['external_signup_url']) && $isPublic && ($validated['allow_guest_applications'] ?? false),
        ], $validated['frequency'] ?? null, $validated['occurrences'] ?? null, $validated['recurrence_timezone'] ?? 'UTC',
            $validated['scheduled_ahead'] ?? null, $validated['auto_schedule'] ?? false, $request->boolean('save_joining_defaults'));

        return redirect()
            ->route('groups.dashboard.activities.index', $group)
            ->with('success', 'activity_created');
    }

    public function show(Request $request, Group $group, Activity $activity): Response
    {
        $this->authorize('manageDashboard', [$activity, $group]);
        $group->loadMissing('memberships');

        $page = ! $activity->isExternal() && $request->boolean('legacy') ? 'Show' : 'RosterEditor';

        return Inertia::render("Dashboard/Groups/Activities/{$page}", [
            'group' => $this->buildDashboardGroupPayload($group),
            'activity' => [
                'id' => $activity->id,
                'externally_managed' => $activity->isExternal(),
            ],
        ]);
    }

    public function update(Request $request, Group $group, Activity $activity, UpdateActivityDetails $details): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->authorizeModeratorAccess($group);
        $this->ensureActivityBelongsToGroup($group, $activity);
        $this->ensureActivityIsMutable($activity);
        $this->sanitizeActivityInput($request);

        $validated = $request->validate($this->rules(false, true));
        if (array_key_exists('joining_instructions', $validated)) {
            $validated['joining_instructions'] = RunJoiningInstructions::normalize($validated['joining_instructions']);
        }
        $validated = $this->normalizeAndValidateOrganizerCharacter($validated, $group, $activity);
        $validated = $this->normalizeAndValidateStartsAt($validated);

        $validated = $this->normalizeAndValidateTargetProgPoint($validated, $activity->activityTypeVersion);
        $details->update($group, $activity, $request->user(), $validated);

        return redirect()
            ->route('groups.dashboard.activities.show', [
                'group' => $group,
                'activity' => $activity,
            ])
            ->with('success', 'activity_updated');
    }

    public function destroy(Request $request, Group $group, Activity $activity, RemoveScheduledRuns $removal): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->authorizeModeratorAccess($group);
        $this->ensureActivityBelongsToGroup($group, $activity);
        $request->validate(['include_following' => ['sometimes', 'boolean']]);
        $removal->remove($activity, $request->user(), delete: true, following: $request->boolean('include_following'));

        return redirect()
            ->route('groups.dashboard.activities.index', $group)
            ->with('success', 'activity_deleted');
    }

    public function cancel(Request $request, Group $group, Activity $activity, RemoveScheduledRuns $removal): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->authorizeModeratorAccess($group);
        $this->ensureActivityBelongsToGroup($group, $activity);
        $this->requestTextInputSanitizer->sanitize($request, [], ['reason']);

        $validated = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:'.ActivityApplication::REVIEW_REASON_MAX_LENGTH],
            'include_following' => ['sometimes', 'boolean'],
        ]);
        $removal->remove($activity, $request->user(), delete: false, following: $request->boolean('include_following'),
            reason: filled($validated['reason'] ?? null) ? trim($validated['reason']) : null);

        return redirect()
            ->route('groups.dashboard.activities.show', [
                'group' => $group,
                'activity' => $activity,
            ])
            ->with('success', 'activity_cancelled');
    }

    public function schedule(Group $group, Activity $activity, ScheduleActivity $scheduling): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->authorizeModeratorAccess($group);
        $this->ensureActivityBelongsToGroup($group, $activity);
        $scheduling->schedule($activity, auth()->user());

        return redirect()
            ->route('groups.dashboard.activities.show', [
                'group' => $group,
                'activity' => $activity,
            ])
            ->with('success', 'activity_scheduled');
    }

    public function publishRoster(
        Group $group,
        Activity $activity,
        ActivityRosterLock $rosterLock,
        AssignmentNotificationService $assignmentNotificationService,
    ): RedirectResponse {
        $group->loadMissing('memberships');
        $this->authorizeModeratorAccess($group);
        $this->ensureActivityBelongsToGroup($group, $activity);
        $previousStatus = $rosterLock->run($activity->id, function () use ($activity) {
            $activity->refresh();
            abort_if($activity->isExternal(), 404);
            $this->ensureActivityCanBeMarkedAssigned($activity);
            $unresolved = $activity->slots()->whereNotNull('assigned_character_id')
                ->whereHas('fieldValues', fn ($query) => $query->whereNotNull('tentative_phantom_jobs'))
                ->orderBy('sort_order')->get(['slot_label', 'slot_key']);
            if ($unresolved->isNotEmpty()) {
                $labels = $unresolved->map(fn (ActivitySlot $slot) => $slot->slot_label[app()->getLocale()]
                    ?? $slot->slot_label['en'] ?? $slot->slot_key);
                throw ValidationException::withMessages([
                    'roster' => __('errors.resolve_tentative_phantom_jobs', ['slots' => $labels->implode(', ')]),
                ]);
            }

            $previous = $activity->status;
            $activity->update(['status' => Activity::STATUS_ASSIGNED]);

            return $previous;
        });

        $this->discordRunsChanged->notifyChanged($activity);

        $assignmentNotificationService->notifyRosterPublished(
            $activity->fresh(['group', 'applications.user', 'applications.selectedCharacter', 'slots']),
            auth()->user(),
        );

        $this->activityAuditService->logActivityUpdated($activity, auth()->user(), [
            'status' => [
                'old' => $previousStatus,
                'new' => Activity::STATUS_ASSIGNED,
            ],
        ]);

        return redirect()
            ->route('groups.dashboard.activities.show', [
                'group' => $group,
                'activity' => $activity,
            ])
            ->with('success', 'activity_roster_published');
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    private function rules(bool $requireActivityType = true, bool $isUpdate = false): array
    {
        $rules = [
            ...RunJoiningInstructions::rules(),
            'save_joining_defaults' => $isUpdate ? ['prohibited'] : ['sometimes', 'boolean'],
            'organized_by_user_id' => [
                'sometimes',
                'nullable',
                'integer',
            ],
            'organized_by_character_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:characters,id',
            ],
            'status' => $isUpdate
                ? ['prohibited']
                : ['required', Rule::in([
                    Activity::STATUS_DRAFT,
                    Activity::STATUS_SCHEDULED,
                ])],
            'title' => ['sometimes', 'nullable', 'string', 'max:'.Activity::TITLE_MAX_LENGTH],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.Activity::DESCRIPTION_MAX_LENGTH],
            'notes' => ['sometimes', 'nullable', 'string', 'max:'.Activity::NOTES_MAX_LENGTH],
            'starts_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i'],
            'duration_hours' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:'.Activity::DURATION_MIN_HOURS,
                'max:'.Activity::DURATION_MAX_HOURS,
                'multiple_of:'.Activity::DURATION_STEP_HOURS,
            ],
            'datacenter' => ['sometimes', 'string', Rule::in(config('datacenters.values', []))],
            'intensity' => ['sometimes', 'string', Rule::in(Activity::INTENSITIES)],
            'min_item_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9999'],
            'beginner_friendly' => ['sometimes', 'boolean'],
            'run_style' => ['sometimes', 'string', Rule::in(Activity::RUN_STYLES)],
            'target_prog_point_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_public' => ['sometimes', 'boolean'],
            'externally_managed' => $isUpdate ? ['prohibited'] : ['sometimes', 'boolean'],
            'external_signup_url' => $isUpdate
                ? ['sometimes', 'required', 'url:http,https', 'max:2048']
                : ['exclude_unless:externally_managed,true', 'required', 'url:http,https', 'max:2048'],
            'needs_application' => $isUpdate ? ['prohibited'] : ['sometimes', 'boolean'],
            'allow_guest_applications' => ['sometimes', 'boolean'],
        ];

        if (! $isUpdate) {
            $rules['frequency'] = ['nullable', Rule::in(RecurringRunSchedule::FREQUENCIES)];
            $rules['recurrence'] = ['exclude_without:frequency', 'required_with:frequency', Rule::in(['count', 'ongoing'])];
            $rules['occurrences'] = ['exclude_unless:recurrence,count', 'required', 'integer', 'min:2', 'max:'.RecurringRunSchedule::MAX_FIXED_OCCURRENCES];
            $rules['scheduled_ahead'] = ['exclude_without:frequency', 'integer', 'min:0',
                'max:'.RecurringRunSchedule::MAX_FIXED_OCCURRENCES,
                Rule::when(fn ($input) => $input->recurrence === 'count', ['lte:occurrences'], ['max:'.RecurringRunSchedule::OCCURRENCES_AHEAD]),
                Rule::when(fn ($input) => $input->status === Activity::STATUS_DRAFT, ['max:0'], ['min:1']),
            ];
            $rules['auto_schedule'] = ['exclude_without:scheduled_ahead', 'exclude_if:scheduled_ahead,0', 'boolean'];
            $rules['recurrence_timezone'] = ['required_with:frequency', 'nullable', 'timezone'];
            $rules['starts_at'] = ['required_with:frequency', 'nullable', 'date_format:Y-m-d\TH:i'];
        }

        $rules['activity_type_id'] = $requireActivityType
            ? ['required', 'integer', 'exists:activity_types,id']
            : ['prohibited'];

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeAndValidateOrganizerCharacter(array $validated, Group $group, ?Activity $current = null): array
    {
        if (! array_key_exists('organized_by_user_id', $validated) && ! array_key_exists('organized_by_character_id', $validated)) {
            return $validated;
        }

        $organizerId = isset($validated['organized_by_user_id'])
            ? (int) $validated['organized_by_user_id']
            : ($current ? $current->organized_by_user_id : auth()->id());
        $sameHost = $current && $organizerId === $current->organized_by_user_id;
        $characterId = array_key_exists('organized_by_character_id', $validated)
            ? $validated['organized_by_character_id']
            : ($sameHost ? $current->organized_by_character_id : null);

        // A membership change does not invalidate the host already recorded on this run.
        if ($sameHost && (int) $characterId === (int) $current->organized_by_character_id) {
            unset($validated['organized_by_user_id'], $validated['organized_by_character_id']);

            return $validated;
        }

        if ($characterId && ! isset($validated['organized_by_user_id'])) {
            $organizerId = auth()->id();
        }

        validator(['organized_by_user_id' => $organizerId], [
            'organized_by_user_id' => [Rule::in($this->moderatorUserIds($group))],
        ])->validate();

        if ($characterId && ! Character::query()->whereKey($characterId)->where('user_id', $organizerId)->exists()) {
            abort(422, __('errors.organizer_character_owner'));
        }

        $validated['organized_by_user_id'] = $organizerId;
        $validated['organized_by_character_id'] = $characterId;

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeAndValidateTargetProgPoint(array $validated, ?ActivityTypeVersion $activityTypeVersion = null): array
    {
        $targetProgPointKey = $validated['target_prog_point_key'] ?? null;

        if (! $targetProgPointKey) {
            return $validated;
        }

        $availableKeys = collect($activityTypeVersion?->prog_points ?? [])
            ->pluck('key')
            ->filter()
            ->all();

        if (! in_array($targetProgPointKey, $availableKeys, true)) {
            abort(422, __('errors.invalid_target_progress'));
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeAndValidateStartsAt(array $validated): array
    {
        $startsAt = $validated['starts_at'] ?? null;

        if (! $startsAt) {
            return $validated;
        }

        $normalizedStartsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $startsAt, 'UTC')
            ->utc();

        if ($normalizedStartsAt->lt(CarbonImmutable::now('UTC')->startOfMinute())) {
            throw ValidationException::withMessages([
                'starts_at' => __('groups.activities.create.validation.starts_at_not_past'),
            ]);
        }

        $validated['starts_at'] = $normalizedStartsAt;

        return $validated;
    }

    private function normalizePrefilledStartsAt(mixed $startsAt): ?string
    {
        if (! is_string($startsAt) || blank($startsAt)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d\TH:i', trim($startsAt), 'UTC')
                ?->format('Y-m-d\TH:i');
        } catch (\Throwable) {
            return null;
        }
    }

    private function sanitizeActivityInput(Request $request): void
    {
        $this->requestTextInputSanitizer->sanitize(
            $request,
            ['title', 'joining_instructions.channel'],
            ['description', 'notes', 'joining_instructions.extra_steps'],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function selfAssignmentCharactersForUser(int $userId): array
    {
        return Character::query()
            ->with([
                'user:id,name,avatar_url',
                'classes:id,name,shorthand,role,icon_url,flaticon_url',
                'phantomJobs:id,name,icon_url,transparent_icon_url,sprite_url',
            ])
            ->where('user_id', $userId)
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get()
            ->map(fn (Character $character) => [
                'id' => $character->id,
                'name' => $character->name,
                'avatar_url' => $character->avatar_url,
                'world' => $character->world,
                'datacenter' => $character->datacenter,
                'user' => $character->user ? [
                    'id' => $character->user->id,
                    'name' => $character->user->name,
                    'avatar_url' => $character->user->avatar_url,
                ] : null,
                'character_class_ids' => $character->classes
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->values()
                    ->all(),
                'phantom_job_ids' => $character->phantomJobs
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    private function authorizeModeratorAccess(Group $group): void
    {
        if (! $group->hasModeratorAccess(auth()->id())) {
            abort(403);
        }
    }

    private function ensureActivityIsMutable(Activity $activity): void
    {
        if ($activity->isArchived()) {
            abort(403);
        }
    }

    private function ensureActivityCanBeMarkedAssigned(Activity $activity): void
    {
        if (! $activity->canBeMarkedAssigned()) {
            abort(403);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDashboardGroupPayload(Group $group, ?bool $canManageActivities = null): array
    {
        $currentUserId = auth()->id();
        $canModerateGroup = $group->hasModeratorAccess($currentUserId);
        $isMember = $group->hasMember($currentUserId);

        return [
            'id' => $group->id,
            'name' => $group->name,
            'slug' => $group->slug,
            'datacenter' => $group->datacenter,
            'current_user_role' => $group->memberships
                ->firstWhere('user_id', $currentUserId)
                ?->role,
            'features' => $group->featureSettings(),
            'permissions' => [
                'can_manage_group' => $group->isOwnedBy($currentUserId),
                'can_manage_members' => $canModerateGroup,
                'can_manage_discovery' => $group->hasAdminAccess($currentUserId),
                'can_manage_activities' => $canManageActivities ?? $canModerateGroup,
                'can_view_members' => $isMember,
                'can_review_membership_applications' => $group->usesMembershipApplications() && $canModerateGroup,
                'can_manage_membership_application_form' => $group->usesMembershipApplications() && $group->hasAdminAccess($currentUserId),
            ],
        ];
    }

    /**
     * @return array<int, int>
     */
    private function moderatorUserIds(Group $group): array
    {
        return $group->memberships
            ->filter(fn (GroupMembership $membership) => in_array($membership->role, [
                GroupMembership::ROLE_OWNER,
                GroupMembership::ROLE_ADMIN,
                GroupMembership::ROLE_MODERATOR,
            ], true))
            ->pluck('user_id')
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function organizerCharactersForUserIds(array $userIds, ?int $currentCharacterId = null, ?int $preferredUserId = null)
    {
        return Character::query()
            ->with('user:id,name')
            ->whereIn('user_id', $userIds)
            ->when($currentCharacterId, fn ($query) => $query->orWhere('id', $currentCharacterId))
            ->when($preferredUserId, fn ($query) => $query->orderByRaw(
                'CASE WHEN user_id = ? AND is_primary THEN 0 WHEN user_id = ? THEN 1 ELSE 2 END',
                [$preferredUserId, $preferredUserId],
            ))
            ->orderBy('name')
            ->get()
            ->map(fn (Character $character) => [
                'id' => $character->id,
                'user_id' => $character->user_id,
                'name' => $character->name,
                'user_name' => $character->user?->name,
                'avatar_url' => $character->avatar_url,
                'world' => $character->world,
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function availableActivityTypesForForm(bool $includeProgPoints = true)
    {
        return ActivityType::query()
            ->with('currentPublishedVersion')
            ->where('is_active', true)
            ->whereNotNull('current_published_version_id')
            ->orderBy('slug')
            ->get()
            ->map(fn (ActivityType $type) => $this->serializeActivityTypeForForm($type, $type->currentPublishedVersion, $includeProgPoints))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeActivityTypeForForm(ActivityType $activityType, ?ActivityTypeVersion $version, bool $includeProgPoints = true): array
    {
        return [
            'id' => $activityType->id,
            'slug' => $activityType->slug,
            'draft_name' => $activityType->draft_name,
            'current_published_version_id' => $activityType->current_published_version_id,
            'small_image_url' => $version?->small_image_url,
            'banner_image_url' => $version?->banner_image_url,
            'difficulty' => $version?->difficulty,
            'default_min_item_level' => $version?->default_min_item_level,
            'slot_count' => $version?->rosterCapacity() ?? 0,
            'prog_points' => $includeProgPoints
                ? ($version?->prog_points ?? [])
                : [],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function activityOptionsForForm(): array
    {
        return [
            'intensities' => Activity::INTENSITIES,
            'runStyles' => Activity::RUN_STYLES,
        ];
    }
}
