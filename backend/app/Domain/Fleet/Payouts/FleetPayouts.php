<?php

namespace App\Domain\Fleet\Payouts;

use App\Domain\Fleet\Enums\FleetPayoutState;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Fleet\Models\FleetPayout;
use App\Domain\Fleet\Models\FleetPayoutEntry;
use App\Domain\Fleet\Models\FleetPayoutList;
use App\Domain\Fleet\Models\FleetTariff;
use App\Models\User;
use App\Services\Finance\Payouts\PayoutException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Paying RIZQIM's couriers, once a week (docs/BILLING.md): the one writer of the payout tables. One person makes the list of the
 * week before from what `fleet_entries` say and no payout has yet, late earnings of older weeks as well; another approves or
 * rejects it whole; then each courier is marked as paid with the way and the number of the transfer. The money itself is sent by
 * hand in the bank: nothing here moves any.
 *
 * An earning is in one payout, for ever (a unique index); a rejected list lets go of its own. Who is owed nothing, or less than
 * nothing, is on no list: their rows wait for the next one.
 *
 * The admin API's: never called from a store's request, so there is no TenantRls::asApp here.
 */
final class FleetPayouts
{
    /** To the courier's card, or to a bank account. Never cash */
    public const WAYS = ['card', 'bank'];

    /** Whether there is anything to pay, or was: with RIZQIM's couriers switched off what they earned is still paid. */
    public static function reachable(): bool
    {
        return Fleet::enabled() || FleetEntry::query()->toBase()->exists();
    }

    /**
     * What a list made now would hold. `made`: the week has its list already.
     *
     * @return array{period_from: string, period_to: string, couriers: int, amount: string, made: bool}
     */
    public function next(): array
    {
        [$from, $to, $until] = self::week();
        $sums = $this->free($until)->toBase()->groupBy('courier_id')->havingRaw('SUM(amount) > 0')->selectRaw('SUM(amount) AS amount')->pluck('amount');

        return [
            'period_from' => $from,
            'period_to' => $to,
            'couriers' => $sums->count(),
            'amount' => Money::sum(...$sums)->toString(),
            'made' => $this->ofWeek($from) !== null,
        ];
    }

