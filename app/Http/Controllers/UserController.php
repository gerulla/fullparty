<?php

namespace App\Http\Controllers;

use App\Events\DiscordUserAppDisconnected;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\PlayerPlatformsRequest;
use App\Models\User;
use App\Rules\SafeImageDimensions;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationPreferenceSettingsService;
use App\Services\Users\UserAccountDeletionService;
use App\Services\Users\UserProfileCustomization;
use App\Services\Users\UserSettingsChanges;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use App\Support\Input\RequestTextInputSanitizer;
use App\Support\Integrations\MemberApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ACCOUNT_SETTING_LABEL_KEYS = [
        'name' => 'general.username',
        'avatar_url' => 'general.profile_picture',
        'password' => 'settings.account.password',
    ];

    private const PRIVACY_SETTING_LABEL_KEYS = [
        'public_profile' => 'settings.privacy.profile_visibility',
        'profile_visibility' => 'settings.privacy.profile_visibility',
        'show_profile_achievements' => 'settings.privacy.achievement_showcase',
        'show_profile_groups' => 'settings.privacy.featured_groups',
        'show_profile_activity' => 'settings.privacy.recent_activity',
        'public_characters' => 'settings.privacy.show_character_data',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly UserSettingsChanges $settingsChanges,
        private readonly NotificationPreferenceSettingsService $notificationPreferenceSettingsService,
        private readonly UserAccountDeletionService $userAccountDeletionService,
        private readonly RequestTextInputSanitizer $requestTextInputSanitizer,
        private readonly UserProfileCustomization $profileCustomization,
    ) {}

    public function changeUsername(Request $request)
    {
        $this->requestTextInputSanitizer->sanitize($request, ['username']);

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $this->profileCustomization->rename($user, $validated['username']);

        if (MemberApi::active($request)) {
            return MemberApi::success(['name' => $validated['username']]);
        }

        return redirect()
            ->route('settings')
            ->with('success', ['username_updated', $validated['username']]);
    }

    public function updatePlatforms(PlayerPlatformsRequest $request): RedirectResponse
    {
        $request->user()->update(['platforms' => $request->validated('platforms')]);

        return back();
    }

    public function changeProfilePicture(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'profile_picture' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', new SafeImageDimensions],
        ]);

        $avatarUrl = $this->profileCustomization->save($request->user(), $request->file('profile_picture'));
        if (MemberApi::active($request)) {
            return MemberApi::success(['avatar_url' => $avatarUrl]);
        }

        return to_route('settings')->with('success', ['profile_picture_updated']);
    }

    public function changeNotificationSettings(Request $request)
    {
        $validated = $request->validate([
            'application_notifications' => ['required', 'boolean'],
            'run_and_reminder_notifications' => ['required', 'boolean'],
            'group_update_notifications' => ['required', 'boolean'],
            'assignment_notifications' => ['required', 'boolean'],
            'account_character_notifications' => ['required', 'boolean'],
            'system_notice_notifications' => ['required', 'boolean'],
            'email_notifications' => ['required', 'boolean'],
            'discord_notifications' => ['required', 'boolean'],
            'notification_preferences' => ['sometimes', 'array'],
        ]);
        // Discord delivery uses the installed Discord app, not Discord as a login method.
        if (! $request->user()->discordUserIntegration()->exists()) {
            $validated['discord_notifications'] = false;
        }

        $user = $request->user();
        $originalValues = [
            'application_notifications' => $user->application_notifications,
            'run_and_reminder_notifications' => $user->run_and_reminder_notifications,
            'group_update_notifications' => $user->group_update_notifications,
            'assignment_notifications' => $user->assignment_notifications,
            'account_character_notifications' => $user->account_character_notifications,
            'system_notice_notifications' => $user->system_notice_notifications,
            'email_notifications' => $user->email_notifications,
            'discord_notifications' => $user->discord_notifications,
        ];

        $notificationPreferencesReviewedAt = $user->notification_preferences_reviewed_at ?? now();

        $notificationPreferences = $validated['notification_preferences'] ?? [];
        unset($validated['notification_preferences']);

        DB::transaction(function () use ($user, $validated, $notificationPreferencesReviewedAt, $notificationPreferences): void {
            $user->update([
                ...$validated,
                'notification_preferences_reviewed_at' => $notificationPreferencesReviewedAt,
            ]);

            if ($notificationPreferences !== []) {
                $this->notificationPreferenceSettingsService->persistUserPreferences($user, $notificationPreferences);
            }
        });

        $onboardingState = $user->onboardingState()->firstOrCreate([
            'user_id' => $user->id,
        ]);

        if ($onboardingState->notification_preferences_completed_at === null) {
            $onboardingState->update([
                'notification_preferences_completed_at' => $notificationPreferencesReviewedAt,
            ]);
        }

        $updatedUser = $user->fresh();
        $updatedValues = [
            'application_notifications' => $updatedUser->application_notifications,
            'run_and_reminder_notifications' => $updatedUser->run_and_reminder_notifications,
            'group_update_notifications' => $updatedUser->group_update_notifications,
            'assignment_notifications' => $updatedUser->assignment_notifications,
            'account_character_notifications' => $updatedUser->account_character_notifications,
            'system_notice_notifications' => $updatedUser->system_notice_notifications,
            'email_notifications' => $updatedUser->email_notifications,
            'discord_notifications' => $updatedUser->discord_notifications,
        ];
        $changes = $this->buildSettingsChanges($originalValues, $updatedValues);

        $this->settingsChanges->notifications($updatedUser, $changes);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'notifications' => [
                    'application_notifications' => (bool) $updatedUser->application_notifications,
                    'run_and_reminder_notifications' => (bool) $updatedUser->run_and_reminder_notifications,
                    'group_update_notifications' => (bool) $updatedUser->group_update_notifications,
                    'assignment_notifications' => (bool) $updatedUser->assignment_notifications,
                    'account_character_notifications' => (bool) $updatedUser->account_character_notifications,
                    'system_notice_notifications' => (bool) $updatedUser->system_notice_notifications,
                    'email_notifications' => (bool) $updatedUser->email_notifications,
                    'discord_notifications' => (bool) $updatedUser->discord_notifications,
                    'notification_preferences_reviewed_at' => $updatedUser->notification_preferences_reviewed_at?->toIso8601String(),
                    'notification_preferences' => $this->notificationPreferenceSettingsService->serializeUserPreferences($updatedUser),
                ],
            ]);
        }

        return redirect()
            ->route('settings')
            ->with('success', ['notification_settings_updated']);

    }

    public function disconnectDiscordIntegration(Request $request): RedirectResponse
    {
        $user = $request->user();
        $integration = $user->discordUserIntegration()->first();

        if (! $integration) {
            return redirect()
                ->route('settings')
                ->with('success', ['discord_integration_disconnected']);
        }

        DiscordUserAppDisconnected::dispatch($integration->id);

        $integration->update([
            'revoked_at' => now(),
        ]);

        $user->update([
            'discord_notifications' => false,
        ]);

        $this->auditLogger->log(
            action: 'user.discord_app.disconnected',
            severity: AuditSeverity::INFO,
            scopeType: AuditScope::USER,
            scopeId: $user->id,
            message: 'audit_log.activity.user.discord_app.disconnected',
            actor: $user,
            subject: $user,
            metadata: [
                'discord_user_id' => $integration->discord_user_id,
            ],
        );

        return redirect()
            ->route('settings')
            ->with('success', ['discord_integration_disconnected']);
    }

    public function generateDiscordLinkToken(Request $request): RedirectResponse
    {
        $user = $request->user();
        $plainToken = Str::upper(Str::random(8)).'-'.Str::upper(Str::random(8));
        $expiresAt = now()->addMinutes(30);

        $user->forceFill([
            'discord_link_token_hash' => hash('sha256', $plainToken),
            'discord_link_token_expires_at' => $expiresAt,
        ])->save();

        return redirect()
            ->route('settings')
            ->with('success', ['discord_user_link_token_generated'])
            ->with('flash_data', [
                'discord_user_link_token' => [
                    'token' => $plainToken,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
            ]);
    }

    public function changePrivacySettings(Request $request)
    {
        // Older member API clients still send the boolean preference.
        $usesVisibility = $request->has('profile_visibility');
        $validated = $request->validate([
            ...($usesVisibility
                ? ['profile_visibility' => ['required', Rule::in([User::PROFILE_EVERYONE, User::PROFILE_SIGNED_IN, User::PROFILE_PRIVATE])]]
                : ['public_profile' => ['required', 'boolean']]),
            'public_characters' => ['required', 'boolean'],
            'show_profile_achievements' => ['sometimes', 'required', 'boolean'],
            'show_profile_groups' => ['sometimes', 'required', 'boolean'],
            'show_profile_activity' => ['sometimes', 'required', 'boolean'],
        ]);

        $user = $request->user();
        $fields = array_keys($validated);
        $originalValues = $user->only($fields);

        $user->update($validated);

        $updatedUser = $user->fresh();
        $updatedValues = $updatedUser->only($fields);
        $changes = $this->buildSettingsChanges($originalValues, $updatedValues);

        $this->settingsChanges->logUserSettingsChange(
            user: $updatedUser,
            action: 'user.settings.privacy_updated',
            message: 'audit_log.events.user.settings.privacy_updated',
            changes: $changes,
        );

        $this->settingsChanges->notify(
            user: $updatedUser,
            type: 'user.settings.privacy_updated',
            titleKey: 'notifications.user.settings.privacy_updated.title',
            bodyKey: 'notifications.user.settings.privacy_updated.body',
            changes: $changes,
            fieldLabelKeys: self::PRIVACY_SETTING_LABEL_KEYS,
        );

        if (MemberApi::active($request)) {
            return MemberApi::success($validated);
        }

        return redirect()
            ->route('settings')
            ->with('success', ['privacy_settings_updated']);
    }

    public function changeTimeDisplayPreference(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'time_display_mode' => ['required', 'string', Rule::in(User::TIME_DISPLAY_MODES)],
        ]);

        $request->user()->update($validated);

        return response()->json([
            'success' => true,
            'time_display_mode' => $request->user()->time_display_mode,
        ]);
    }

    public function changePageTransitionPreference(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'page_transition_enabled' => ['required', 'boolean'],
        ]);

        $request->user()->update($validated);

        return redirect()->back();
    }

    public function changeSeasonalThemePreference(Request $request): JsonResponse
    {
        $request->user()->update($request->validate([
            'seasonal_theme' => ['required', 'boolean'],
        ]));

        return response()->json(['seasonal_theme' => $request->user()->seasonal_theme]);
    }

    public function changePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->forceFill([
            'password' => Hash::make($request->validated('password')),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $this->auditLogger->log(
            action: 'user.settings.password_updated',
            severity: AuditSeverity::INFO,
            scopeType: AuditScope::USER,
            scopeId: $user->id,
            message: 'audit_log.events.user.settings.password_updated',
            actor: $user,
            subject: $user,
            metadata: [
                'changed_fields' => ['password'],
            ],
        );

        $this->settingsChanges->notify(
            user: $user->fresh(),
            type: 'user.settings.password_updated',
            titleKey: 'notifications.user.settings.password_updated.title',
            bodyKey: 'notifications.user.settings.password_updated.body',
            changes: [
                'password' => [
                    'old' => null,
                    'new' => null,
                ],
            ],
            fieldLabelKeys: self::ACCOUNT_SETTING_LABEL_KEYS,
        );

        return redirect()
            ->route('settings')
            ->with('success', ['password_updated']);
    }

    public function destroyAccount(Request $request): RedirectResponse
    {
        $user = $request->user();

        $this->userAccountDeletionService->delete($user);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * @param  array<string, mixed>  $originalValues
     * @param  array<string, mixed>  $updatedValues
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function buildSettingsChanges(array $originalValues, array $updatedValues): array
    {
        return collect($updatedValues)
            ->keys()
            ->filter(fn (string $field) => $originalValues[$field] !== $updatedValues[$field])
            ->mapWithKeys(fn (string $field) => [
                $field => [
                    'old' => $originalValues[$field],
                    'new' => $updatedValues[$field],
                ],
            ])
            ->all();
    }
}
