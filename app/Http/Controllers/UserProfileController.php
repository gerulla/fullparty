<?php

namespace App\Http\Controllers;

use App\Models\CharacterClass;
use App\Models\User;
use App\Models\UserHomeProfile;
use App\Services\Auth\GuestAccountSession;
use App\Services\Dashboard\HomeAccountCompletionDataService;
use App\Services\Dashboard\HomeActivityOverviewDataService;
use App\Services\Dashboard\HomeBannerDataService;
use App\Services\Dashboard\ProfileGroups;
use App\Services\Dashboard\ProfileRunHistory;
use App\Support\ProfileAchievementPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserProfileController extends Controller
{
    public function __construct(
        private readonly HomeBannerDataService $homeBannerDataService,
        private readonly HomeActivityOverviewDataService $homeActivityOverviewDataService,
        private readonly HomeAccountCompletionDataService $homeAccountCompletionDataService,
    ) {}

    public function show(Request $request, User $user, ProfileGroups $groups, ProfileRunHistory $history, GuestAccountSession $guests): Response|RedirectResponse
    {
        $viewer = $request->user();
        if (! $viewer?->is($user)) {
            abort_if($user->banned_at || $user->isAnonymized(), 404);

            if (! $user->showsProfileToVisitor($viewer?->id)) {
                return $user->profile_visibility === User::PROFILE_SIGNED_IN
                    ? redirect()->guest(route('login'))
                    : Inertia::render('Profile/Private');
            }

            return Inertia::render('Profile/Public', [
                'profileId' => $user->id,
                'platforms' => $user->platforms ?? [],
                'name' => $user->name,
                'avatarUrl' => $user->avatar_url,
                'backgroundImage' => $user->homeProfile?->background_image_url,
                'description' => $user->homeProfile?->description,
                'character' => fn () => $user->public_characters ? $this->homeBannerDataService->baseForUser($user)['character'] : null,
                'setupComplete' => fn () => $this->homeAccountCompletionDataService->forUser($user)['is_complete'],
                'showRecentActivity' => $user->show_profile_activity,
                ...$this->profileSections($user, $viewer, $groups, $history, $guests->current($request) !== null),
            ]);
        }

        if (! $viewer->hasVerifiedEmail()) {
            return redirect()->guest(route('verification.notice'));
        }

        if (app()->environment(['local', 'development']) && $request->query('preview') === 'private') {
            return Inertia::render('Profile/Private');
        }

        return Inertia::render('Profile/Show', [
            'profile' => fn () => $this->serializeProfile($user),
            'homeProfileOptions' => fn () => [
                'character_classes' => $this->serializeCharacterClassOptions(),
            ],
            'homeBanner' => fn () => $this->homeBannerDataService->baseForUser($user),
            'homeBannerDetails' => Inertia::optional(fn () => $this->homeBannerDataService->detailsForUser($user)),
            'homeActivityOverview' => Inertia::optional(fn () => $this->homeActivityOverviewDataService->forUser($user)),
            ...$this->profileSections($user, $viewer, $groups, $history),
            'homeAccountCompletion' => Inertia::defer(
                fn () => $this->homeAccountCompletionDataService->forUser($user),
                'home-account-completion',
            ),
        ]);
    }

    private function profileSections(User $user, ?User $viewer, ProfileGroups $groups, ProfileRunHistory $history, bool $guestSession = false): array
    {
        $owner = $viewer?->is($user);
        $sections = [];
        if (config('app.profile_achievements_enabled') && ($owner || $user->show_profile_achievements)) {
            $sections['achievements'] = fn () => ProfileAchievementPreview::forProfile($user->homeProfile);
        }
        if ($owner || $user->show_profile_groups) {
            $sections['featuredGroups'] = fn () => $groups->choices($user, $viewer, $user->homeProfile?->featured_group_ids ?? [], $guestSession);
        }
        if ($owner || $user->show_profile_activity) {
            $sections['weeklyParticipation'] = Inertia::defer(fn () => $this->homeBannerDataService->weeklyParticipation($user));
            $sections['runHistory'] = Inertia::defer(fn () => $history->page($user, $viewer));
        }

        return $sections;
    }

    public function history(Request $request, User $user, ProfileRunHistory $history): JsonResponse
    {
        $viewer = $request->user();
        if ($viewer?->is($user)) {
            abort_unless($viewer->hasVerifiedEmail(), 403);
        } else {
            abort_if($user->banned_at || $user->isAnonymized() || ! $user->show_profile_activity || ! $user->showsProfileToVisitor($viewer?->id), 404);
        }
        $before = $request->validate([
            'before_id' => ['required_with:before_date', 'integer', 'min:1'],
            'before_date' => ['required_with:before_id', 'date_format:Y-m-d H:i:s'],
        ]);

        return response()->json($history->page($user, $viewer, $before));
    }

    public function startCelebration(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->is($user), 404);

        return response()->json($this->homeAccountCompletionDataService->startCelebration($user));
    }

    public function groups(Request $request, User $user, ProfileGroups $groups): JsonResponse
    {
        abort_unless($request->user()->is($user), 404);

        return response()->json($groups->choices($user, $user));
    }

    public function updateShowcase(Request $request, User $user): RedirectResponse
    {
        abort_unless(config('app.profile_achievements_enabled') && $request->user()->is($user), 404);
        $data = $request->validate([
            'showcase' => ['present', 'array', 'list', 'max:'.ProfileAchievementPreview::SHOWCASE_LIMIT],
            'showcase.*' => ['required', 'string', 'distinct', Rule::in(array_keys(ProfileAchievementPreview::CATALOG))],
        ]);
        $user->homeProfile()->updateOrCreate([], ['featured_achievement_keys' => $data['showcase']]);

        return back();
    }

    public function updateGroups(Request $request, User $user, ProfileGroups $groups): RedirectResponse
    {
        abort_unless($request->user()->is($user), 404);
        $data = $request->validate([
            'groups' => ['present', 'array', 'list', 'max:2'],
            'groups.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $groups->save($user, $data['groups']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProfile(User $user): array
    {
        $user->loadMissing([
            'homeProfile.displayCharacterClass',
            'primaryCharacter',
        ]);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'setup_celebrated' => $user->account_completion_celebrated_at !== null,
            'platforms' => $user->platforms ?? [],
            'home_profile' => $this->serializeHomeProfile($user->homeProfile),
            'primary_character' => $user->primaryCharacter ? [
                'id' => $user->primaryCharacter->id,
                'name' => $user->primaryCharacter->name,
                'world' => $user->primaryCharacter->world,
                'datacenter' => $user->primaryCharacter->datacenter,
                'avatar_url' => $user->primaryCharacter->avatar_url,
            ] : null,
        ];
    }

    /**
     * @return array{
     *     display_character_class_id: int|null,
     *     description: string|null,
     *     background_image_url: string|null,
     *     display_job: array<string, mixed>|null
     * }
     */
    private function serializeHomeProfile(?UserHomeProfile $homeProfile): array
    {
        return [
            'display_character_class_id' => $homeProfile?->display_character_class_id,
            'description' => $homeProfile?->description,
            'background_image_url' => $homeProfile?->background_image_url,
            'display_job' => $homeProfile?->displayCharacterClass
                ? $this->serializeCharacterClass($homeProfile->displayCharacterClass)
                : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeCharacterClassOptions(): array
    {
        return CharacterClass::query()
            ->orderBy('name')
            ->get(['id', 'name', 'shorthand', 'role', 'icon_url', 'flaticon_url'])
            ->map(fn (CharacterClass $characterClass) => $this->serializeCharacterClass($characterClass))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCharacterClass(CharacterClass $characterClass): array
    {
        return [
            'id' => $characterClass->id,
            'name' => $characterClass->name,
            'shorthand' => $characterClass->shorthand,
            'role' => $characterClass->role,
            'icon_url' => $characterClass->icon_url,
            'flaticon_url' => $characterClass->flaticon_url,
        ];
    }
}
