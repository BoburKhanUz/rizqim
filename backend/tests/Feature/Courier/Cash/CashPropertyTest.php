<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\CashLines;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\RetryCourierCashBookings;
use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 7, K2-S3 (docs/PHASE7_K2_PLAN.md 3: I-1, I-2): 600 actions chosen at random by four processes at once, on the same three
 * couriers; whatever each came to, the books add up. A failure names its seed: RIZQIM_CASH_SEED repeats the choices.
 * Some orders go the long way: failed at the door, the food lost, cooked again, given to another courier (or the same one) and
 * delivered. What was lost is owed by whoever had it, and the customer's cash by whoever delivered. Which food really is where, step by step: CashOracleTest.
 */
class CashPropertyTest extends TestCase
{
    use CashRaces;

    private const WORKERS = 4;

    private const ACTIONS = 150;

    /** @var array<int, array{device: \App\Models\Device, token: string, user: User}> by courier id */
    private array $phones = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces('120000');
        // As many orders at once as a store may allow
        $this->settings(['max_active' => 10]);
    }

    public function test_the_books_add_up_whatever_happens(): void
    {
        $seed = (int) (getenv('RIZQIM_CASH_SEED') ?: random_int(1, 1_000_000));
        $third = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phones = [$this->courier->id => $this->phone, $this->second->id => $this->theirs, $third->id => $this->phone($third)];
        $this->startShift($this->phones[$third->id])->assertOk();
        $couriers = [$this->courier, $this->second, $third];
        // Whatever the dice say, one order has gone the long way
        $long = $this->away();
        $this->assertSame('200', $this->failed($long));
        $this->dispatch($this->manager, 'POST', "deliveries/{$long->uuid}/returned", ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"])->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$long->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->assertSame('applied', $this->takeOver($long->refresh()));
        $this->setStatus($long->order, $this->owner, 'delivered')->assertOk();
        // And one is with two people at once: lost by the first, cooked again for the second, given back to the first and delivered. The
        // customer got the food that was "lost", the second courier still has theirs
        $two = $this->away();
        $this->assertSame('200', $this->failed($two));
        $this->dispatch($this->manager, 'POST', "deliveries/{$two->uuid}/returned", ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"])->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$two->uuid}/reassign", ['courier_id' => $third->id])->assertOk();
        $this->assertSame('applied', $this->takeOver($two->refresh()));
        $this->dispatch($this->manager, 'POST', "deliveries/{$two->uuid}/reassign", ['courier_id' => $this->courier->id])->assertOk();
        $this->setStatus($two->order, $this->owner, 'delivered')->assertOk();
        $before = $this->deadlocks();

        $results = $this->race(self::WORKERS, function (int $i) use ($seed, $couriers) {
            mt_srand($seed + $i);
            $said = [];
            for ($n = 0; $n < self::ACTIONS; $n++) {
                [$action, $answer] = $this->something($couriers);
                $said["{$action}:{$answer}"] = ($said["{$action}:{$answer}"] ?? 0) + 1;
            }

            return (string) json_encode($said);
        });

        $total = [];
        foreach ($results as $result) {
            $said = json_decode($result, true);
            $this->assertIsArray($said, "seed {$seed}: {$result}");
            foreach ($said as $what => $times) {
                $this->assertDoesNotMatchRegularExpression('/:(5\d\d|error)/', $what, "seed {$seed}");
                $total[$what] = ($total[$what] ?? 0) + $times;
            }
        }
        $this->assertSame(self::WORKERS * self::ACTIONS, array_sum($total));
        // The run did something: every kind of line was written
        ksort($total);
        $summary = "seed {$seed}: " . json_encode($total);
        $types = DB::table('courier_cash_entries')->where('store_id', $this->store->id)->distinct()->pluck('type')->sort()->values()->all();
        foreach (['collected', 'goods_lost', 'handover', 'shortage'] as $type) {
            $this->assertContains($type, $types, $summary);
        }

        app(RetryCourierCashBookings::class)->run();
        $this->assertSame(0, Delivery::query()->where('store_id', $this->store->id)->where('cash_booking', 'due')->count(), $summary);
        $this->proven();
        $this->everyFoodIsAccountedForOnce($summary);
        $this->nobodyHoldsWhatTheCustomerGot($summary);
        usleep(1_200_000);
        $this->assertSame($before, $this->deadlocks(), $summary);
    }

    /**
     * Every loss is one line of whoever had that food, by its number, and holds unless the customer got that very food. The customer's cash
     * of a delivered order is on one account, the deliverer's; nobody has it of an order that was not delivered.
     */
    private function everyFoodIsAccountedForOnce(string $summary): void
    {
        $again = 0;
        foreach (Delivery::query()->where('store_id', $this->store->id)->where('cash_to_collect', '>', 0)->orderBy('id')->get() as $delivery) {
            $what = "delivery {$delivery->id}, {$summary}";
            $lines = CashLines::of($delivery);
            $journal = DB::table('delivery_events')->where('delivery_id', $delivery->id)->orderBy('id')->selectRaw("type, courier_id, food_no, payload->>'result' as result")->get();
            $lost = $journal->where('type', 'return_confirmed')->where('result', 'lost')->map(fn (object $one) => [$one->courier_id, $one->food_no])->sort()->values()->all();
            $written = $lines->written([CashEntryType::GOODS_LOST]);
            $this->assertSame($lost, $written->map(fn (CourierCashEntry $line) => [$line->courier_id, $line->food_no])->sort()->values()->all(), "each loss once: {$what}");
            $this->assertCount(count($lost), array_unique(array_column($lost, 1)), "each food once: {$what}");
            $collected = $lines->holding([CashEntryType::COLLECTED]);
            $got = $journal->where('type', 'delivered')->pluck('food_no')->all();
            $this->assertSame($delivery->state->value === 'delivered' ? [[$delivery->courier_id, $got[0] ?? null]] : [], $collected->map(fn (CourierCashEntry $line) => [$line->courier_id, $line->food_no])->all(), $what);
            foreach ([...$written, ...$collected] as $line) {
                $this->assertSame((string) $delivery->cash_to_collect, (string) $line->amount, $what);
            }
            foreach ($written as $line) {
                $this->assertSame(!in_array($line->food_no, $got, true), $lines->holds($line), "food {$line->food_no}: {$what}");
            }
            $again += (int) ($lost !== [] && $got !== [] && !in_array($got[0], array_column($lost, 1), true));
        }
        $this->assertGreaterThan(0, $again, "no food was cooked again: {$summary}");
    }

    /**
     * Of a delivered order nobody has food but a courier who took another one than the customer got (DeliveryFoods: "the holder's stays
     * with the holder then"): the food that left the store last is theirs, no person has said what became of it, and the one the customer
     * got had been written off as lost by the one who delivered it. Said by the journal, food by food; then the row says the same, both ways.
     */
    private function nobodyHoldsWhatTheCustomerGot(string $summary): void
    {
        $both = 0;
        foreach (Delivery::query()->where('store_id', $this->store->id)->where('state', 'delivered')->orderBy('id')->get() as $delivery) {
            $what = "delivery {$delivery->id}, {$summary}";
            $journal = DB::table('delivery_events')->where('delivery_id', $delivery->id)->orderBy('id')->selectRaw("id, type, courier_id, food_no, payload->>'result' as result")->get();
            $got = $journal->where('type', 'delivered')->sole();
            $taken = $journal->where('type', 'picked_up')->where('id', '<', $got->id)->last();
            $out = $taken !== null && $taken->food_no !== $got->food_no
                && !$journal->contains(fn (object $one) => $one->type === 'return_confirmed' && $one->id > $taken->id && $one->food_no === $taken->food_no);
            $this->assertSame($out ? [$taken->courier_id, $taken->food_no, (string) $delivery->cash_to_collect] : [null, null, null],
                $delivery->cash_held_by !== null ? [$delivery->cash_held_by, $delivery->food_no, (string) $delivery->cash_held_amount] : [null, null, null], "who has food: {$what}");
            if ($out) {
                $this->assertNotSame($delivery->courier_id, $delivery->cash_held_by, $what);
                $this->assertTrue($journal->contains(fn (object $one) => $one->type === 'return_confirmed' && $one->result === 'lost' && $one->id < $got->id
                    && $one->courier_id === $delivery->courier_id && $one->food_no === $got->food_no), "not known as another food: {$what}");
                $both++;
            }
        }
        $this->assertGreaterThan(0, $both, "no order had two foods out: {$summary}");
    }

    /** The courier could not hand it over (what the phone's `failed` does once its rules are met: a fork cannot wait ten minutes). */
    private function failed(Delivery $one): string
    {
        try {
            app(OrderStatusService::class)->locked($one->order, function (Order $order) use ($one) {
                $delivery = app(DeliveryWriter::class)->of($order);
                if ($delivery === null || $delivery->handover_pending || !in_array($delivery->state->value, ['picked_up', 'at_customer'], true)) {
                    throw new CourierRefusal('', 409, 'invalid_state');
                }
                app(DeliveryMoves::class)->fail($order, $delivery, User::query()->findOrFail($delivery->courier_id), FailReason::ABSENT, DeliveryOp::unseen());
            });

            return '200';
        } catch (CourierRefusal $e) {
            return "{$e->status}:{$e->reason}";
        }
    }

    /** Given on while on the way: the new courier says that they have the food. */
    private function takeOver(Delivery $one): string
    {
        $this->app['auth']->forgetGuards();
        $result = $this->act($this->phones[$one->courier_id], 'picked_up', $one);

        return $result['status'] . (isset($result['reason']) ? ":{$result['reason']}" : '');
    }

    /**
     * One action on a row picked at random; the answer's status, or the reason of a refusal.
     *
     * @param  list<User>  $couriers
     * @return array{0: string, 1: string}
     */
    private function something(array $couriers): array
    {
        $courier = $couriers[mt_rand(0, 2)];
        $pick = function (array $states, bool $holding = false, bool $pending = false): ?Delivery {
            $rows = Delivery::query()->where('store_id', $this->store->id)->whereIn('state', $states)
                ->when($holding, fn ($query) => $query->whereNotNull('cash_held_by'))
                ->when($pending, fn ($query) => $query->where('handover_pending', true))->with('order')->orderBy('id')->get();

            return $rows->isEmpty() ? null : $rows[mt_rand(0, $rows->count() - 1)];
        };
        $sum = fn () => (string) (mt_rand(1, 100) * 1000);
        $say = fn (string $action, $answer) => [$action, $answer->getStatusCode() . ($answer->json('data.reason') !== null ? ":{$answer->json('data.reason')}" : '')];

        switch (true) {
            case ($dice = mt_rand(1, 134)) <= 22:
                $order = Order::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::READY, 'order_type' => 'delivery',
                    'payment_method' => 'cash', 'total_price' => $sum(), 'commission_amount' => 0, 'shipping_address' => ['address' => 'Amir Temur 1', 'latitude' => 41.311081, 'longitude' => 69.240562]]);
                $answer = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $courier->id]);

                return $say('assign', $answer);
            case $dice <= 42:
                return ($one = $pick(['offered', 'accepted'])) === null ? ['pickup', 'none']
                    : $say('pickup', $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/pickup", mt_rand(1, 4) === 1 ? ['override_limit' => true] : []));
            case $dice <= 56:
                return ($one = $pick(['picked_up', 'at_customer'])) === null ? ['deliver', 'none'] : $say('deliver', $this->setStatus($one->order, $this->owner, 'delivered'));
            case $dice <= 68:
                return $say('receive', $this->receive($courier, $sum()));
            case $dice <= 76:
                return $say('payout', $this->payout($courier, (string) (mt_rand(1, 20) * 1000)));
            case $dice <= 81:
                return $say('shortage', $this->cash("{$courier->id}/shortage", ['amount' => '500', 'reason' => 'Kamomad']));
            case $dice <= 87:
                return ($one = $pick(['offered', 'accepted', 'picked_up'])) === null ? ['reassign', 'none']
                    : $say('reassign', $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/reassign", ['courier_id' => $courier->id]));
            case $dice <= 94:
                // Half of them with the food out: it comes back, or does not
                return ($one = $pick(mt_rand(0, 1) === 0 ? ['picked_up'] : ['offered', 'accepted'])) === null ? ['cancel', 'none'] : $say('cancel', $this->setStatus($one->order, $this->owner, 'canceled'));
            case $dice <= 97:
                return ($one = $pick(['canceled', 'failed'], true)) === null ? ['returned', 'none']
                    : $say('returned', $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/returned", mt_rand(0, 1) === 0 ? ['result' => 'received'] : ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"]));
            case $dice <= 99:
                return ($one = $pick(['delivered'])) === null ? ['non-cash', 'none']
                    : $say('non-cash', $this->cash("{$one->courier_id}/non-cash", ['order_uuid' => $one->order->uuid, 'note' => "Kartaga o'tkazgan"]));
            case $dice <= 101:
                try {
                    app(CashOffice::class)->charge($this->store->id, $courier->id, Money::of($sum()), 'Qarz', null, $this->owner);

                    return ['charge', '200'];
                } catch (CourierRefusal $e) {
                    return ['charge', "{$e->status}:{$e->reason}"];
                }
            case $dice <= 111:
                return ($one = $pick(['picked_up', 'at_customer'], true)) === null ? ['fail', 'none'] : ['fail', $this->failed($one)];
            case $dice <= 118:
                return ($one = $pick(['failed'], true)) === null ? ['lost', 'none']
                    : $say('lost', $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/returned", ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"]));
            case $dice <= 124:
                if (($one = $pick(['failed'])) === null) {
                    return ['again', 'none'];
                }

                return $say('again', $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/reassign", ['courier_id' => $courier->id]));
            case $dice <= 131:
                return ($one = $pick(['picked_up'], false, true)) === null ? ['take', 'none'] : ['take', $this->takeOver($one)];
            default:
                // What a move could not book in half a second
                return ['retry', app(RetryCourierCashBookings::class)->run() > 0 ? 'booked' : 'nothing'];
        }
    }
}
