<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivitySeries extends Model
{
    protected $table = 'activity_series';

    protected $fillable = [
        'group_id', 'activity_type_version_id', 'created_by_user_id', 'organized_by_user_id',
        'organized_by_character_id', 'run_settings', 'frequency', 'timezone', 'first_starts_at',
        'total_occurrences', 'generated_count', 'next_starts_at', 'stop_from', 'scheduled_ahead', 'auto_schedule',
    ];

    protected $casts = [
        'run_settings' => 'array', 'first_starts_at' => 'immutable_datetime',
        'next_starts_at' => 'immutable_datetime', 'stop_from' => 'immutable_datetime',
        'total_occurrences' => 'integer', 'generated_count' => 'integer', 'scheduled_ahead' => 'integer', 'auto_schedule' => 'boolean',
    ];

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'activity_series_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ActivityTypeVersion::class, 'activity_type_version_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
