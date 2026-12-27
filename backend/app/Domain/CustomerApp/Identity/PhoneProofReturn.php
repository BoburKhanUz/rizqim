<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Push\PushContent;
use App\Services\Push\PushSender;
use Illuminate\Support\Facades\Log;

/**
 * Phase 9, C0-S1 (plan 3.1, H9): "not mine" and "I cannot reach Telegram" take a phone's proof from an account for
 * one SMS code, with no session. That must not be final: an SMS code can be intercepted once, and the account's
 * holder has no say in it. So it is recorded (phone_proof_handovers), and for customer_app.proof_return_days (30)
 * the account that lost the proof takes it back by proving the phone by SMS from a session of its own (the Mini
 * App for a Telegram account, the app session it still has for one without), whatever the new account holds by then.
 *
 * Nothing is merged and nothing is taken from the new account: it keeps its data, its session and its own proof, and
 * is told. From then on both hold the phone's proof, so a sign-in with that phone offers both by the month they
 * were opened (H2e): whoever really has the number now gets to the account that is theirs, and the older one still
 * asks its own Telegram first. Only the account that lost the proof can do this, only for the phone it still
 * carries, and it gains nothing but its own proof back.
 */
class PhoneProofReturn
{
    public function __construct(
        protected AuditLogger $audit,
        protected PushSender $push,
    ) {}

    public static function days(): int
    {
        return max(1, (int) config('customer_app.proof_return_days', 30));
    }

    /** The window of the limit on new accounts (and the least time a record is kept). */
    public const WINDOW_DAYS = 30;

    /**
     * How many new accounts "not mine" and "I cannot reach Telegram" may open for one previous account in 30 days.
     */
    public static function limit(): int
    {
        return max(1, (int) config('customer_app.new_account.per_30_days', 3));
    }

    /**
     * The handovers of the last 30 days that began with one account: $previous may itself be a taker (X lost the
     * proof to N1, N1 to N2: one chain, counted for X), so the walk goes up to the first account and down again.
     *
     * @return \Illuminate\Support\Collection<int, PhoneProofHandover>
     */
    public function chain(User $previous): \Illuminate\Support\Collection
    {
        $since = now()->subDays(self::WINDOW_DAYS);
        $root = (int) $previous->id;
        $seen = [$root];
        for ($step = 0; $step < 20; $step++) {
            $up = PhoneProofHandover::where('taken_by_user_id', $root)->where('created_at', '>=', $since)->orderByDesc('id')->value('user_id');
            if ($up === null || in_array((int) $up, $seen, true)) {
                break;
            }
            $root = (int) $up;
            $seen[] = $root;
        }

        $members = [$root];
        $found = collect();
        for ($step = 0; $step < 20; $step++) {
            $found = PhoneProofHandover::whereIn('user_id', $members)->where('created_at', '>=', $since)->orderBy('id')->limit(100)->get();
            $next = array_values(array_unique([...$members, ...$found->map(fn (PhoneProofHandover $row) => (int) $row->taken_by_user_id)->all()]));
            if (count($next) === count($members)) {
                break;
            }
            $members = $next;
        }

        return $found;
    }

    /**
     * Refuses one more new account for the chain of $previous past the limit. Not for good: the oldest handover
     * leaves the window, the message says in how many days, "this is my account" stays an answer, and an account
     * without Telegram whose proof is older than 180 days is no candidate at all (H5), so no question is asked.
     *
     * @param  \Illuminate\Support\Collection<int, PhoneProofHandover>  $chain
     *
     * @throws IdentityRefusal 429 new_account_limit
     */
    public function guardLimit(\Illuminate\Support\Collection $chain): void
    {
        if ($chain->count() < self::limit()) {
            return;
        }

        $oldest = $chain->sortByDesc('id')->take(self::limit())->last();
        $wait = max(1, (int) ceil(now()->diffInSeconds($oldest->created_at->copy()->addDays(self::WINDOW_DAYS), false)));
        $days = IdentityRefusal::days($wait);

        throw new IdentityRefusal('new_account_limit', 429, "Bu raqam uchun yaqinda bir necha marta yangi hisob ochilgan. {$days} kundan keyin qayta urinib ko'ring"
            . " yoki qo'llab-quvvatlash xizmatiga murojaat qiling.", $wait);
    }

    /**
     * $previous lost the proof of its phone to the new account $taker.
     */
    public function record(User $previous, User $taker): void
    {
        PhoneProofHandover::create(['user_id' => $previous->id, 'taken_by_user_id' => $taker->id, 'created_at' => now()]);
    }

    /**
     * Whether $user may take the proof of $phone back now; when so, the record is closed and the account that took
     * it is told. The caller then writes the proof ($user proved $phone by SMS in its own session just before).
     * Call it inside the phone's lock.
     */
    public function claim(User $user, string $phone): bool
    {
        if ($user->phone !== $phone) {
            return false;
        }

        $handover = PhoneProofHandover::where('user_id', $user->id)->whereNull('returned_at')
            ->where('created_at', '>=', now()->subDays(self::days()))->orderByDesc('id')->lockForUpdate()->first();
        $taker = $handover ? User::find($handover->taken_by_user_id) : null;
        if (!$handover || !$taker || $taker->phone !== $phone) {
            return false;
        }

        $handover->forceFill(['returned_at' => now()])->save();
        $this->audit->record('account.phone_proof_returned', $user, [], [], [
            'from_user_id' => $taker->id,
            'via' => 'phone_verification',
        ], ['actor' => $user, 'store_id' => null, 'branch_id' => null]);
        $this->tell($taker);

        return true;
    }

    public function prune(): int
    {
        return PhoneProofHandover::where('created_at', '<', now()->subDays(max(self::days(), self::WINDOW_DAYS)))->delete();
    }

    /**
     * The new account's installs hear that the phone is shared with the account that had it before.
     */
    private function tell(User $taker): void
    {
        if (!$this->push->isConfigured()) {
            return;
        }

        $installs = Device::where('user_id', $taker->id)->where('type', DeviceType::CUSTOMER_MOBILE->value)->active()
            ->whereNotNull('push_token')->limit(20)->get();
        $content = new PushContent('Raqamingiz haqida', "Bu raqamni oldingi hisob egasi ham qayta tasdiqladi. Hisobingiz va ma'lumotlaringiz joyida.", [
            'type' => 'phone_proof_shared',
        ]);

        \Illuminate\Support\defer(function () use ($installs, $content): void {
            foreach ($installs as $install) {
                try {
                    $this->push->send($install, $content);
                } catch (\Throwable $e) {
                    Log::warning('A phone-proof push could not be sent: ' . $e::class);
                }
            }
        })->always();
    }
}
