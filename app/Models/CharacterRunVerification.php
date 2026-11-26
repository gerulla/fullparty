<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CharacterRunVerification extends Model
{
    public const VALID = 'valid';

    public const PENDING = 'pending';

    public const INVALID = 'invalid';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'attended_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'pending_until' => 'immutable_datetime',
        'evidence' => 'array',
    ];
}
