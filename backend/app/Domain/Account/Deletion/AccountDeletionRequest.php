<?php

namespace App\Domain\Account\Deletion;

use Illuminate\Database\Eloquent\Model;

/**
 * One request to delete an account (migration 2027_01_09_100310): pending during the wait, then canceled (taken back,
 * or the person became staff) or done (erased). Kept for good; holds no personal data, only the id of the users row,
 * which stays after the erasure.
 *
 * @property int $id
 * @property int $user_id
 * @property string $via app | miniapp | admin
 * @property string $state pending | canceled | done
 * @property \Illuminate\Support\Carbon $requested_at
 * @property \Illuminate\Support\Carbon $execute_after
 * @property \Illuminate\Support\Carbon|null $canceled_at
 * @property \Illuminate\Support\Carbon|null $done_at
 * @property \Illuminate\Support\Carbon|null $reminded_at
 * @property \Illuminate\Support\Carbon|null $postponed_from the day a held erasure was first due
 * @property \Illuminate\Support\Carbon|null $final_notice_at when the real day of a held erasure was fixed and announced
 * @property string|null $phone_hmac while pending: the marker's key of the phone the account has or had the proof of (AccountDeletion::keepPhoneKey)
 * @property string|null $keshbek_forfeited filled at the execution (the sum of this request's forfeit records)
 */
class AccountDeletionRequest extends Model
{
    public const PENDING = 'pending';

    public const CANCELED = 'canceled';

    public const DONE = 'done';

    public const VIA_APP = 'app';

    public const VIA_MINIAPP = 'miniapp';

    public const VIA_ADMIN = 'admin';

    protected $fillable = ['user_id', 'via', 'state', 'requested_at', 'execute_after', 'canceled_at', 'done_at', 'reminded_at', 'postponed_from', 'final_notice_at', 'phone_hmac', 'keshbek_forfeited'];

    protected $casts = [
        'requested_at' => 'datetime',
        'execute_after' => 'datetime',
        'canceled_at' => 'datetime',
        'done_at' => 'datetime',
        'reminded_at' => 'datetime',
        'postponed_from' => 'datetime',
        'final_notice_at' => 'datetime',
        'keshbek_forfeited' => 'decimal:2',
    ];

    public function isPending(): bool
    {
        return $this->state === self::PENDING;
    }

    /** ISO 8601, UTC: the API's form of every time (contract section 6) */
    public function executeAfterIso(): string
    {
        return $this->execute_after->toIso8601ZuluString();
    }
}
