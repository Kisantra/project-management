<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushDevice extends Model
{
    public const COOKIE = 'kis_push_device';

    protected $fillable = ['device_key', 'user_id', 'endpoint_hash', 'subscription'];

    protected $casts = ['subscription' => 'encrypted:array'];

    protected $hidden = ['device_key', 'subscription', 'endpoint_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
