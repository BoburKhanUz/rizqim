<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\Feature\Courier\DispatchRequests;

/**
 * Phase 7, K2-S3: a store that keeps its couriers' cash, two couriers on their phones with open shifts, and the three
 * equalities that hold whatever happened (proven()).
 */
trait CashFixtures
{
    use CourierAppFixtures;
    use DispatchRequests;

    protected User $second;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    protected array $phone;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    protected array $theirs;

    protected function setUpCash(string $limit = '0', array $settings = []): void
    {
        $this->setUpCourierApp($settings + ['cash_limit' => $limit]);
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phone = $this->phone($this->courier);
        $this->theirs = $this->phone($this->second);
        $this->startShift($this->phone)->assertOk();
        $this->startShift($this->theirs)->assertOk();
    }

    /** A cash order of 50 000 (or $more) accepted by $phone's courier. */
    protected function accepted(?array $phone = null, array $more = []): Delivery
    {
        $phone ??= $this->phone;

        return $this->bring($phone, $this->assigned($phone['user'], $more + ['payment_method' => 'cash', 'total_price' => 50000]), 'accepted');
    }

    /** The same, on its way: the courier paid in first where the limit asks for it. */
    protected function away(?array $phone = null, array $more = []): Delivery
    {
        $phone ??= $this->phone;
        $delivery = $this->accepted($phone, $more);
        $due = (string) $this->api($phone, 'GET', "deliveries/{$delivery->uuid}")->json('data.payment.due_at_pickup');
        if ($due !== '0.00') {
            $this->receive($phone['user'], $due)->assertOk();
        }
        $this->applied($phone, 'picked_up', $delivery);

        return $delivery->refresh();
    }

    /** An op that must be applied. */
    protected function applied(array $phone, string $type, Delivery $delivery, array $payload = [], bool $offline = false): void
    {
        $this->travel(2)->seconds();
        $result = $this->act($phone, $type, $delivery, $payload, null, $offline);
        $this->assertSame('applied', $result['status'], $type . ': ' . json_encode($result));
    }

    protected function cash(string $path, array $body, ?User $staff = null, ?string $key = null): TestResponse
    {
        return $this->dispatch($staff ?? $this->manager, 'POST', "cash/{$path}", $body, $key !== null ? ['Idempotency-Key' => $key] : []);
    }

    protected function receive(User $courier, string $amount, ?string $key = null, ?User $staff = null): TestResponse
    {
        return $this->cash("{$courier->id}/receive", ['counted_amount' => $amount], $staff, $key);
    }

    protected function payout(User $courier, string $amount, ?string $key = null, ?User $staff = null): TestResponse
    {
        return $this->cash("{$courier->id}/payout", ['amount' => $amount], $staff, $key);
    }

    protected function balance(?User $courier = null): string
    {
        return (string) (CourierCashAccount::query()->where('store_id', $this->store->id)->where('courier_id', ($courier ?? $this->courier)->id)->value('balance') ?? '0.00');
    }

    protected function held(?User $courier = null): string
    {
        return Money::of((string) (Delivery::query()->where('cash_held_by', ($courier ?? $this->courier)->id)->sum('cash_held_amount')))->toString();
    }

    /** @return list<string> "type:amount" of the courier's lines, the oldest first */
    protected function lines(?User $courier = null): array
    {
        return CourierCashEntry::query()->where('courier_id', ($courier ?? $this->courier)->id)->orderBy('id')->get()
            ->map(fn (CourierCashEntry $entry) => "{$entry->type->value}:{$entry->amount}")->all();
    }

    /** I-1 and I-2: every account is the sum of its lines, numbered without a gap; every hand-over is one line of the same sum. */
    protected function proven(): void
    {
        foreach (CourierCashAccount::query()->where('store_id', $this->store->id)->get() as $account) {
            $lines = CourierCashEntry::query()->where('store_id', $account->store_id)->where('courier_id', $account->courier_id)->orderBy('seq')->get();
            $this->assertSame((string) $account->balance, Money::sum(...$lines->pluck('amount')->all())->toString(), 'the balance is the sum of the lines');
            $this->assertSame($lines->isEmpty() ? [] : range(1, $account->entries_count), $lines->pluck('seq')->all(), 'numbered without a gap');
            $this->assertSame((string) $account->balance, (string) ($lines->last()?->balance_after ?? '0.00'));
            $before = '0.00';
            foreach ($lines as $line) {
                $this->assertSame([$before, Money::of($line->balance_before)->plus($line->amount)->toString()], [(string) $line->balance_before, (string) $line->balance_after]);
                $before = (string) $line->balance_after;
            }
        }
        $broken = DB::table('courier_cash_handovers as h')->leftJoin('courier_cash_entries as e', 'e.handover_id', '=', 'h.id')->where('h.store_id', $this->store->id)
            ->whereRaw("(e.id IS NULL OR e.courier_id <> h.courier_id OR e.balance_before <> h.balance_before OR e.amount <> CASE h.direction WHEN 'in' THEN -h.counted_amount ELSE h.counted_amount END)")->count();
        $this->assertSame(0, $broken, 'a hand-over without its line');
        $this->assertSame(DB::table('courier_cash_handovers')->where('store_id', $this->store->id)->count(),
            DB::table('courier_cash_entries')->where('store_id', $this->store->id)->whereIn('type', ['handover', 'payout'])->count());
        // One charge per delivery, for the whole cash of the order
        $this->assertSame(0, DB::table('courier_cash_entries as e')->join('deliveries as d', 'd.id', '=', 'e.delivery_id')->where('e.store_id', $this->store->id)
            ->where('e.type', 'collected')->whereColumn('e.amount', '!=', 'd.cash_to_collect')->count());
    }
}
