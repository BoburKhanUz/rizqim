<?php

namespace App\Services\Auth;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which number the SMS code that opened a phone's session was sent to (docs/PHASE8_PLAN.md 5.3): devices.sms_proof, for
 * the whole life of the session. Refresh tokens are pruned a month after they were issued and the audit log is archived
 * after a few, so neither can answer it later.
 *
 * Kept is a keyed hash of the session (its refresh token family) and the number, not the number: it can only be asked
 * "was it this one?". The next session on the phone has another family, so an old proof ends by itself, whatever opens
 * the next one: only a sign-in by the code writes a new proof, and a renewal keeps the family.
 *
 * And, for the account (users.phone_sms_proof), that such a code opened it at least once, on any device: a number that
 * somebody else wrote there (User::PHONE_VIA_VOUCHED) says nothing about its holder until then. phone_verified_via stays
 * what it was: it decides who may change the number, not who knows of the account. It ends with the number and with the
 * job (User::booted, User::retireFromStore): the same number written there again, or the same person hired again, needs a
 * sign-in of its own. devices.sms_proof needs no such end: a login phone that changes and a job that is over end the
 * sessions, and one opened before the number was verified there does not count (LinkedPhones).
 */
class SmsSessionProof
{
    /**
     * $user just signed in with a code sent to $number: on $device, when the session is an app's or a panel's. Called in
     * the transaction that opens the session (DeviceService::signIn): the two are there together or not at all.
     */
    public function record(User $user, ?Device $device, string $number): void
    {
        $this->recordOnAccount($user, $number);
        // The session's own is asked by the partner app's alarm only
        if ($device === null || $device->type !== DeviceType::PARTNER_MOBILE) {
            return;
        }
        $family = $this->sessions(new Collection([$device]))[(int) $device->id] ?? null;
        if ($family !== null && (int) $device->user_id === (int) $user->id) {
            $device->forceFill(['sms_proof' => self::of($family, $number), 'sms_proof_at' => now()])->save();
        }
    }

    /**
     * The account's half of record(), which a sign-in does first of all (DeviceService::signIn, $first): whoever retires
     * or erases the person locks their users row and then ends their sessions, so the row comes before the device and its
     * tokens here too, or the two could wait for each other. FOR KEY SHARE is what the session's own foreign key takes a
     * moment later at every sign-in and holds up nobody but them; the row is written the first time only.
     */
    public function recordOnAccount(User $user, string $number): void
    {
        $proof = self::ofAccount($user, $number);
        // Asked of the row, not of the model: the sign-in may be on its second try, its first one rolled back
        $row = User::query()->whereKey($user->id)->lock('for key share')->first(['id', 'phone_sms_proof']);
        if ($row === null || $row->phone_sms_proof === $proof) {
            return;
        }
        // Unless the number or the job was taken from the account since the code was typed
        User::query()->whereKey($user->id)->where('phone', $number)->whereNotNull('phone_verified_at')->whereNotNull('store_id')
            ->update(['phone_sms_proof' => $proof]);
    }

    /**
     * The session each of these phones has now, of the account it is signed in to: one query for all of them.
     *
     * @param  Collection<int, Device>  $devices
     * @return array<int, string> device id => refresh token family; none for a phone without a live session
     */
    public function sessions(Collection $devices): array
    {
        $holder = $devices->mapWithKeys(fn (Device $device) => [(int) $device->id => (int) $device->user_id])->all();
        $families = [];
        $live = RefreshToken::query()->whereIn('user_id', array_values(array_unique($holder)))->whereIn('device_id', array_keys($holder))
            ->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '>', now())
            ->orderBy('id')->get(['id', 'user_id', 'device_id', 'family_id']);
        foreach ($live as $token) {
            if ($holder[(int) $token->device_id] === (int) $token->user_id) {
                $families[(int) $token->device_id] = (string) $token->family_id;
            }
        }

        return $families;
    }

    /** Whether the session $family, the one $device has now, was opened with a code sent to $number. */
    public function holds(Device $device, string $family, string $number): bool
    {
        return $device->sms_proof !== null && hash_equals($device->sms_proof, self::of($family, $number));
    }

    /** Whether the holder of $user's present number proved it on this very account, or signed in to it with the code. */
    public function holderKnows(User $user): bool
    {
        $number = StaffPhoneLoginService::loginPhone($user);

        return $number !== null && ($user->phone_verified_via === User::PHONE_VIA_SMS
            || ($user->phone_sms_proof !== null && hash_equals($user->phone_sms_proof, self::ofAccount($user, $number))));
    }

    private static function ofAccount(User $user, string $number): string
    {
        return hash_hmac('sha256', "sms-account|{$user->id}|{$number}", (string) config('app.key'));
    }

    private static function of(string $family, string $number): string
    {
        return hash_hmac('sha256', "sms-session|{$family}|{$number}", (string) config('app.key'));
    }
}
