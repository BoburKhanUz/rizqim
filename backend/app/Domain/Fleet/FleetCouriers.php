<?php

namespace App\Domain\Fleet;

use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Models\FleetCourier;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use App\Support\Tenancy\TenantRls;
use Carbon\CarbonInterface;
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

    /**
     * Added by RIZQIM's team, who took the contract on paper and vouch for the phone; not approved yet. A phone that has a courier
     * already answers that one, untouched (`added` false).
     *
     * @return array{courier: User, added: bool}
     */
    public function add(string $name, string $phone, ?int $zoneId, User $by): array
    {
        if (preg_match(StaffPhoneLoginService::PHONE_PATTERN, $phone) !== 1) {
            throw new \InvalidArgumentException('A login phone is +998 and nine digits.');
        }

        return DB::transaction(function () use ($name, $phone, $zoneId, $by) {
            self::lockPhone($phone);
            $known = User::query()->where('phone', $phone)->where('role', UserRole::FLEET_COURIER->value)->orderBy('id')->first();
            if ($known !== null) {
                return ['courier' => $known, 'added' => false];
            }
            $courier = new User();
            $courier->forceFill(['name' => trim($name), 'role' => UserRole::FLEET_COURIER, 'phone' => $phone])->save();
            // As in register(): after the first save
            $courier->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
            FleetCourier::query()->create(['courier_id' => $courier->id, 'state' => FleetCourierState::NEW, 'zone_id' => $zoneId]);
            $this->audit->record('fleet.courier_registered', $courier, [], ['state' => FleetCourierState::NEW->value, 'zone_id' => $zoneId], ['by' => 'admin'], ['actor' => $by]);

            return ['courier' => $courier, 'added' => true];
        });
    }

    /**
     * The name and the phone put right; $phone null: as it is. Another phone is vouched for by whoever wrote it, frees the one before
     * for somebody else, and ends every session: they sign in with the new one. But for a blocked courier with food, who could not
     * sign in again: that session ends with the food, as in block(). `saved` false: another courier has the phone (`courier`).
     *
     * @return array{courier: User, saved: bool}
     */
    public function correct(User $courier, string $name, ?string $phone, User $by): array
    {
        if ($phone !== null && preg_match(StaffPhoneLoginService::PHONE_PATTERN, $phone) !== 1) {
            throw new \InvalidArgumentException('A login phone is +998 and nine digits.');
        }

        $moved = DB::transaction(function () use ($courier, $name, $phone, $by): User|bool {
            if ($phone !== null) {
                self::lockPhone($phone);
                $known = User::query()->where('phone', $phone)->where('role', UserRole::FLEET_COURIER->value)->whereKeyNot($courier->id)->orderBy('id')->first();
                if ($known !== null) {
                    return $known;
                }
            }
            $row = User::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();
            $before = ['name' => $row->name, 'phone' => $row->phone];
            $after = ['name' => trim($name), 'phone' => $phone ?? $row->phone];
            if ($before === $after) {
                return false;
            }
            $row->forceFill($after)->save();
            $moved = $before['phone'] !== $after['phone'];
            if ($moved) {
                // As in register(): after the save that sets it
                $row->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
            }
            $this->audit->record('fleet.courier_saved', $courier, $before, $after, [], ['actor' => $by]);

            return $moved;
        });
        if ($moved instanceof User) {
            return ['courier' => $moved, 'saved' => false];
        }
        if ($moved && !($this->state((int) $courier->id) === FleetCourierState::BLOCKED && Fleet::mayFinish((int) $courier->id))) {
            $this->tokens->revokeAllForUser($courier);
        }

        return ['courier' => $courier, 'saved' => true];
    }

    /** Where they work from now on; null: nowhere, and nothing is offered to them. What they carry already they bring. */
    public function setZone(User $courier, ?int $zoneId, User $by): void
    {
        DB::transaction(function () use ($courier, $zoneId, $by) {
            $row = FleetCourier::query()->where('courier_id', $courier->id)->lockForUpdate()->firstOrFail();
            if ($row->zone_id === $zoneId) {
                return;
            }
            $from = $row->zone_id;
            $row->update(['zone_id' => $zoneId]);
            $this->audit->record('fleet.courier_zone', $courier, ['zone_id' => $from], ['zone_id' => $zoneId], [], ['actor' => $by]);
        });
    }

    /** What was written when they were blocked last. */
    public function blockReason(int $courierId): ?string
    {
        $reason = AuditLog::query()->where('action', 'fleet.courier_blocked')->where('model_type', (new User())->getMorphClass())->where('model_id', $courierId)->latest('id')->first()?->payload_json['reason'] ?? null;

        return is_string($reason) ? $reason : null;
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

    /**
     * New or blocked: from now on they may work (a blocked one signs in again). A session that a block left for the food (block()) goes
     * on, unless the phone was changed meanwhile (correct()): it is of the phone before.
     */
    public function approve(User $courier, ?User $by): void
    {
        $blockedAt = $this->move($courier, FleetCourierState::APPROVED, $by, ['approved_at' => now(), 'approved_by' => $by?->id, 'blocked_at' => null, 'blocked_by' => null]);
        // Nobody blocked signs in: a phone verified since then is one that correct() wrote
        if ($blockedAt !== null && User::query()->whereKey($courier->id)->where('phone_verified_at', '>=', $blockedAt)->exists()) {
            $this->tokens->revokeAllForUser($courier);
        }
    }

    /**
     * At once: they take nothing more after the first commit (mayWork()), every token dies, and what they have not picked up goes back
     * to its store. Whoever has food with them keeps the session until it is handed over or back at the store, for that delivery
     * alone (EnsureFleetCourier, FleetAssignment::scopeReachable); then the tokens die (FleetShifts::sweep). So does, for an hour,
     * whoever had accepted an order until a moment ago: their "Oldim" may not have reached us (Fleet::mayFinish). A phone that is not
     * in their hands any more is no case for a block alone: TokenService::revokeAllForUser ends that session too.
     */
    public function block(User $courier, ?User $by, string $reason): void
    {
        $this->move($courier, FleetCourierState::BLOCKED, $by, ['blocked_at' => now(), 'blocked_by' => $by?->id], ['reason' => mb_substr(trim($reason), 0, 500)]);
        $courierId = (int) $courier->id;
        rescue(fn () => app(FleetAssignments::class)->letGo($courierId));
        if (Fleet::mayFinish($courierId)) {
            return;
        }
        // Ends the shift and lets go of the orders as well (CourierSignOut::account)
        $this->tokens->revokeAllForUser($courier);
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>  $meta
     * @return CarbonInterface|null since when they had been blocked
     */
    private function move(User $courier, FleetCourierState $to, ?User $by, array $with, array $meta = []): ?CarbonInterface
    {
        return TenantRls::asApp(fn () => DB::transaction(function () use ($courier, $to, $by, $with, $meta) {
            $row = FleetCourier::query()->where('courier_id', $courier->id)->lockForUpdate()->firstOrFail();
            $from = $row->state;
            if ($from === $to) {
                return null;
            }
            $blockedAt = $row->blocked_at;
            $row->update(['state' => $to] + $with);
            $this->audit->record('fleet.courier_' . $to->value, $courier, ['state' => $from->value], ['state' => $to->value], $meta, $by !== null ? ['actor' => $by] : []);

            return $blockedAt;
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
