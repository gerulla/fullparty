<?php

namespace App\Http\Controllers;

use App\DTOs\QuotaCheck;
use App\Http\Controllers\Concerns\InteractsWithGroupActivityAttendees;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivityApplicationAnswer;
use App\Models\ActivitySlot;
use App\Models\ActivityTypeVersion;
use App\Models\BozjaHolster;
use App\Models\BozjaItem;
use App\Models\Character;
use App\Models\CharacterClass;
use App\Models\Group;
use App\Models\GuestAccount;
use App\Models\PhantomJob;
use App\Models\RaidPosition;
use App\Models\UserActivityApplicationDefault;
use App\Services\Auth\GuestAccountSession;
use App\Services\Groups\ActivityApplicationCharacterRefreshService;
use App\Services\Groups\ActivityApplicationReviewSlotStateService;
use App\Services\Groups\ActivityApplicationWithdrawalService;
use App\Services\Groups\ActivityManagementRealtimeService;
use App\Services\Groups\ApplicationSquads;
use App\Services\Groups\BozjaHolsterPairService;
use App\Services\Groups\GroupActivityAuditService;
use App\Services\Groups\GuestActivityCharacterService;
use App\Services\Lodestone\LodestoneCharacterSearchService;
use App\Services\Notifications\ApplicationNotificationService;
use App\Services\Quotas\QuotaService;
use App\Services\Runs\RunAccessService;
use App\Services\Runs\RunOverviewParticipation;
use App\Services\Runs\RunParticipationService;
use App\Support\Input\RequestTextInputSanitizer;
use App\Support\Input\TextInputSanitizer;
use App\Support\Integrations\MemberApi;
use App\Support\Quotas\QuotaKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GroupActivityApplicationController extends Controller
{
    use InteractsWithGroupActivityAttendees;

    private const ANY_OPTION_KEY = 'any';

    private const APPLICATION_CHARACTER_REFRESH_COOLDOWN_SECONDS = 3600;

    public function __construct(
        private readonly GroupActivityAuditService $activityAuditService,
        private readonly LodestoneCharacterSearchService $lodestoneCharacterSearchService,
        private readonly ApplicationNotificationService $applicationNotificationService,
        private readonly RequestTextInputSanitizer $requestTextInputSanitizer,
        private readonly TextInputSanitizer $textInputSanitizer,
        private readonly ActivityApplicationWithdrawalService $applicationWithdrawalService,
        private readonly ActivityApplicationCharacterRefreshService $applicationCharacterRefreshService,
        private readonly ActivityApplicationReviewSlotStateService $applicationReviewSlotStateService,
        private readonly ActivityManagementRealtimeService $activityManagementRealtimeService,
        private readonly ApplicationSquads $applicationSquads,
        private readonly BozjaHolsterPairService $bozjaHolsterPairService,
        private readonly QuotaService $quotaService,
        private readonly RunAccessService $runAccess,
        private readonly RunOverviewParticipation $overviewParticipation,
        private readonly RunParticipationService $participation,
        private readonly GuestActivityCharacterService $guestCharacters,
        private readonly GuestAccountSession $guestSessions,
    ) {}

    public function show(Request $request, Group $group, Activity $activity, ?string $secretKey = null): Response|JsonResponse|RedirectResponse
    {
        $group->loadMissing('memberships');
        $memberApi = MemberApi::active($request);
        $fieldsOnly = ! $memberApi && $request->wantsJson() && ! $request->inertia();
        $browserVisit = ! $memberApi && ! $fieldsOnly;
        $viewStatus = ! $memberApi && $request->query('view') === 'status';
        $this->ensureApplicationPageAccessible(
            $request, $group, $activity, $secretKey,
            allowedArchivedStatuses: ($viewStatus || $browserVisit) ? Activity::ARCHIVED_STATUSES : [],
            allowParticipationBlocked: true,
        );

        if ($browserVisit && ! $viewStatus) {
            return redirect()->route('groups.activities.overview', [$group, $activity, 'view' => 'apply']);
        }

        $existingApplication = $request->user() ? $activity->latestApplicationForUser($request->user()->id) : null;
        if ($fieldsOnly || $viewStatus) {
            $activity->loadMissing('activityTypeVersion');
        } else {
            $activity->load($this->attendeeActivityRelations());
            $activity->loadCount([
                'slots' => fn ($query) => $query->where('slot_kind', '!=', ActivitySlot::SLOT_KIND_FILL_IN),
                'applications as pending_application_count' => fn ($query) => $query->where('status', ActivityApplication::STATUS_PENDING),
            ]);
            $activity->setAttribute('assigned_slot_count', $activity->slots()
                ->where('slot_kind', '!=', ActivitySlot::SLOT_KIND_FILL_IN)
                ->whereNotNull('assigned_character_id')
                ->count());
            $existingApplication?->loadMissing('answers');
        }

        if ($viewStatus) {
            abort_unless($existingApplication, 404);

            $selected = $request->query->has('application_id')
                ? $activity->applications()->where('user_id', $request->user()->id)->findOrFail($request->integer('application_id'))
                : $existingApplication;

            return $fieldsOnly
                ? $this->renderApplicationStatus($group, $activity, $selected, historical: ! $selected->is($existingApplication))
                : $this->overviewWithApplication($request, $group, $activity, $selected);
        }

        return $this->renderApplicationPage(
            request: $request,
            group: $group,
            activity: $activity,
            application: $existingApplication?->status === ActivityApplication::STATUS_WITHDRAWN ? null : $existingApplication,
            secretKey: $secretKey,
            fieldsOnly: $fieldsOnly,
        );
    }

    public function editGuest(Request $request, Group $group, Activity $activity, string $accessToken, ?string $secretKey = null): Response|RedirectResponse|JsonResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey, allowedArchivedStatuses: [Activity::STATUS_CANCELLED]);

        $application = $this->findGuestApplicationByAccessToken($activity, $accessToken);
        if ($request->wantsJson() && ! $request->inertia()) {
            abort_unless($application->isEditableFor($activity), 403);

            return $this->renderApplicationPage($request, $group, $activity, $application, $secretKey, $accessToken, fieldsOnly: true);
        }

        $activity->load(array_merge($this->attendeeActivityRelations(), [
            'applications.answers',
        ]));
        $activity->loadCount([
            'slots' => fn ($query) => $query->where('slot_kind', '!=', ActivitySlot::SLOT_KIND_FILL_IN),
            'applications as pending_application_count' => fn ($query) => $query->where('status', ActivityApplication::STATUS_PENDING),
        ]);
        $activity->setAttribute('assigned_slot_count', $activity->slots()
            ->where('slot_kind', '!=', ActivitySlot::SLOT_KIND_FILL_IN)
            ->whereNotNull('assigned_character_id')
            ->count());

        if (! $application->isEditableFor($activity)) {
            return redirect()->route('groups.activities.application.status', [
                ...$this->activityAttendeeRouteParameters($group, $activity, $secretKey),
                'accessToken' => $accessToken,
            ]);
        }

        return $this->renderApplicationPage(
            request: $request,
            group: $group,
            activity: $activity,
            application: $application,
            secretKey: $secretKey,
            guestAccessToken: $accessToken,
        );
    }

    public function confirmation(Request $request, Group $group, Activity $activity, ?string $secretKey = null): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey, allowedArchivedStatuses: Activity::ARCHIVED_STATUSES, allowParticipationBlocked: true);
        $confirmation = $request->session()->get($this->confirmationSessionKey($activity->id));
        $application = $activity->applications()->find($confirmation['application_id'] ?? null)
            ?? ($request->user() ? $activity->latestApplicationForUser($request->user()->id) : null);

        if (! $application) {
            return redirect()->route('groups.activities.overview', [$group, $activity, 'view' => 'application']);
        }
        abort_if($application->user_id !== null && $application->user_id !== $request->user()?->id, 403);

        return $this->overviewWithApplication($request, $group, $activity, $application);
    }

    public function status(Request $request, Group $group, Activity $activity, string $accessToken, ?string $secretKey = null): RedirectResponse|JsonResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey, allowedArchivedStatuses: [Activity::STATUS_CANCELLED]);
        $application = $this->findGuestApplicationByAccessToken($activity, $accessToken);
        abort_if($request->query->has('application_id') && $request->integer('application_id') !== $application->id, 404);

        return $request->wantsJson() && ! $request->inertia()
            ? $this->renderApplicationStatus($group, $activity, $application, $accessToken)
            : $this->overviewWithApplication($request, $group, $activity, $application);
    }

    private function overviewWithApplication(Request $request, Group $group, Activity $activity, ActivityApplication $application): RedirectResponse
    {
        if ($application->user_id === null && $application->guest_access_token !== null) {
            $key = $request->user() ? 'guest_links_for_'.$request->user()->id : 'guest_applications';
            $request->session()->put("activities.{$activity->id}.{$key}.{$application->id}", $application->guest_access_token);
        }

        return redirect()->route('groups.activities.overview', [
            'group' => $group, 'activity' => $activity, 'view' => 'application', 'application_id' => $application->id,
        ])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    private function renderApplicationStatus(
        Group $group,
        Activity $activity,
        ActivityApplication $application,
        ?string $guestAccessToken = null,
        bool $historical = false,
    ): JsonResponse {
        $application->loadMissing(['answers', 'user:id,platforms']);
        $details = [
            'applicationSchema' => $this->serializeApplicationSchema($activity->activityTypeVersion, $group->id),
            'application' => [
                ...$this->serializeExistingApplication($application),
                'platforms' => $application->user?->platforms ?? [],
            ],
            'confirmation' => [
                'view' => 'status',
                'mode' => 'submitted',
                'show_edit' => ! $activity->isArchived() && $application->status !== ActivityApplication::STATUS_WITHDRAWN,
                'can_edit' => ! $historical && $application->isEditableFor($activity),
                'can_withdraw' => ! $historical && $this->applicationWithdrawalService->applicationCanBeWithdrawn($activity, $application),
            ],
        ];

        if ($historical) {
            $details['participationStatus'] = $application->status;
        } elseif ($guestAccessToken !== null) {
            $activity->load([
                'slots' => fn ($query) => $query->where('assigned_character_id', $application->selected_character_id),
                'slotAssignments' => fn ($query) => $query->where('application_id', $application->id),
            ]);
            $application->setRelation('activity', $activity);
            $details['participationStatus'] = $this->participation->applicationStatus($application, $activity->starts_at?->isPast() ?? false);
        } else {
            $statuses = $this->participation->statusesFor($activity->newCollection([$activity]), $application->user_id);
            $details['participationStatus'] = $statuses[$activity->id] ?? null;
        }

        return response()->json($details)->header('Cache-Control', 'private, no-store');
    }

    public function searchCharacters(Request $request, Group $group, Activity $activity, ?string $secretKey = null): JsonResponse
    {
        $group->loadMissing('memberships');
        if ($activity->needs_application) {
            $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey);
        } else {
            abort_unless($this->runAccess->canSelfAssign($group, $activity, $request->user()?->id), 404);
        }

        if (! $this->runAccess->canParticipate($group, $activity, null)) {
            abort(404);
        }

        $this->requestTextInputSanitizer->sanitize($request, [
            'name',
            'world',
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'world' => [
                'required',
                'string',
                Rule::in($this->lodestoneCharacterSearchService->availableWorlds()),
            ],
        ]);

        $results = $this->lodestoneCharacterSearchService->search(
            (string) $validated['name'],
            (string) $validated['world'],
            limit: PHP_INT_MAX,
        );

        $protectedLodestoneIds = $this->guestCharacters->protectedCharacters()
            ->whereIn('lodestone_id', collect($results)->map(fn ($result) => $result->lodestoneId)->all())
            ->pluck('lodestone_id')
            ->all();

        $eligibleResults = collect($results)
            ->reject(fn ($result): bool => in_array($result->lodestoneId, $protectedLodestoneIds, true))
            ->take(10)
            ->values();

        return response()->json([
            'data' => $eligibleResults->map(fn ($result) => $result->toArray())->all(),
        ]);
    }

    public function store(Request $request, Group $group, Activity $activity, ?string $secretKey = null): RedirectResponse|JsonResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey);

        $user = $request->user();
        $activity->loadMissing('activityTypeVersion');
        $this->ensureActivityAcceptsApplications($activity);

        $existingUserApplication = $user ? $activity->applications()
            ->where('user_id', $user->id)
            ->where('status', '!=', ActivityApplication::STATUS_WITHDRAWN)
            ->first() : null;

        if ($existingUserApplication) {
            return $this->submittedApplicationResponse($request, $group, $activity, $existingUserApplication);
        }

        $validated = $this->validateApplicationPayload($request, $activity, $user?->id);

        if ($this->hasExistingApplicationForApplicantLodestoneId($activity, $validated['applicant']['lodestone_id'])) {
            abort(422, __('errors.an_application_already_exists_for_this_character'));
        }

        if ($user && isset($validated['selected_character_id'])) {
            $this->ensureSelectedCharacterIsNotAlreadyAssigned($activity, (int) $validated['selected_character_id']);
        }

        $guestKey = $user ? null : $this->guestSessions->submissionKey($request);
        $operation = function () use ($activity, $user, $validated, $guestKey) {
            if ($user) {
                // The quota transaction now holds the account lock, including against a submission using another character.
                $existing = $activity->applications()->where('user_id', $user->id)
                    ->where('status', '!=', ActivityApplication::STATUS_WITHDRAWN)->first();
                if ($existing) {
                    return $existing;
                }
                if (isset($validated['selected_character_id']) && ! Character::where('user_id', $user->id)
                    ->whereKey($validated['selected_character_id'])->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['selected_character_id' => __('errors.invalid_application_character')]);
                }
            }
            $guest = $guestKey === null ? null : GuestAccount::forSubmission(hash('sha256', $guestKey), $activity);
            $selectedCharacterId = $user
                ? ($validated['selected_character_id'] ?? null)
                : $this->resolveGuestApplicantCharacter($validated['applicant'])->id;

            $application = $activity->applications()->create([
                ...$this->applicationSquads->selection($activity, $validated),
                'user_id' => $user?->id,
                'guest_account_id' => $guest?->id,
                'selected_character_id' => $selectedCharacterId,
                'applicant_lodestone_id' => $validated['applicant']['lodestone_id'],
                'applicant_character_name' => $validated['applicant']['name'],
                'applicant_world' => $validated['applicant']['world'],
                'applicant_datacenter' => $validated['applicant']['datacenter'],
                'applicant_avatar_url' => $validated['applicant']['avatar_url'],
                'guest_access_token' => $user ? null : ActivityApplication::generateGuestAccessToken(),
                'status' => ActivityApplication::STATUS_PENDING,
                'notes' => $validated['notes'] ?? null,
                'reviewed_by_user_id' => null,
                'submitted_at' => now(),
                'reviewed_at' => null,
                'review_reason' => null,
            ]);

            $this->syncApplicationAnswers($application, $validated['answers'] ?? []);

            if ($user && (bool) ($validated['remember_application_defaults'] ?? false)) {
                $this->storeRememberedApplicationDefaults(
                    userId: $user->id,
                    activity: $activity,
                    selectedCharacterId: $validated['selected_character_id'] ?? null,
                    answers: $validated['answers'] ?? [],
                    notes: $validated['notes'] ?? null,
                );
            }

            $application->loadMissing(['activity.group', 'selectedCharacter', 'user']);
            $this->activityAuditService->logApplicationSubmitted($application, $user);

            return $application;
        };

        $application = $user
            ? $this->quotaService->run([
                new QuotaCheck(QuotaKey::ACTIVE_APPLICATIONS, $user),
            ], $operation)
            : DB::transaction($operation);

        if (! $application->wasRecentlyCreated) {
            return $this->submittedApplicationResponse($request, $group, $activity, $application);
        }

        if ($user) {
            $this->refreshApplicationCharacterForApplicant($application);
        } else {
            $this->guestSessions->remember($request, $guestKey);
        }

        $this->applicationNotificationService->notifySubmitted(
            $application->fresh(['activity.group', 'selectedCharacter', 'user']),
            $user,
        );
        $this->broadcastApplicantQueueChanged($activity, $application, 1);

        return $this->submittedApplicationResponse($request, $group, $activity, $application);
    }

    private function submittedApplicationResponse(
        Request $request,
        Group $group,
        Activity $activity,
        ActivityApplication $application,
    ): RedirectResponse|JsonResponse {
        if (MemberApi::active($request)) {
            return MemberApi::success(['data' => $this->serializeExistingApplication($application->loadMissing('answers'))]);
        }

        $destination = ['group' => $group, 'activity' => $activity, 'view' => 'application'];
        if ($application->user_id === null) {
            $request->session()->put("activities.{$activity->id}.guest_applications.{$application->id}", $application->guest_access_token);
            $destination['application_id'] = $application->id;
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            $guest = $this->guestSessions->current($request);

            return response()->json([
                'application_id' => $application->id,
                'viewer_participation' => $this->overviewParticipation->forViewer(
                    $group, $activity, $request->user()?->id, $application->guest_access_token, $guest, $application->id,
                ),
                'pending_application_count' => $activity->applications()->where('status', ActivityApplication::STATUS_PENDING)->count(),
                'guestAccount' => $guest?->name,
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('groups.activities.overview', $destination);
    }

    public function update(Request $request, Group $group, Activity $activity, ?string $secretKey = null): RedirectResponse|JsonResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey);

        $user = $request->user();

        if (! $user) {
            abort(403);
        }

        $activity->loadMissing('activityTypeVersion');
        $this->ensureActivityAcceptsApplications($activity);

        /** @var ActivityApplication|null $application */
        $application = $activity->applications()
            ->with('answers')
            ->where('user_id', $user->id)
            ->where('status', '!=', ActivityApplication::STATUS_WITHDRAWN)
            ->first();

        if (! $application) {
            abort(404);
        }

        if (! $application->isEditableFor($activity)) {
            abort(403);
        }

        // A withdrawn application can be replaced while an editor is still open.
        abort_if($request->has('application_id') && $request->integer('application_id') !== $application->id, 409);

        $validated = $this->validateApplicationPayload($request, $activity, $user->id);

        if ($this->hasExistingApplicationForApplicantLodestoneId(
            $activity,
            $validated['applicant']['lodestone_id'],
            $application->id,
        )) {
            abort(422, __('errors.an_application_already_exists_for_this_character'));
        }

        if (isset($validated['selected_character_id'])) {
            $this->ensureSelectedCharacterIsNotAlreadyAssigned($activity, (int) $validated['selected_character_id'], $application);
        }

        $updatedSlots = [];

        $applicationId = DB::transaction(function () use ($activity, $application, $validated, &$updatedSlots) {
            $updatedSlotIds = $this->applicationReviewSlotStateService->markAssignedSlotsForReview($activity, $application);

            $application->update([
                ...$this->applicationSquads->selection($activity, $validated),
                'selected_character_id' => $validated['selected_character_id'] ?? null,
                'applicant_lodestone_id' => $validated['applicant']['lodestone_id'],
                'applicant_character_name' => $validated['applicant']['name'],
                'applicant_world' => $validated['applicant']['world'],
                'applicant_datacenter' => $validated['applicant']['datacenter'],
                'applicant_avatar_url' => $validated['applicant']['avatar_url'],
                'notes' => $validated['notes'] ?? null,
                'edited_at' => now(),
            ]);

            $this->syncApplicationAnswers($application, $validated['answers'] ?? []);
            $updatedSlots = $this->applicationReviewSlotStateService->serializeSlotsByIds($activity, $updatedSlotIds);
            $application->loadMissing(['activity.group', 'selectedCharacter', 'user']);
            $this->activityAuditService->logApplicationUpdated($application, auth()->user());

            return $application->id;
        });

        $this->refreshApplicationCharacterForApplicant($application->fresh('selectedCharacter'));

        $this->applicationNotificationService->notifyUpdated(
            $application->fresh(['activity.group', 'selectedCharacter', 'user']),
            $user,
        );
        $this->broadcastApplicantQueueChanged(
            activity: $activity,
            application: $application->fresh(['selectedCharacter', 'user']),
            updatedSlots: $updatedSlots,
        );

        if (MemberApi::active($request)) {
            return MemberApi::success(['data' => $this->serializeExistingApplication($application->fresh('answers'))]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['updated' => true]);
        }

        $request->session()->put($this->confirmationSessionKey($activity->id), [
            'application_id' => $applicationId,
            'mode' => 'updated',
        ]);

        return redirect()
            ->route('groups.activities.application.confirmation', $this->activityAttendeeRouteParameters($group, $activity, $secretKey));
    }

    private function broadcastApplicantQueueChanged(
        Activity $activity,
        ?ActivityApplication $application = null,
        int $newApplicationCount = 0,
        array $updatedSlots = [],
        array $removedSlotIds = [],
    ): void {
        $pendingApplicationCount = $activity->applications()
            ->where('status', ActivityApplication::STATUS_PENDING)
            ->count();
        $updatedApplicationNames = $newApplicationCount === 0 && $application
            ? [$this->applicationDisplayName($application)]
            : [];
        $queueNeedsRefresh = $newApplicationCount > 0
            || $application?->status === ActivityApplication::STATUS_PENDING;

        $patch = [
            'pending_application_count' => $pendingApplicationCount,
            'queue_invalidate' => $queueNeedsRefresh,
            'queue_change_reason' => $newApplicationCount > 0 ? 'application_created' : 'application_updated',
            'queue_new_application_count' => $newApplicationCount,
            'queue_new_application_ids' => $newApplicationCount > 0 && $application
                ? [(int) $application->id]
                : [],
            'queue_updated_application_names' => $updatedApplicationNames,
        ];

        if ($application) {
            $patch['squad_member_change'] = $application->squad_id
                ? $this->applicationSquads->rosterMember($application)
                : ['application_id' => $application->id, 'squad_id' => null];
        }

        if ($updatedSlots !== []) {
            $patch['updated_slots'] = $updatedSlots;
        }

        if ($removedSlotIds !== []) {
            $patch['removed_slot_ids'] = array_values(array_unique($removedSlotIds));
        }

        $this->activityManagementRealtimeService->broadcastPatch($activity, $patch);
    }

    private function applicationDisplayName(ActivityApplication $application): string
    {
        return $application->applicant_character_name
            ?: $application->selectedCharacter?->name
            ?: $application->user?->name
            ?: 'Applicant';
    }

    private function refreshApplicationCharacterForApplicant(ActivityApplication $application): void
    {
        try {
            $this->applicationCharacterRefreshService->refreshSelectedCharacterIfDue(
                $application,
                self::APPLICATION_CHARACTER_REFRESH_COOLDOWN_SECONDS,
            );
        } catch (\Throwable $exception) {
            Log::warning('Unable to refresh Lodestone data during activity application submission.', [
                'activity_application_id' => $application->id,
                'selected_character_id' => $application->selected_character_id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    public function updateGuest(Request $request, Group $group, Activity $activity, string $accessToken, ?string $secretKey = null): RedirectResponse|JsonResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey, allowedArchivedStatuses: [Activity::STATUS_CANCELLED]);

        $activity->loadMissing('activityTypeVersion');
        $this->ensureActivityAcceptsApplications($activity);
        $application = $this->findGuestApplicationByAccessToken($activity, $accessToken);

        if (! $application->isEditableFor($activity)) {
            abort(403);
        }

        $validated = $this->validateApplicationPayload($request, $activity);

        if ($this->hasExistingApplicationForApplicantLodestoneId(
            $activity,
            $validated['applicant']['lodestone_id'],
            $application->id,
        )) {
            abort(422, __('errors.an_application_already_exists_for_this_character'));
        }

        $updatedSlots = [];

        DB::transaction(function () use ($activity, $accessToken, $validated, &$updatedSlots) {
            $application = $this->findGuestApplicationByAccessToken($activity, $accessToken, lock: true);
            $updatedSlotIds = $this->applicationReviewSlotStateService->markAssignedSlotsForReview($activity, $application);
            $selectedCharacter = $this->resolveGuestApplicantCharacter($validated['applicant']);

            $application->update([
                ...$this->applicationSquads->selection($activity, $validated),
                'selected_character_id' => $selectedCharacter->id,
                'applicant_lodestone_id' => $validated['applicant']['lodestone_id'],
                'applicant_character_name' => $validated['applicant']['name'],
                'applicant_world' => $validated['applicant']['world'],
                'applicant_datacenter' => $validated['applicant']['datacenter'],
                'applicant_avatar_url' => $validated['applicant']['avatar_url'],
                'notes' => $validated['notes'] ?? null,
                'edited_at' => now(),
            ]);

            $this->syncApplicationAnswers($application, $validated['answers'] ?? []);
            $updatedSlots = $this->applicationReviewSlotStateService->serializeSlotsByIds($activity, $updatedSlotIds);
            $application->loadMissing(['activity.group', 'selectedCharacter', 'user']);
            $this->activityAuditService->logApplicationUpdated($application, null);
        });

        $this->applicationNotificationService->notifyUpdated(
            $application->fresh(['activity.group', 'selectedCharacter', 'user']),
            null,
        );
        $this->broadcastApplicantQueueChanged(
            activity: $activity,
            application: $application->fresh(['selectedCharacter', 'user']),
            updatedSlots: $updatedSlots,
        );

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['updated' => true]);
        }

        return redirect()->route('groups.activities.application.status', [
            ...$this->activityAttendeeRouteParameters($group, $activity, $secretKey),
            'accessToken' => $application->guest_access_token,
        ]);
    }

    public function destroyGuest(Request $request, Group $group, Activity $activity, string $accessToken, ?string $secretKey = null): RedirectResponse
    {
        $group->loadMissing('memberships');
        $this->ensureApplicationPageAccessible($request, $group, $activity, $secretKey, allowedArchivedStatuses: [Activity::STATUS_CANCELLED]);

        $application = $this->findGuestApplicationByAccessToken($activity, $accessToken);
        $this->applicationWithdrawalService->withdraw($application, null, guestToken: $accessToken);

        return redirect()
            ->route('groups.activities.application', $this->activityAttendeeRouteParameters($group, $activity, $secretKey))
            ->with('success', 'application_withdrawn');
    }

    private function ensureApplicationPageAccessible(
        Request $request,
        Group $group,
        Activity $activity,
        ?string $secretKey,
        array $allowedArchivedStatuses = [],
        bool $allowParticipationBlocked = false,
    ): void {
        $this->ensureActivityBelongsToGroup($group, $activity);
        abort_if(MemberApi::active($request) && Activity::isModeratorOnlyStatus($activity->status), 404);

        if (! $this->canAccessOverview($request, $group, $activity, $secretKey)) {
            abort(404);
        }

        if (! $activity->needs_application || $activity->isExternal()) {
            abort(404);
        }

        if (
            ! $allowParticipationBlocked
            && ! $this->canUseActivityParticipationFlow($group, $activity, $request->user()?->id)
        ) {
            abort($request->user() === null ? 403 : 404);
        }

        if ($activity->isArchived() && ! in_array($activity->status, $allowedArchivedStatuses, true)) {
            abort(404);
        }
    }

    private function renderApplicationPage(
        Request $request,
        Group $group,
        Activity $activity,
        ?ActivityApplication $application,
        ?string $secretKey = null,
        ?string $guestAccessToken = null,
        bool $fieldsOnly = false,
    ): Response|JsonResponse {
        $acceptsApplications = $activity->acceptsApplications();
        $participationPermissions = $this->runAccess->participationPermissions(
            $group, $activity, $guestAccessToken === null ? $request->user()?->id : null,
        );

        if ($participationPermissions['requires_login'] && ! MemberApi::active($request)) {
            $request->session()->put('url.intended', route('groups.activities.application', [$group, $activity]));
        }

        $payload = [
            'squadOptions' => $participationPermissions['can_apply'] || $participationPermissions['can_apply_as_guest']
                ? $this->applicationSquads->options($activity)
                : null,
            'applicationSchema' => $this->serializeApplicationSchema($activity->activityTypeVersion, $group->id),
            'rememberedApplicationDefaults' => $this->serializeRememberedApplicationDefaults(
                userId: $request->user()?->id,
                activity: $activity,
                activityTypeVersion: $activity->activityTypeVersion,
                existingApplication: $application,
                guestAccessToken: $guestAccessToken,
            ),
            'characters' => $request->user()
                ? $this->applicationCharactersForUser($request->user()->id)
                : [],
            'guestCharacterSearch' => [
                'worlds' => $this->lodestoneCharacterSearchService->worldOptions(),
            ],
            'permissions' => [
                ...$participationPermissions,
                'can_edit_application' => $application ? $application->isEditableFor($activity) : $acceptsApplications,
                'can_withdraw_application' => $application ? $this->applicationWithdrawalService->applicationCanBeWithdrawn($activity, $application) : false,
                'can_manage' => $group->hasModeratorAccess($request->user()?->id),
                'has_existing_application' => $application !== null,
            ],
        ];

        if ($fieldsOnly) {
            return response()->json([...$payload, 'application' => $this->serializeExistingApplication($application), 'acceptsApplications' => $acceptsApplications])
                ->header('Cache-Control', 'private, no-store');
        }

        $payload['group'] = $this->serializePublicGroup($group);
        $payload['activity'] = $this->serializeAttendeeActivity($activity);
        $payload['application'] = $this->serializeExistingApplication($application);
        $payload['secretKey'] = null;
        $payload['guestAccessToken'] = $guestAccessToken;

        if (MemberApi::active($request)) {
            unset($payload['guestCharacterSearch'], $payload['secretKey'], $payload['guestAccessToken']);
            $payload['permissions']['can_manage'] = false;

            return response()->json($payload);
        }

        return Inertia::render('Groups/Activities/Application', $payload);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeApplicationSchema(?ActivityTypeVersion $activityTypeVersion, int $groupId): array
    {
        return collect($activityTypeVersion?->application_schema ?? [])
            ->map(fn (array $question) => [
                'key' => (string) ($question['key'] ?? ''),
                'label' => is_array($question['label'] ?? null) ? $question['label'] : ['en' => (string) ($question['key'] ?? '')],
                'type' => (string) ($question['type'] ?? 'text'),
                'source' => $question['source'] ?? null,
                'required' => (bool) ($question['required'] ?? false),
                ...(isset($question['integer_range']) ? ['integer_range' => $question['integer_range']] : []),
                'help_text' => is_array($question['help_text'] ?? null) ? $question['help_text'] : null,
                'accepts_any' => (bool) ($question['accepts_any'] ?? false) || $this->supportsAnyOption($question),
                'any_label' => is_array($question['any_label'] ?? null) ? $question['any_label'] : null,
                'options' => $this->resolveQuestionOptions($question, $groupId),
            ])
            ->filter(fn (array $question) => $question['key'] !== '')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array<string, mixed>>
     */
    private function resolveQuestionOptions(array $question, ?int $groupId = null): array
    {
        $options = match ($question['source'] ?? null) {
            'character_classes' => CharacterClass::query()
                ->orderBy('name')
                ->get()
                ->map(fn (CharacterClass $characterClass) => [
                    'key' => (string) $characterClass->id,
                    'label' => ['en' => $characterClass->name],
                    'meta' => [
                        'icon_url' => $characterClass->icon_url,
                        'role' => $characterClass->role,
                        'shorthand' => $characterClass->shorthand,
                    ],
                ])
                ->values()
                ->all(),
            'phantom_jobs' => PhantomJob::query()
                ->orderBy('name')
                ->get()
                ->map(fn (PhantomJob $phantomJob) => [
                    'key' => (string) $phantomJob->id,
                    'label' => ['en' => $phantomJob->name],
                    'meta' => [
                        'icon_url' => $phantomJob->icon_url,
                        'transparent_icon_url' => $phantomJob->transparent_icon_url,
                        'sprite_url' => $phantomJob->sprite_url,
                    ],
                ])
                ->values()
                ->all(),
            'bozja_holsters' => $groupId === null
                ? []
                : BozjaHolster::schemaOptionsForGroup($groupId),
            'raid_positions' => RaidPosition::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (RaidPosition $raidPosition) => [
                    'key' => $raidPosition->key,
                    'label' => ['en' => $raidPosition->name],
                    'meta' => [
                        'icon_url' => $raidPosition->icon_url,
                    ],
                ])
                ->values()
                ->all(),
            default => BozjaItem::supportsSource($question['source'] ?? null)
                ? BozjaItem::schemaOptions((string) $question['source'])
                : collect($question['options'] ?? [])
                    ->map(fn (array $option) => [
                        'key' => (string) ($option['key'] ?? $option['value'] ?? ''),
                        'label' => is_array($option['label'] ?? null)
                            ? $option['label']
                            : ['en' => (string) ($option['key'] ?? $option['value'] ?? '')],
                        'meta' => is_array($option['meta'] ?? null) ? $option['meta'] : null,
                    ])
                    ->filter(fn (array $option) => $option['key'] !== '')
                    ->values()
                    ->all(),
        };

        return $this->appendAnyOption($question, $options);
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<int, array<string, mixed>>  $options
     * @return array<int, array<string, mixed>>
     */
    private function appendAnyOption(array $question, array $options): array
    {
        if (! $this->supportsAnyOption($question)) {
            return $options;
        }

        $hasAnyOption = collect($options)
            ->contains(fn (array $option) => (string) ($option['key'] ?? '') === self::ANY_OPTION_KEY);

        if ($hasAnyOption) {
            return $options;
        }

        $options[] = [
            'key' => self::ANY_OPTION_KEY,
            'label' => $this->anyOptionLabel($question),
            'meta' => [
                'is_any' => true,
            ],
        ];

        return $options;
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, string|null>
     */
    private function anyOptionLabel(array $question): array
    {
        return is_array($question['any_label'] ?? null)
            ? $question['any_label']
            : ['en' => 'Any'];
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private function supportsAnyOption(array $question): bool
    {
        if (($question['type'] ?? null) === 'holster_pair_list' && ($question['source'] ?? null) === 'bozja_holsters') {
            return true;
        }

        return (bool) ($question['accepts_any'] ?? false)
            && in_array((string) ($question['type'] ?? ''), ['single_select', 'multi_select'], true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeExistingApplication(?ActivityApplication $application): ?array
    {
        if (! $application) {
            return null;
        }

        return [
            'id' => $application->id,
            'selected_character_id' => $application->selected_character_id,
            'status' => $application->status,
            'is_rostered' => $this->applicationWithdrawalService->applicationIsRostered($application),
            'notes' => $application->notes,
            'squad' => $application->squad?->name,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'review_reason' => $application->localizedReviewReason(),
            'applicant_character' => $application->applicant_lodestone_id ? [
                'lodestone_id' => $application->applicant_lodestone_id,
                'name' => $application->applicant_character_name,
                'world' => $application->applicant_world,
                'datacenter' => $application->applicant_datacenter,
                'avatar_url' => $application->applicant_avatar_url,
            ] : null,
            'answers' => $application->answers
                ->mapWithKeys(fn ($answer) => [$answer->question_key => $answer->value])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeRememberedApplicationDefaults(
        ?int $userId,
        Activity $activity,
        ?ActivityTypeVersion $activityTypeVersion,
        ?ActivityApplication $existingApplication,
        ?string $guestAccessToken = null,
    ): ?array {
        if ($userId === null || $existingApplication !== null || $guestAccessToken !== null) {
            return null;
        }

        $defaults = UserActivityApplicationDefault::query()
            ->where('user_id', $userId)
            ->where('activity_type_id', $activity->activity_type_id)
            ->first();

        if (! $defaults instanceof UserActivityApplicationDefault) {
            return null;
        }

        $characterIds = Character::query()
            ->where('user_id', $userId)
            ->pluck('id')
            ->all();

        $selectedCharacterId = in_array($defaults->selected_character_id, $characterIds, true)
            ? $defaults->selected_character_id
            : null;

        $notes = is_string($defaults->notes) && mb_strlen($defaults->notes) <= ActivityApplication::NOTES_MAX_LENGTH
            ? $defaults->notes
            : null;

        $answers = $this->filterRememberedApplicationAnswers(
            $defaults->answers ?? [],
            $activityTypeVersion,
            $activity->group_id,
        );

        if ($selectedCharacterId === null && $notes === null && $answers === []) {
            return null;
        }

        return [
            'selected_character_id' => $selectedCharacterId,
            'notes' => $notes,
            'answers' => $answers,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function applicationCharactersForUser(int $userId): array
    {
        return Character::query()
            ->with([
                'classes:id',
                'phantomJobs:id',
            ])
            ->where('user_id', $userId)
            ->orderBy('name')
            ->get()
            ->map(fn (Character $character) => [
                'id' => $character->id,
                'name' => $character->name,
                'avatar_url' => $character->avatar_url,
                'world' => $character->world,
                'datacenter' => $character->datacenter,
                'is_primary' => (bool) $character->is_primary,
                'verified_at' => $character->verified_at?->toIso8601String(),
                'claimed_at' => $character->claimed_at?->toIso8601String(),
                'preferred_character_class_ids' => $character->classes
                    ->filter(fn (CharacterClass $characterClass) => (bool) $characterClass->pivot?->is_preferred)
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->values()
                    ->all(),
                'preferred_phantom_job_ids' => $character->phantomJobs
                    ->filter(fn (PhantomJob $phantomJob) => (bool) $phantomJob->pivot?->is_preferred)
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     */
    private function storeRememberedApplicationDefaults(
        int $userId,
        Activity $activity,
        ?int $selectedCharacterId,
        array $answers,
        ?string $notes,
    ): void {
        $defaults = UserActivityApplicationDefault::query()
            ->where('user_id', $userId)
            ->where('activity_type_id', $activity->activity_type_id)
            ->first();

        if (! $defaults instanceof UserActivityApplicationDefault) {
            $defaults = new UserActivityApplicationDefault;
            $defaults->forceFill([
                'user_id' => $userId,
                'activity_type_id' => $activity->activity_type_id,
            ]);
        }

        $defaults->forceFill([
            'selected_character_id' => $selectedCharacterId,
            'answers' => collect($answers)
                ->mapWithKeys(fn (array $answer) => [
                    (string) ($answer['question_key'] ?? '') => $answer['value'] ?? null,
                ])
                ->filter(fn ($value, string $key) => $key !== '')
                ->all(),
            'notes' => $notes,
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateApplicationPayload(Request $request, Activity $activity, ?int $userId = null): array
    {
        $this->requestTextInputSanitizer->sanitize(
            $request,
            ['guest_applicant.name', 'guest_applicant.world', 'guest_applicant.datacenter', 'squad'],
            ['notes'],
        );

        $validated = $request->validate([
            'selected_character_id' => [$userId ? 'sometimes' : 'prohibited', 'nullable', 'integer', 'exists:characters,id'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:'.ActivityApplication::NOTES_MAX_LENGTH],
            'squad' => [$this->applicationSquads->supported($activity) ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:64'],
            'answers' => ['sometimes', 'array'],
            'remember_application_defaults' => [$userId ? 'sometimes' : 'prohibited', 'boolean'],
            'guest_applicant' => [$userId ? 'prohibited' : 'required', 'array'],
            'guest_applicant.lodestone_id' => [$userId ? 'prohibited' : 'required', 'string', 'regex:/\A[1-9][0-9]{0,19}\z/'],
            'guest_applicant.name' => [$userId ? 'prohibited' : 'required', 'string', 'max:255'],
            'guest_applicant.world' => [$userId ? 'prohibited' : 'required', 'string', 'max:255'],
            'guest_applicant.datacenter' => [$userId ? 'prohibited' : 'required', 'string', 'max:255'],
            'guest_applicant.avatar_url' => [$userId ? 'prohibited' : 'nullable', 'url', 'max:2048'],
        ]);

        if (MemberApi::active($request)) {
            $request->validate(['selected_character_id' => ['required', 'integer', Rule::exists('characters', 'id')->where('user_id', $userId)]]);
        }

        $characterId = $validated['selected_character_id'] ?? null;
        $selectedCharacter = null;

        if ($characterId) {
            $selectedCharacter = Character::query()->find($characterId);

            if (! $selectedCharacter || $selectedCharacter->user_id !== $userId) {
                throw ValidationException::withMessages([
                    'selected_character_id' => __('errors.invalid_application_character'),
                ]);
            }
        }

        $validated['applicant'] = $selectedCharacter
            ? $this->characterApplicantSnapshot($selectedCharacter)
            : $this->guestApplicantSnapshot($validated['guest_applicant'] ?? []);

        if (! $userId) {
            $this->ensureGuestApplicantCanBeUsed($validated['applicant']);
        }

        $validated['answers'] = $this->normalizeApplicationAnswers(
            $validated['answers'] ?? [],
            $activity->activityTypeVersion
        );
        $validated['answers'] = $this->sanitizeApplicationAnswers($validated['answers']);
        $this->validateApplicationAnswerLengths($validated['answers']);
        $validated['answers'] = $this->validateHolsterApplicationAnswers($validated['answers'], $activity);

        $requiredQuestionKeys = collect($activity->activityTypeVersion?->application_schema ?? [])
            ->filter(fn ($question) => is_array($question) && filled($question['key'] ?? null) && (bool) ($question['required'] ?? false))
            ->pluck('key')
            ->map(fn ($key) => (string) $key);

        $answersByKey = collect($validated['answers'])->keyBy('question_key');

        foreach ($requiredQuestionKeys as $questionKey) {
            $answer = $answersByKey->get($questionKey);
            $value = $answer['value'] ?? null;

            $isEmpty = match (true) {
                is_array($value) => count(array_filter($value, fn ($entry) => ! blank($entry))) === 0,
                is_bool($value) => false,
                default => blank($value),
            };

            if ($isEmpty) {
                throw ValidationException::withMessages([
                    sprintf('answers.%s', $questionKey) => __('validation.required', ['attribute' => $questionKey]),
                ]);
            }
        }

        return $validated;
    }

    private function hasExistingApplicationForApplicantLodestoneId(Activity $activity, string $lodestoneId, ?int $ignoreApplicationId = null): bool
    {
        $query = $activity->applications()
            ->where('applicant_lodestone_id', $lodestoneId)
            ->where('status', '!=', ActivityApplication::STATUS_WITHDRAWN);

        if ($ignoreApplicationId !== null) {
            $query->whereKeyNot($ignoreApplicationId);
        }

        return $query->exists();
    }

    /**
     * @param  array{lodestone_id: string, name: string, world: string, datacenter: string, avatar_url: ?string}  $applicant
     */
    private function ensureGuestApplicantCanBeUsed(array $applicant): void
    {
        $this->guestCharacters->ensureEligible($applicant);
    }

    private function resolveGuestApplicantCharacter(array $applicant): Character
    {
        return $this->guestCharacters->resolve($applicant);
    }

    private function findGuestApplicationByAccessToken(Activity $activity, string $accessToken, bool $lock = false): ActivityApplication
    {
        return $activity->applications()
            ->with('answers')
            ->whereNull('user_id')
            ->where('guest_access_token', $accessToken)
            ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->firstOrFail();
    }

    private function confirmationSessionKey(int $activityId): string
    {
        return sprintf('activities.%d.application_confirmation', $activityId);
    }

    private function ensureSelectedCharacterIsNotAlreadyAssigned(
        Activity $activity,
        int $characterId,
        ?ActivityApplication $application = null,
    ): void {
        $assignedSlot = $application
            ? $this->assignedSlotForApplication($activity, $application)
            : null;

        $assignedSlotExists = $activity->slots()
            ->where('assigned_character_id', $characterId)
            ->when($assignedSlot, fn ($query) => $query->where('id', '!=', $assignedSlot->id))
            ->exists();

        if (! $assignedSlotExists) {
            return;
        }

        throw ValidationException::withMessages([
            'selected_character_id' => __('errors.this_character_is_already_assigned_to_this_run'),
        ]);
    }

    private function assignedSlotForApplication(
        Activity $activity,
        ActivityApplication $application,
        bool $lockForUpdate = false,
    ): ?ActivitySlot {
        if (! $application->selected_character_id) {
            return null;
        }

        if (! in_array($application->status, [
            ActivityApplication::STATUS_ASSIGNED,
            ActivityApplication::STATUS_ON_BENCH,
        ], true)) {
            return null;
        }

        return $activity->slots()
            ->with(['assignedCharacter', 'fieldValues', 'assignments'])
            ->where('assigned_character_id', $application->selected_character_id)
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function ensureActivityAcceptsApplications(Activity $activity): void
    {
        if (! $activity->acceptsApplications()) {
            abort(403);
        }
    }

    /**
     * @return array{lodestone_id: string, name: string, world: string, datacenter: string, avatar_url: ?string}
     */
    private function characterApplicantSnapshot(Character $character): array
    {
        return [
            'lodestone_id' => (string) $character->lodestone_id,
            'name' => (string) $character->name,
            'world' => (string) $character->world,
            'datacenter' => (string) $character->datacenter,
            'avatar_url' => filled($character->avatar_url) ? (string) $character->avatar_url : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $guestApplicant
     * @return array{lodestone_id: string, name: string, world: string, datacenter: string, avatar_url: ?string}
     */
    private function guestApplicantSnapshot(array $guestApplicant): array
    {
        return [
            'lodestone_id' => trim((string) ($guestApplicant['lodestone_id'] ?? '')),
            'name' => trim((string) ($guestApplicant['name'] ?? '')),
            'world' => trim((string) ($guestApplicant['world'] ?? '')),
            'datacenter' => trim((string) ($guestApplicant['datacenter'] ?? '')),
            'avatar_url' => filled($guestApplicant['avatar_url'] ?? null)
                ? trim((string) $guestApplicant['avatar_url'])
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    private function filterRememberedApplicationAnswers(
        array $answers,
        ?ActivityTypeVersion $activityTypeVersion,
        int $groupId,
    ): array {
        $questionDefinitions = collect($activityTypeVersion?->application_schema ?? [])
            ->filter(fn ($question) => is_array($question) && filled($question['key'] ?? null))
            ->mapWithKeys(fn (array $question) => [(string) $question['key'] => $question]);

        $filtered = [];

        foreach ($questionDefinitions as $questionKey => $question) {
            if (! array_key_exists($questionKey, $answers)) {
                continue;
            }

            $value = $this->filterRememberedApplicationAnswerValue(
                value: $answers[$questionKey],
                question: $question,
                groupId: $groupId,
            );

            if ($value === null) {
                continue;
            }

            $filtered[$questionKey] = $value;
        }

        return $filtered;
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array<int, array<string, mixed>>
     */
    private function normalizeApplicationAnswers(array $answers, ?ActivityTypeVersion $activityTypeVersion): array
    {
        $questionDefinitions = collect($activityTypeVersion?->application_schema ?? [])
            ->filter(fn ($question) => is_array($question) && filled($question['key'] ?? null))
            ->mapWithKeys(fn (array $question) => [(string) $question['key'] => $question]);

        return collect($answers)
            ->filter(fn ($value, $key) => is_string($key) && $questionDefinitions->has($key))
            ->map(function ($value, string $key) use ($questionDefinitions) {
                /** @var array<string, mixed> $question */
                $question = $questionDefinitions->get($key);

                if (($question['type'] ?? null) === 'number' && isset($question['integer_range']) && $value !== null && $value !== '') {
                    [$min, $max] = $question['integer_range'];
                    validator(['answers' => [$key => $value]], ["answers.$key" => ['integer', "between:$min,$max"]], [], [
                        "answers.$key" => $question['label'][app()->getLocale()] ?? $question['label']['en'] ?? $key,
                    ])->validate();
                    $value = (int) $value;
                }

                return [
                    'question_key' => $key,
                    'question_label' => is_array($question['label'] ?? null) ? $question['label'] : ['en' => $key],
                    'question_type' => (string) ($question['type'] ?? 'text'),
                    'source' => $question['source'] ?? null,
                    'value' => $value,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<int, array<string, mixed>>
     */
    private function validateHolsterApplicationAnswers(array $answers, Activity $activity): array
    {
        $questions = collect($activity->activityTypeVersion?->application_schema ?? [])
            ->filter(fn ($question) => is_array($question) && ($question['source'] ?? null) === 'bozja_holsters')
            ->keyBy(fn (array $question) => (string) ($question['key'] ?? ''));

        foreach ($answers as $index => $answer) {
            if (($answer['source'] ?? null) !== 'bozja_holsters') {
                continue;
            }

            $questionKey = (string) ($answer['question_key'] ?? '');
            $question = $questions->get($questionKey);

            if (! is_array($question)) {
                continue;
            }

            if (($question['type'] ?? null) === 'holster_pair_list') {
                $answers[$index]['value'] = $this->bozjaHolsterPairService->validateApplicationPairs(
                    value: $answer['value'] ?? null,
                    groupId: (int) $activity->group_id,
                    attribute: "answers.{$questionKey}",
                );

                continue;
            }

            $allowedKeys = collect($this->resolveQuestionOptions($question, $activity->group_id))
                ->pluck('key')
                ->map(fn ($key) => (string) $key)
                ->all();
            $selectedKeys = collect(is_array($answer['value'] ?? null) ? $answer['value'] : [$answer['value'] ?? null])
                ->filter(fn ($value) => is_scalar($value) && filled((string) $value))
                ->map(fn ($value) => (string) $value);

            if ($selectedKeys->contains(fn (string $key) => ! in_array($key, $allowedKeys, true))) {
                throw ValidationException::withMessages([
                    "answers.{$questionKey}" => __('errors.holster_unavailable'),
                ]);
            }
        }

        return $answers;
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private function filterRememberedApplicationAnswerValue(mixed $value, array $question, int $groupId): mixed
    {
        $questionType = (string) ($question['type'] ?? 'text');

        return match ($questionType) {
            'single_select' => $this->filterRememberedSingleSelectAnswerValue($value, $question, $groupId),
            'multi_select' => $this->filterRememberedMultiSelectAnswerValue($value, $question, $groupId),
            'holster_pair_list' => $this->bozjaHolsterPairService->filterRememberedPairs($value, $groupId),
            'boolean' => $this->filterRememberedBooleanAnswerValue($value),
            'number' => $this->filterRememberedNumberAnswerValue($value),
            'textarea', 'text', 'url' => $this->filterRememberedTextAnswerValue($value, $questionType),
            default => $this->filterRememberedTextAnswerValue($value, 'text'),
        };
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private function filterRememberedSingleSelectAnswerValue(mixed $value, array $question, int $groupId): ?string
    {
        if (! is_scalar($value) || blank((string) $value)) {
            return null;
        }

        $normalized = (string) $value;
        $allowedKeys = collect($this->resolveQuestionOptions($question, $groupId))
            ->pluck('key')
            ->map(fn ($key) => (string) $key)
            ->all();

        return in_array($normalized, $allowedKeys, true) ? $normalized : null;
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, string>|null
     */
    private function filterRememberedMultiSelectAnswerValue(mixed $value, array $question, int $groupId): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $allowedKeys = collect($this->resolveQuestionOptions($question, $groupId))
            ->pluck('key')
            ->map(fn ($key) => (string) $key)
            ->all();

        $filtered = collect($value)
            ->filter(fn ($entry) => is_scalar($entry) && in_array((string) $entry, $allowedKeys, true))
            ->map(fn ($entry) => (string) $entry)
            ->values()
            ->all();

        return $filtered !== [] ? $filtered : null;
    }

    private function filterRememberedBooleanAnswerValue(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_string($value)) {
            $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return is_bool($normalized) ? $normalized : null;
        }

        return null;
    }

    private function filterRememberedNumberAnswerValue(mixed $value): ?string
    {
        if (! is_scalar($value) || blank((string) $value) || ! is_numeric($value)) {
            return null;
        }

        return (string) $value;
    }

    private function filterRememberedTextAnswerValue(mixed $value, string $questionType): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        $limit = $this->answerLengthLimit($questionType);

        if ($limit !== null && ! $this->answerValueFitsWithinLimit($value, $limit)) {
            return null;
        }

        return $value;
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeApplicationAnswers(array $answers): array
    {
        return collect($answers)
            ->map(function (array $answer): array {
                $type = (string) ($answer['question_type'] ?? 'text');

                if ($type === 'textarea') {
                    $answer['value'] = $this->sanitizeAnswerValue($answer['value'] ?? null, multiline: true);

                    return $answer;
                }

                if ($type === 'text') {
                    $answer['value'] = $this->sanitizeAnswerValue($answer['value'] ?? null);
                }

                return $answer;
            })
            ->all();
    }

    private function sanitizeAnswerValue(mixed $value, bool $multiline = false): mixed
    {
        if (is_string($value)) {
            return $multiline
                ? $this->requestTextInputSanitizerValue($value, true)
                : $this->requestTextInputSanitizerValue($value, false);
        }

        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $entry) {
            $value[$key] = $this->sanitizeAnswerValue($entry, $multiline);
        }

        return $value;
    }

    private function requestTextInputSanitizerValue(string $value, bool $multiline): string
    {
        return $multiline
            ? $this->textInputSanitizer->sanitizeMultiline($value) ?? ''
            : $this->textInputSanitizer->sanitizeSingleLine($value) ?? '';
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     */
    private function validateApplicationAnswerLengths(array $answers): void
    {
        foreach ($answers as $answer) {
            $questionKey = (string) ($answer['question_key'] ?? '');
            $limit = $this->answerLengthLimit((string) ($answer['question_type'] ?? ''));

            if ($questionKey === '' || $limit === null) {
                continue;
            }

            if (! $this->answerValueFitsWithinLimit($answer['value'] ?? null, $limit)) {
                throw ValidationException::withMessages([
                    "answers.{$questionKey}" => __('validation.max.string', ['attribute' => $questionKey, 'max' => $limit]),
                ]);
            }
        }
    }

    private function answerLengthLimit(string $questionType): ?int
    {
        return match ($questionType) {
            'text' => ActivityApplicationAnswer::TEXT_VALUE_MAX_LENGTH,
            'textarea' => ActivityApplicationAnswer::TEXTAREA_VALUE_MAX_LENGTH,
            'url' => ActivityApplicationAnswer::URL_VALUE_MAX_LENGTH,
            default => null,
        };
    }

    private function answerValueFitsWithinLimit(mixed $value, int $limit): bool
    {
        if (is_string($value)) {
            return mb_strlen($value) <= $limit;
        }

        if (! is_array($value)) {
            return true;
        }

        foreach ($value as $entry) {
            if (! $this->answerValueFitsWithinLimit($entry, $limit)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     */
    private function syncApplicationAnswers(ActivityApplication $application, array $answers): void
    {
        $application->answers()->delete();

        foreach ($answers as $answer) {
            $application->answers()->create($answer);
        }
    }
}
