<?php

namespace Tests\Feature\Courier\Till;

use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Models\CashMovement;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\Cash\CashFixtures;
use Tests\Feature\PosBilling\PosBillingFixtures;

/**
 * Phase 7, K2-S3T: one store with couriers on their phones (CashFixtures) and a till with a cashier and an open shift
 * (PosBillingFixtures).
 */
trait TillFixtures
{
    use CashFixtures, PosBillingFixtures {
        CashFixtures::setUpLifecycleStore as private makeLifecycleStore;
    }

    protected PosShift $shift;

    /** Both fixtures begin with it: one store */
    protected function setUpLifecycleStore(): void
    {
        if (!isset($this->store)) {
            $this->makeLifecycleStore();
        }
    }

    protected function setUpTill(string $limit = '0', string $openingCash = '100000'): void
    {
        $this->setUpCash($limit);
        $this->setUpPosBilling();
        $this->shift = $this->openShift($openingCash);
    }

    protected function tillReceive(User $courier, string $amount, array $more = [], ?string $key = null, ?string $token = null): TestResponse
    {
        return $this->pos('POST', "/courier-cash/{$courier->id}/receive", $more + ['counted_amount' => $amount, 'shift_uuid' => $this->shift->uuid], $token, $key);
    }

    protected function tillPayout(User $courier, string $amount, array $more = [], ?string $key = null, ?string $token = null): TestResponse
    {
        return $this->pos('POST', "/courier-cash/{$courier->id}/payout", $more + ['amount' => $amount, 'shift_uuid' => $this->shift->uuid], $token, $key);
    }

    /** A delivered cash order of 50 000 on $phone's courier's account. */
    protected function delivered(?array $phone = null): Delivery
    {
        $phone ??= $this->phone;
        $delivery = $this->away($phone);
        $this->applied($phone, 'delivered', $delivery);

        return $delivery->refresh();
    }

    /** What the X report expects in the drawer. */
    protected function expected(?PosShift $shift = null): string
    {
        return (string) $this->pos('GET', '/shifts/' . ($shift ?? $this->shift)->uuid . '/x-report')->assertOk()->json('data.report.cash.expected');
    }

    /** I-2 at the till: a hand-over with the source `till` is one movement of its shift, of its sum and way, and the other way round. */
    protected function paired(): void
    {
        $this->proven();
        $broken = DB::table('courier_cash_handovers as h')->leftJoin('cash_movements as m', 'm.id', '=', 'h.cash_movement_id')->where('h.store_id', $this->store->id)->where('h.source', 'till')
            ->whereRaw("(m.id IS NULL OR m.category IS DISTINCT FROM 'courier' OR m.shift_id <> h.shift_id OR m.store_id <> h.store_id OR m.branch_id <> h.branch_id OR m.amount <> h.counted_amount"
                . " OR m.employee_id <> h.courier_id OR m.user_id <> h.received_by OR m.type <> CASE h.direction WHEN 'in' THEN 'cash_in' ELSE 'cash_out' END)")->count();
        $this->assertSame(0, $broken, 'a hand-over without its movement');
        $this->assertSame(CourierCashHandover::query()->where('store_id', $this->store->id)->where('source', 'till')->count(),
            CashMovement::query()->where('store_id', $this->store->id)->where('category', 'courier')->count(), 'a movement without its hand-over');
    }

    protected function movements(): int
    {
        return CashMovement::query()->where('store_id', $this->store->id)->where('category', 'courier')->count();
    }

    protected static function plus(string $one, string $other): string
    {
        return Money::of($one)->plus($other)->toString();
    }
}
