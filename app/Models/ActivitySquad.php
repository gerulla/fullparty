<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivitySquad extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'normalized_name'];

    public function applications(): HasMany
    {
        return $this->hasMany(ActivityApplication::class, 'squad_id');
    }
}
