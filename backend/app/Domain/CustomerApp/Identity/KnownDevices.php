<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S1 (plan 3.1, "tanish qurilma"): the app installs an account has signed in from, by the SHA-256 of
 * the `device.uuid` the install itself sent. That value is the install's own secret: it is in no answer, on no
 * devices row and on no admin card (devices.uuid is another, server-made value that the account and the control
 * centre can read, and it is no key to anything here).
 *
 * "Known" has one use: a session that ran out on the same install is given again for an SMS code without asking the
 * account's holder first (they are told: a notice). It ends with every session that is ended on purpose: sign-out,
 * sign-out everywhere, a revoked device, a block, support closing the sessions or changing the phone, "this was not
 * me", a phone change on another install. Those paths call forget*(); besides, an install is not known when its
 * devices row is revoked or its last refresh token was revoked before it expired, whoever did that.
 */
class KnownDevices
{
    /**
     * The devices row of the install when it is known to the account, else null.
     */
    public function deviceOf(User $user, string $uuidHash): ?Device
    {
        if ($uuidHash === '') {
            return null;
        }

        $link = DeviceAccountLink::where('user_id', $user->id)->where('device_uuid_hash', $uuidHash)->whereNull('revoked_at')->first();
        if (!$link || $link->device_id === null) {
            return null;
        }

        $device = Device::whereKey($link->device_id)->where('user_id', $user->id)->where('type', DeviceType::CUSTOMER_MOBILE->value)->active()->first();
        $last = $device ? RefreshToken::where('user_id', $user->id)->where('device_id', $device->id)->orderByDesc('id')->first() : null;

        // A session somebody ended (not one that ran out): the install is new again. No refresh token at all is one
        // that ran out and was pruned
        if (!$device || ($last && $last->revoked_at !== null && $last->revoked_at->lessThan($last->expires_at))) {
            $link->forceFill(['revoked_at' => now()])->save();

            return null;
        }

        return $device;
    }

    public function knows(User $user, string $uuidHash): bool
    {
        return $this->deviceOf($user, $uuidHash) !== null;
    }

    /**
     * The install signed in to the account just now, on $device.
     *
     * @param  bool  $vouched  the account's holder stands behind this very sign-in: they opened the account with it, or
     *                         approved it in their Telegram (KeshbekHold). An SMS code and "mine" say nothing of the kind
     */
    public function remember(User $user, Device $device, string $uuidHash, bool $vouched = false): void
    {
        if ($uuidHash === '') {
            return;
        }

        // The unique key (user_id, device_uuid_hash) makes two sign-ins at once one row
        $link = DeviceAccountLink::firstOrCreate(
            ['user_id' => $user->id, 'device_uuid_hash' => $uuidHash],
            ['device_id' => $device->id, 'first_seen_at' => now(), 'last_seen_at' => now(), 'vouched' => $vouched],
        );
        if (!$link->wasRecentlyCreated) {
            // A link that was closed starts anew: the install is as old as this sign-in (SignInNotices), and what was
            // vouched for before is over
            $link->forceFill(['device_id' => $device->id, 'last_seen_at' => now(), 'revoked_at' => null]
                + ($link->revoked_at !== null ? ['first_seen_at' => now(), 'vouched' => $vouched] : ['vouched' => $vouched || $link->vouched]))->save();
        }
    }

    /**
     * Since when the install behind $device is known to the account without a break (null: it is not known).
     */
    public function knownSince(User $user, Device $device): ?\Illuminate\Support\Carbon
    {
        return DeviceAccountLink::where('user_id', $user->id)->where('device_id', $device->id)->whereNull('revoked_at')
            ->orderByDesc('first_seen_at')->first()?->first_seen_at;
    }

    /**
     * Since when the account has to do with the install of a session that is alive, for KeshbekHold: null when its
     * holder vouched for it. A link that was closed while the session went on (nothing ended it on purpose: that ends
     * the session too) counts from its closing, and an install without any from its devices row, so there always is a
     * moment, and nobody waits for ever.
     */
    public function onProbationSince(User $user, Device $device): ?\Illuminate\Support\Carbon
    {
        $links = DeviceAccountLink::where('user_id', $user->id)->where('device_id', $device->id)->orderByDesc('first_seen_at')->get();
        $live = $links->firstWhere('revoked_at', null);
        if ($live !== null) {
            return $live->vouched ? null : $live->first_seen_at;
        }

        return $links->max('revoked_at') ?? $device->created_at ?? now();
    }

    /**
     * Every session of the account ended.
     *
     * @param  Device|null  $keep the install that stays known (the caller's own, on a phone change)
     */
    public function forgetAll(User $user, ?Device $keep = null): void
    {
        DeviceAccountLink::where('user_id', $user->id)->whereNull('revoked_at')
            ->when($keep !== null, fn ($query) => $query->where(fn ($other) => $other->whereNull('device_id')->orWhere('device_id', '!=', $keep->id)))
            ->update(['revoked_at' => now()]);
    }

    /**
     * The session on one install ended (sign-out, the device was revoked).
     */
    public function forgetDevice(Device $device): void
    {
        DeviceAccountLink::where('device_id', $device->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /**
     * A session of the install ended by one of its refresh tokens (a copy of a spent one, a sign-out): forgotten,
     * unless another session lives on it, which has nothing to do with that token. The devices row is locked as a
     * sign-in locks it, so one that is just being opened is seen. Not inside a transaction that holds refresh tokens:
     * a sign-in takes the devices row first.
     */
    public function forgetEndedDevice(Device $device): void
    {
        DB::transaction(function () use ($device) {
            Device::whereKey($device->id)->lock('for no key update')->first();
            if (!TokenService::hasLiveSession($device)) {
                $this->forgetDevice($device);
            }
        });
    }
}
