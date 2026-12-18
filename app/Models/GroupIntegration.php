<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

final class GroupIntegration extends Model
{
    public const SCOPES = ['group:read', 'runs:read', 'members:read', 'applications:read', 'discord:read', 'resources:read'];

    protected $fillable = ['group_id', 'name', 'mode', 'production_activated_at', 'scopes', 'dev_key_hash', 'prod_key_hash'];

    protected $hidden = ['dev_key_hash', 'prod_key_hash'];

    protected $casts = ['scopes' => 'array', 'production_activated_at' => 'datetime'];

    protected static function booted(): void
    {
        self::creating(function (self $integration) {
            $integration->public_id = (string) Str::uuid();
        });
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(GroupIntegrationConsent::class);
    }

    public function permits(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public static function mintKey(string $mode): string
    {
        $prefix = match ($mode) {
            'development' => 'fp_dev_',
            'production' => 'fp_live_',
        };

        return $prefix.Str::random(48);
    }
}