    /**
     * The list of the week before (Monday to Sunday in Tashkent).
     *
     * @throws PayoutException 409 list_exists, 422 nothing_to_pay
     */
    public function make(User $by): FleetPayoutList
    {
        return DB::transaction(function () use ($by) {
            // One at a time: two lists at once would share the same free rows
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['fleet_payout_list']);
            [$from, $to, $until] = self::week();
            $made = $this->ofWeek($from);
            if ($made !== null) {
                throw new PayoutException("Bu hafta uchun ro'yxat tuzilgan.", 'list_exists', 409, ['list_id' => (int) $made->id]);
            }
            $couriers = $this->free($until)->orderBy('id')->get(['id', 'courier_id', 'type', 'amount'])->groupBy('courier_id')
                ->filter(fn ($entries) => Money::sum(...$entries->pluck('amount'))->isPositive());
            if ($couriers->isEmpty()) {
                throw new PayoutException("To'lanadigan pul yo'q.", 'nothing_to_pay', 422);
            }

            $list = FleetPayoutList::query()->create(['period_from' => $from, 'period_to' => $to, 'state' => FleetPayoutState::PENDING, 'created_by' => $by->id]);
            foreach ($couriers as $courierId => $entries) {
                $payout = FleetPayout::query()->create([
                    'list_id' => $list->id,
                    'courier_id' => $courierId,
                    // The sum of the very rows that are linked
                    'amount' => Money::sum(...$entries->pluck('amount'))->toString(),
                    'deliveries' => $entries->where('type', FleetEntry::DELIVERY)->count(),
                    'failed_trips' => $entries->where('type', FleetEntry::FAILED_TRIP)->count(),
                ]);
                foreach (array_chunk($entries->modelKeys(), 1000) as $ids) {
                    FleetPayoutEntry::query()->insert(array_map(fn (int $id) => ['payout_id' => $payout->id, 'entry_id' => $id], $ids));
                }
            }

            return $list;
        });
    }

    /**
     * @return array{list: FleetPayoutList, replayed: bool}
     *
     * @throws PayoutException 403 four_eyes, 409 list_decided
     */
    public function approve(int $listId, User $by): array
    {
        return DB::transaction(function () use ($listId, $by) {
            $list = $this->locked($listId);
            if ($list->state === FleetPayoutState::APPROVED && $list->decided_by === (int) $by->id) {
                return ['list' => $list, 'replayed' => true];
            }
            $this->assertPending($list);
            if ($list->created_by === (int) $by->id) {
                throw new PayoutException("Ro'yxatni tuzgan odam uni o'zi tasdiqlay olmaydi: boshqa xodim tasdiqlasin.", 'four_eyes', 403);
            }
            $list->update(['state' => FleetPayoutState::APPROVED, 'decided_by' => $by->id, 'decided_at' => now()]);

            return ['list' => $list, 'replayed' => false];
        });
    }

    /**
     * Whoever made it may take it back as well.
     *
     * @return array{list: FleetPayoutList, replayed: bool}
     *
     * @throws PayoutException 409 list_decided
     */
    public function reject(int $listId, User $by, string $reason): array
    {
        return DB::transaction(function () use ($listId, $by, $reason) {
            $list = $this->locked($listId);
            if ($list->state === FleetPayoutState::REJECTED && $list->decided_by === (int) $by->id) {
                return ['list' => $list, 'replayed' => true];
            }
            $this->assertPending($list);
            $list->update(['state' => FleetPayoutState::REJECTED, 'decided_by' => $by->id, 'decided_at' => now(), 'reject_reason' => trim($reason)]);
            FleetPayoutEntry::query()->whereNull('released_at')->whereIn('payout_id', FleetPayout::query()->where('list_id', $list->id)->select('id'))->update(['released_at' => now()]);

            return ['list' => $list, 'replayed' => false];
        });
    }

    /**
     * The transfer was made in the bank. The same number again from the same person is the same mark; anything else after it is
     * refused: what is marked stays.
     *
     * @return array{payout: FleetPayout, list: FleetPayoutList, replayed: bool}
     *
     * @throws PayoutException 404 not_found, 409 not_approved, 409 already_paid
     */
    public function pay(int $listId, int $courierId, User $by, string $way, string $ref): array
    {
        return DB::transaction(function () use ($listId, $courierId, $by, $way, $ref) {
            $list = $this->locked($listId);
            $payout = FleetPayout::query()->where('list_id', $list->id)->where('courier_id', $courierId)->lockForUpdate()->first()
                ?? throw new PayoutException("Bu kuryer ro'yxatda yo'q.", 'not_found', 404);
            if ($list->state !== FleetPayoutState::APPROVED) {
                throw new PayoutException("Ro'yxat hali tasdiqlanmagan.", 'not_approved', 409);
            }
            if ($payout->paid_at !== null) {
                if ($payout->paid_by === (int) $by->id && $payout->paid_way === $way && $payout->paid_ref === $ref) {
                    return ['payout' => $payout, 'list' => $list, 'replayed' => true];
                }
                throw new PayoutException("Bu kuryerga to'langan deb belgilangan ({$payout->paid_ref}).", 'already_paid', 409);
            }
            $payout->update(['paid_at' => now(), 'paid_by' => $by->id, 'paid_way' => $way, 'paid_ref' => $ref]);

            return ['payout' => $payout, 'list' => $list, 'replayed' => false];
        });
    }

    /**
     * What is owed to each: everything earned that no transfer has covered yet, also what a list holds already.
     *
     * @param  list<int>  $courierIds
     * @return array<int, Money>
     */
    public function owed(array $courierIds): array
    {
        return FleetEntry::query()->toBase()->whereIn('courier_id', $courierIds)->whereRaw('NOT (' . self::PAID . ')')->groupBy('courier_id')
            ->selectRaw('courier_id, SUM(amount) AS amount')->pluck('amount', 'courier_id')->map(fn ($amount) => Money::of((string) $amount))->all();
    }

    /** Whether a row of `fleet_entries` was paid out, as SQL */
    public const PAID = 'EXISTS (SELECT 1 FROM fleet_payout_entries l JOIN fleet_payouts p ON p.id = l.payout_id WHERE l.entry_id = fleet_entries.id AND l.released_at IS NULL AND p.paid_at IS NOT NULL)';

    /** @return array{0: string, 1: string, 2: Carbon} Monday, Sunday, and the first moment after them */
    private static function week(): array
    {
        $monday = now(FleetTariff::TIMEZONE)->startOfWeek(Carbon::MONDAY);

        return [$monday->copy()->subWeek()->toDateString(), $monday->copy()->subDay()->toDateString(), $monday->copy()->utc()];
    }

    /** @return Builder<FleetEntry> earned before $until and in no payout */
    private function free(Carbon $until): Builder
    {
        return FleetEntry::query()->where('created_at', '<', $until)
            ->whereNotExists(FleetPayoutEntry::query()->selectRaw('1')->whereColumn('fleet_payout_entries.entry_id', 'fleet_entries.id')->whereNull('released_at'));
    }

    private function ofWeek(string $monday): ?FleetPayoutList
    {
        return FleetPayoutList::query()->where('period_from', $monday)->where('state', '!=', FleetPayoutState::REJECTED->value)->first();
    }

    private function locked(int $listId): FleetPayoutList
    {
        return FleetPayoutList::query()->whereKey($listId)->lockForUpdate()->first() ?? throw new PayoutException("Ro'yxat topilmadi.", 'not_found', 404);
    }

    private function assertPending(FleetPayoutList $list): void
    {
        if ($list->state !== FleetPayoutState::PENDING) {
            throw new PayoutException("Ro'yxat bo'yicha qaror qilingan: " . mb_strtolower($list->state->label()) . '.', 'list_decided', 409);
        }
    }
}
