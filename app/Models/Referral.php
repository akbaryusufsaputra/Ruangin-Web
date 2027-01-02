<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One new account that signed up with a code. inviter_id is null for video codes. */
class Referral extends Model
{
    protected $fillable = ['referral_code_id', 'inviter_id', 'friend_id', 'device_hash', 'google_sub'];

    protected $hidden = ['device_hash', 'google_sub'];

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id')->withTrashed();
    }

    public function friend(): BelongsTo
    {
        return $this->belongsTo(User::class, 'friend_id')->withTrashed();
    }
}
