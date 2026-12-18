<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Character extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'is_primary',
        'name',
        'world',
        'datacenter',
        'lodestone_id',
        'avatar_url',
        'token',
        'expires_at',
        'verified_at',
        'claimed_at',
        'lodestone_refreshed_at',
        'add_method',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'verification_generation' => 'integer',
        'qualifying_run_count' => 'integer',
        'expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'claimed_at' => 'datetime',
        'lodestone_refreshed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (Character $character) {
            if ($character->isDirty('user_id')) {
                if ($character->qualifying_run_count === 3 && ! $character->isClaimed()) {
                    $character->verified_at = null;
                }
                $character->verification_generation = (int) $character->getOriginal('verification_generation') + 1;
                $character->qualifying_run_count = 0;
            }
        });
    }

    /**
     * Get the user that owns the character.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the field values for the character.
     */
    public function fieldValues(): HasMany
    {
        return $this->hasMany(CharacterFieldValue::class);
    }

    /**
     * Get the classes attached to this character with level metadata.
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(CharacterClass::class, 'character_class_character')
            ->using(CharacterClassProgress::class)
            ->withPivot(['level', 'is_preferred'])
            ->withTimestamps();
    }

    /**
     * Get the preferred classes for this character.
     */
    public function preferredClasses(): BelongsToMany
    {
        return $this->classes()->wherePivot('is_preferred', true);
    }

    /**
     * Get the phantom jobs attached to this character with progress metadata.
     */
    public function phantomJobs(): BelongsToMany
    {
        return $this->belongsToMany(PhantomJob::class, 'character_phantom_job')
            ->using(PhantomJobProgress::class)
            ->withPivot(['current_level', 'is_preferred'])
            ->withTimestamps();
    }

    /**
     * Get the preferred phantom jobs for this character.
     */
    public function preferredPhantomJobs(): BelongsToMany
    {
        return $this->phantomJobs()->wherePivot('is_preferred', true);
    }

    public function hasJobProgressData(string $source): bool
    {
        // The scraper also stores zero when a category's Lodestone data is absent.
        return match ($source) {
            'character_classes' => $this->classes->contains(fn ($job) => (int) ($job->pivot?->level ?? 0) > 0),
            'phantom_jobs' => $this->phantomJobs->contains(fn ($job) => (int) ($job->pivot?->current_level ?? 0) > 0),
            default => false,
        };
    }

    /** @return array<int, array{level: ?int, is_preferred: bool}> */
    public function rosterClassProgress(): array
    {
        $this->loadMissing('classes:id');
        $hasLevels = $this->hasJobProgressData('character_classes');

        return $this->classes->mapWithKeys(fn (CharacterClass $class) => [
            $class->id => [
                'level' => $hasLevels ? $class->pivot->level : null,
                'is_preferred' => (bool) $class->pivot->is_preferred,
            ],
        ])->all();
    }

    /**
     * Get the occult progression data for this character.
     */
    public function occultProgress(): HasOne
    {
        return $this->hasOne(OccultProgress::class);
    }

    /**
     * Check if character is verified.
     */
    public function isVerified(): bool
    {
        return ! is_null($this->verified_at);
    }

    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    /**
     * Check if verification token has expired.
     */
    public function isTokenExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * Get a specific field value by slug.
     */
    public function getFieldValue(string $slug): mixed
    {
        $fieldValue = $this->fieldValues()
            ->whereHas('fieldDefinition', function ($query) use ($slug) {
                $query->where('slug', $slug);
            })
            ->with('fieldDefinition')
            ->first();

        if (! $fieldValue) {
            return null;
        }

        return $fieldValue->getCastedValue();
    }

    /**
     * Set a field value by slug.
     */
    public function setFieldValue(string $slug, mixed $value): void
    {
        $fieldDefinition = CharacterFieldDefinition::where('slug', $slug)->firstOrFail();

        $this->fieldValues()->updateOrCreate(
            ['character_field_definition_id' => $fieldDefinition->id],
            ['value' => $value]
        );
    }
}
