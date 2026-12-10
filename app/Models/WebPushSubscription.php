<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebPushSubscription extends Model
{
    public const COOKIE = 'fullparty_push_device';

    protected $fillable = ['user_id', 'endpoint_hash', 'subscription', 'locale'];

    protected $hidden = ['subscription', 'endpoint_hash'];

    protected $casts = ['subscription' => 'encrypted:array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
