<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

class PushDevice extends Model
{
    public const COOKIE = 'kis_push_device';

    protected $fillable = ['device_key', 'user_id', 'endpoint_hash', 'subscription'];

    protected $casts = ['subscription' => 'encrypted:array'];

    protected $hidden = ['device_key', 'subscription', 'endpoint_hash'];

    public function readSubscription(): ?array
    {
        try {
            return $this->subscription;
        } catch (DecryptException) {
            // A worker with a stale application key must not delete a valid registration.
            Log::warning('Cannot decrypt Web Push subscription.', ['device_id' => $this->getKey()]);

            return null;
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
