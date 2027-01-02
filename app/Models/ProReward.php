<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pro days an account earned or saved (see App\Services\Referral\ProRewards).
 *
 *   held      waiting 3 days, then Google is asked again
 *   stored    confirmed, waiting until the account is Free
 *   active    running now, covering starts_at..ends_at of the package period
 *   used / rejected / revoked   finished
 */
class ProReward extends Model
{
    /** A Pass bought while Pro was running. Paid for, so it ignores the referral switch and limits. */
    public const OWN = 'own';

    public const INVITE = 'invite';

    protected $fillable = ['source', 'kind', 'user_id', 'referral_id', 'transaction_id', 'status', 'reason', 'seconds', 'seconds_left', 'available_at', 'released_at', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'seconds' => 'integer', 'seconds_left' => 'integer', 'available_at' => 'datetime',
            'released_at' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** Seconds of an active reward that have not been used yet. */
    public function unusedSeconds(): int
    {
        return max(0, (int) now()->max($this->starts_at)->diffInSeconds($this->ends_at, false));
    }
}
