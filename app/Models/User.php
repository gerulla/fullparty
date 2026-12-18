<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'avatar_url',
    'public_profile',
    'profile_visibility',
    'show_profile_achievements',
    'show_profile_groups',
    'show_profile_activity',
    'public_characters',
    'application_notifications',
    'run_and_reminder_notifications',
    'group_update_notifications',
    'assignment_notifications',
    'account_character_notifications',
    'system_notice_notifications',
    'platforms',
    'email_notifications',
    'discord_notifications',
    'discord_link_token_hash',
    'discord_link_token_expires_at',
    'time_display_mode',
    'page_transition_enabled',
    'seasonal_theme',
    'notification_preferences_reviewed_at',
    'account_completion_celebrated_at',
])]
#[Hidden(['password', 'remember_token', 'discord_login_welcome_recorded_at'])]
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const TIME_DISPLAY_LOCAL = 'local';

    public const TIME_DISPLAY_SERVER = 'server';

    public const TIME_DISPLAY_MODES = [
        self::TIME_DISPLAY_LOCAL,
        self::TIME_DISPLAY_SERVER,
    ];

    public const PROFILE_EVERYONE = 'everyone';

    public const PROFILE_SIGNED_IN = 'signed_in';

    public const PROFILE_PRIVATE = 'private';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'banned_at' => 'datetime',
            'public_profile' => 'boolean',
            'profile_requires_sign_in' => 'boolean',
            'show_profile_achievements' => 'boolean',
            'show_profile_groups' => 'boolean',
            'show_profile_activity' => 'boolean',
            'public_characters' => 'boolean',
            'page_transition_enabled' => 'boolean',
            'seasonal_theme' => 'boolean',
            'medas_tour_pending' => 'boolean',
            'application_notifications' => 'boolean',
            'run_and_reminder_notifications' => 'boolean',
            'group_update_notifications' => 'boolean',
            'assignment_notifications' => 'boolean',
            'account_character_notifications' => 'boolean',
            'system_notice_notifications' => 'boolean',
            'platforms' => 'array',
            'email_notifications' => 'boolean',
            'discord_notifications' => 'boolean',
            'discord_link_token_expires_at' => 'datetime',
            'notification_preferences_reviewed_at' => 'datetime',
            'account_completion_celebrated_at' => 'datetime',
            'discord_login_welcome_recorded_at' => 'datetime',
        ];
    }

    protected function profileVisibility(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match (true) {
                ! $this->public_profile => self::PROFILE_PRIVATE,
                $this->profile_requires_sign_in === true => self::PROFILE_SIGNED_IN,
                default => self::PROFILE_EVERYONE,
            },
            set: fn (string $visibility): array => match ($visibility) {
                self::PROFILE_EVERYONE => ['public_profile' => true, 'profile_requires_sign_in' => false],
                self::PROFILE_SIGNED_IN => ['public_profile' => true, 'profile_requires_sign_in' => true],
                self::PROFILE_PRIVATE => ['public_profile' => false, 'profile_requires_sign_in' => false],
            },
        );
    }

    public function showsProfileToVisitor(?int $viewerId): bool
    {
        return match ($this->profile_visibility) {
            self::PROFILE_EVERYONE => true,
            self::PROFILE_SIGNED_IN => $viewerId !== null,
            default => false,
        };
    }

    public function primaryCharacter(): HasOne|User
    {
        return $this->hasOne(Character::class)->where('is_primary', true);
    }

    public function isAnonymized(): bool
    {
        return $this->name === 'Deleted User #'.$this->id
            && str_ends_with($this->email, '@deleted.fullparty.local');
    }

    public function characters(): User|HasMany
    {
        return $this->hasMany(Character::class)->where('verified_at', '!=', null);
    }

    public function socialAccounts(): User|HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function discordUserIntegration(): HasOne
    {
        return $this->hasOne(DiscordUserIntegration::class)->whereNull('revoked_at');
    }

    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)->latest();
    }

    public function notificationDeliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class)->latest();
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    public function groupNotificationPreferences(): HasMany
    {
        return $this->hasMany(GroupNotificationPreference::class);
    }

    public function ownedGroups(): HasMany
    {
        return $this->hasMany(Group::class, 'owner_id');
    }

    public function groupMemberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class);
    }

    public function groupAvailabilitySchedules(): HasMany
    {
        return $this->hasMany(GroupAvailabilitySchedule::class);
    }

    public function raidPlans(): HasMany
    {
        return $this->hasMany(RaidPlan::class, 'author_id');
    }

    public function receivedGroupNotes(): HasMany
    {
        return $this->hasMany(GroupUserNote::class);
    }

    public function authoredGroupNotes(): HasMany
    {
        return $this->hasMany(GroupUserNote::class, 'author_user_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_memberships')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function runListGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'user_run_list_groups')
            ->withTimestamps();
    }

    public function moderatedGroups(): BelongsToMany
    {
        return $this->groups()->wherePivotIn('role', [
            GroupMembership::ROLE_ADMIN,
            GroupMembership::ROLE_MODERATOR,
        ]);
    }

    public function memberGroups(): BelongsToMany
    {
        return $this->groups()->wherePivot('role', GroupMembership::ROLE_MEMBER);
    }

    public function organizedRuns(): HasMany
    {
        return $this->hasMany(Activity::class, 'organized_by_user_id');
    }

    public function createdActivityTypes(): HasMany
    {
        return $this->hasMany(ActivityType::class, 'created_by_user_id');
    }

    public function publishedActivityTypeVersions(): HasMany
    {
        return $this->hasMany(ActivityTypeVersion::class, 'published_by_user_id');
    }

    public function activityApplicationDefaults(): HasMany
    {
        return $this->hasMany(UserActivityApplicationDefault::class);
    }

    public function savedActivities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'activity_saves')
            ->withTimestamps();
    }

    public function homeProfile(): HasOne
    {
        return $this->hasOne(UserHomeProfile::class);
    }

    public function onboardingState(): HasOne
    {
        return $this->hasOne(UserOnboardingState::class);
    }
}
