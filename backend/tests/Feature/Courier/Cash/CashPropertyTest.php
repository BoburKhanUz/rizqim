<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\RetryCourierCashBookings;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 7, K2-S3 (docs/PHASE7_K2_PLAN.md 3: I-1, I-2): 500 actions chosen at random by four processes at once, on the same three
 * couriers; whatever each came to, the books add up. A failure names its seed: RIZQIM_CASH_SEED repeats the choices.
 */
class CashPropertyTest extends TestCase
{
    use CashRaces;

    private const WORKERS = 4;

    private const ACTIONS = 125;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces('120000');
    }

    public function test_the_books_add_up_whatever_happens(): void
    {
        $seed = (int) (getenv('RIZQIM_CASH_SEED') ?: random_int(1, 1_000_000));
        $third = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->startShift($this->phone($third))->assertOk();
        $couriers = [$this->courier, $this->second, $third];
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
        foreach (['collected', 'handover', 'shortage'] as $type) {
            $this->assertContains($type, $types, $summary);
        }

        app(RetryCourierCashBookings::class)->run();
        $this->assertSame(0, Delivery::query()->where('store_id', $this->store->id)->where('cash_booking', 'due')->count(), $summary);
        $this->proven();
        // Every cash order that was handed over is on somebody's account, and nobody holds the food of one
        $this->assertSame(0, Delivery::query()->where('store_id', $this->store->id)->where('state', 'delivered')->where('cash_to_collect', '>', 0)
            ->whereNotExists(fn ($query) => $query->from('courier_cash_entries as e')->whereColumn('e.delivery_id', 'deliveries.id')->whereIn('e.type', ['collected', 'goods_lost']))->count(), $summary);
        $this->assertSame(0, Delivery::query()->where('store_id', $this->store->id)->where('state', 'delivered')->whereNotNull('cash_held_by')->count(), $summary);
        usleep(1_200_000);
        $this->assertSame($before, $this->deadlocks(), $summary);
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
        $pick = function (array $states, bool $holding = false): ?Delivery {
            $rows = Delivery::query()->where('store_id', $this->store->id)->whereIn('state', $states)
                ->when($holding, fn ($query) => $query->whereNotNull('cash_held_by'))->with('order')->orderBy('id')->get();

            return $rows->isEmpty() ? null : $rows[mt_rand(0, $rows->count() - 1)];
        };
        $sum = fn () => (string) (mt_rand(1, 100) * 1000);
        $say = fn (string $action, $answer) => [$action, $answer->getStatusCode() . ($answer->json('data.reason') !== null ? ":{$answer->json('data.reason')}" : '')];

        switch (true) {
            case ($dice = mt_rand(1, 104)) <= 22:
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
            default:
                // What a move could not book in half a second
                return ['retry', app(RetryCourierCashBookings::class)->run() > 0 ? 'booked' : 'nothing'];
        }
    }
}
