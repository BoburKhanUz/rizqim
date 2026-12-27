<?php

namespace App\Domain\CustomerApp\Identity;

use Illuminate\Database\Eloquent\Model;

/**
 * Phase 9, C0-S1 (plan 3.1, H4): "your account was signed in to from a new device" (SignInNotices).
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property int|null $device_id
 * @property string|null $device_name
 * @property string|null $platform
 * @property int|null $telegram_message_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon|null $answered_at
 * @property string|null $answer
 */
class SignInNotice extends Model
{
    public const ME = 'me';
    public const NOT_ME = 'not_me';
    // Not an answer (answered_at stays empty): the sign-in the notice is about was approved by the account's holder
    // in the Telegram bot, so its install is not in question (SignInNotices::answer)
    public const APPROVED = 'approved';

    public $timestamps = false;

    protected $fillable = ['public_id', 'user_id', 'device_id', 'device_name', 'platform', 'telegram_message_id', 'created_at', 'answered_at', 'answer'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'answered_at' => 'datetime'];
    }
}
