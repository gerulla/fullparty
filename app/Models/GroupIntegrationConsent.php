<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GroupIntegrationConsent extends Model
{
    protected $fillable = ['group_integration_id', 'user_id', 'granted', 'decided_at', 'wording_version'];

    protected $casts = ['granted' => 'boolean', 'decided_at' => 'datetime'];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(GroupIntegration::class, 'group_integration_id');
    }
}
