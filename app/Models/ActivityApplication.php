<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class ActivityApplication extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_ON_BENCH = 'on_bench';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ASSIGNED,
        self::STATUS_ON_BENCH,
        self::STATUS_DECLINED,
        self::STATUS_CANCELLED,
        self::STATUS_WITHDRAWN,
    ];

    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ASSIGNED,
        self::STATUS_ON_BENCH,
    ];

    public const WITHDRAWABLE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ASSIGNED,
        self::STATUS_ON_BENCH,
    ];

    public const NOTES_MAX_LENGTH = 5000;

    public const REVIEW_REASON_MAX_LENGTH = 2000;

    protected $fillable = [
        'activity_id',
        'squad_id',
        'user_id',
        'selected_character_id',
        'applicant_lodestone_id',
        'applicant_character_name',
        'applicant_world',
        'applicant_datacenter',
        'applicant_avatar_url',
        'guest_access_token',
        'guest_account_id',
        'is_self_assignment',
        'status',
        'notes',
        'reviewed_by_user_id',
        'submitted_at',
        'edited_at',
        'reviewed_at',
        'review_reason',
    ];

    protected $casts = [
        'is_self_assignment' => 'boolean',
        'submitted_at' => 'datetime',
        'edited_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function localizedReviewReason(): ?string
    {
        // Only the system's default cancellation sentence is translated; moderator-written reasons stay intact.
        if ($this->status === self::STATUS_CANCELLED && $this->review_reason === 'Run cancelled.') {
            return __('ui.run_cancelled');
        }

        return $this->review_reason;
    }

    public function isEditableFor(Activity $activity): bool
    {
        return $activity->acceptsApplications() && in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function squad(): BelongsTo
    {
        return $this->belongsTo(ActivitySquad::class, 'squad_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function selectedCharacter(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'selected_character_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ActivityApplicationAnswer::class);
    }

    public function latestPlacement(): HasOne
    {
        return $this->hasOne(ActivitySlotAssignment::class, 'application_id')->ofMany(['assigned_at' => 'max', 'id' => 'max']);
    }

    public static function generateGuestAccessToken(): string
    {
        do {
            $token = Str::random(40);
        } while (self::query()->where('guest_access_token', $token)->exists());

        return $token;
    }
}
