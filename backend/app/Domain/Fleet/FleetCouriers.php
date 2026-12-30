<?php

namespace App\Domain\Fleet;

use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Models\FleetCourier;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\DB;

/**
 * The people who carry for RIZQIM: the one writer of `fleet_couriers`. A courier is an account of its own (users.role
 * `fleet_courier`, no store), also when the same person works at a store under the same phone.
 *
 * Its own statements run as the login role (TenantRls::asApp): the table is the platform's and no store's request has a right
 * on it. Each reads or writes the row of one courier the caller names and tells nothing of any store.
 */
class FleetCouriers
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * A new courier, not approved yet. $phone was proved with an SMS code just now: the caller's to have checked. The same
     * phone again answers the account it has, as it is (a repeated application is not a way out of a block).
     */
    public function register(string $name, string $phone, string $consentVersion): User
    {
        if (preg_match(StaffPhoneLoginService::PHONE_PATTERN, $phone) !== 1) {
            throw new \InvalidArgumentException('A login phone is +998 and nine digits.');
        }

        return TenantRls::asApp(fn () => DB::transaction(function () use ($name, $phone, $consentVersion) {
            self::lockPhone($phone);
            $known = User::query()->where('phone', $phone)->where('role', UserRole::FLEET_COURIER->value)->orderBy('id')->first();
            if ($known !== null) {
                return $known;
            }
            $courier = new User();
            $courier->forceFill(['name' => trim($name), 'role' => UserRole::FLEET_COURIER, 'phone' => $phone])->save();
            // After the first save: a phone that is just being set is not a proved one (User::booted)
            $courier->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
            FleetCourier::query()->create([
                'courier_id' => $courier->id,
                'state' => FleetCourierState::NEW,
                'consent_at' => now(),
                'consent_version' => $consentVersion,
            ]);
            $this->audit->record('fleet.courier_registered', $courier, [], ['state' => FleetCourierState::NEW->value], ['consent_version' => $consentVersion]);

            return $courier;
        }));
    }

    public function state(int $courierId): ?FleetCourierState
    {
        return $this->of($courierId)?->state;
    }

    public function of(int $courierId): ?FleetCourier
    {
        return TenantRls::asApp(fn () => FleetCourier::query()->where('courier_id', $courierId)->first());
    }

    /** The account a proved phone signs in to as a RIZQIM courier: null where there is none, or it may not (maySignIn()). */
    public function accountOf(string $phone): ?User
    {
        if (!Fleet::enabled()) {
            return null;
        }
        $courier = User::query()->where('phone', $phone)->whereNotNull('phone_verified_at')->where('phone_verified_via', '!=', User::PHONE_VIA_TELEGRAM)
            ->where('role', UserRole::FLEET_COURIER->value)->whereNull('blocked_at')->whereNull('erased_at')->orderBy('id')->first();

        return $courier !== null && $this->maySignIn((int) $courier->id) ? $courier : null;
    }

    /**
     * Whether RIZQIM's courier with this proved phone is blocked: for whoever has just shown that the phone is theirs, and nobody
     * else (the sign-in, after the right code).
     */
    public function isBlockedOn(string $phone): bool
    {
        $courier = Fleet::enabled() ? User::query()->where('phone', $phone)->whereNotNull('phone_verified_at')->where('phone_verified_via', '!=', User::PHONE_VIA_TELEGRAM)
            ->where('role', UserRole::FLEET_COURIER->value)->whereNull('erased_at')->orderBy('id')->first() : null;

        return $courier !== null && ($courier->blocked_at !== null || $this->state((int) $courier->id) === FleetCourierState::BLOCKED);
    }

    /** Not blocked, and RIZQIM's couriers are switched on: a new one signs in too, to read their own state. */
    public function maySignIn(int $courierId): bool
    {
        return Fleet::enabled() && in_array($this->state($courierId), [FleetCourierState::NEW, FleetCourierState::APPROVED], true);
    }

    /**
     * Whether they may take an order or go on with one, asked inside the transaction of the move and held to its end: a block
     * waits for the move, or the move sees the block. The last lock a move takes.
     */
    public function mayWork(int $courierId): bool
    {
        $approved = TenantRls::asApp(fn () => FleetCourier::query()->where('courier_id', $courierId)->where('state', FleetCourierState::APPROVED->value)->sharedLock()->first(['id'])) !== null;

        return $approved && User::query()->whereKey($courierId)->where('role', UserRole::FLEET_COURIER->value)->whereNull('blocked_at')->whereNull('erased_at')->exists();
    }

    /** New or blocked: from now on they may work (a blocked one signs in again). */
    public function approve(User $courier, ?User $by): void
    {
        $this->move($courier, FleetCourierState::APPROVED, $by, ['approved_at' => now(), 'approved_by' => $by?->id, 'blocked_at' => null, 'blocked_by' => null]);
    }

    /**
     * At once: they take nothing more after the first commit (mayWork()), every token dies, and what they have not picked up goes back
     * to its store. Whoever has food with them keeps the session until it is handed over or back at the store, for that delivery
     * alone (EnsureFleetCourier, FleetAssignment::scopeReachable); then the tokens die (FleetShifts::sweep). A phone that is not in
     * their hands any more is no case for a block alone: TokenService::revokeAllForUser ends that session too.
     */
    public function block(User $courier, ?User $by, string $reason): void
    {
        $this->move($courier, FleetCourierState::BLOCKED, $by, ['blocked_at' => now(), 'blocked_by' => $by?->id], ['reason' => mb_substr(trim($reason), 0, 500)]);
        if (Fleet::finishing((int) $courier->id)) {
            return;
        }
        // Ends the shift and lets go of the orders as well (CourierSignOut::account)
        $this->tokens->revokeAllForUser($courier);
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>  $meta
     */
    private function move(User $courier, FleetCourierState $to, ?User $by, array $with, array $meta = []): void
    {
        TenantRls::asApp(fn () => DB::transaction(function () use ($courier, $to, $by, $with, $meta) {
            $row = FleetCourier::query()->where('courier_id', $courier->id)->lockForUpdate()->firstOrFail();
            $from = $row->state;
            if ($from === $to) {
                return;
            }
            $row->update(['state' => $to] + $with);
            $this->audit->record('fleet.courier_' . $to->value, $courier, ['state' => $from->value], ['state' => $to->value], $meta, $by !== null ? ['actor' => $by] : []);
        }));
    }

    /**
     * One at a time for everything decided by the phone of a person who may have two accounts: signing up, and starting a shift
     * in either of them (Shifts\CourierShifts::start, FleetShifts::start). First lock of its transaction.
     */
    public static function lockPhone(string $phone): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['fleet_phone:' . $phone]);
    }
}
