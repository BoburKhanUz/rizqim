<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\BlockedCourierFoodSource;
use App\Domain\Fleet\Chain\DeliveryChain;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\FleetZones;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetShift;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Events\PaymentPaid;
use App\Jobs\LookAtDeliveryChain;
use App\Jobs\ReadyWaitingJob;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Attention\AttentionSource;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** DeliveryChain: who is asked, when, for how long, and how an order comes to its store after all. */
class FleetSearchTest extends TestCase
{
    use FleetSearchFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpSearch();
        config(['services.telegram.bot_token' => '123:test', 'services.telegram.api_url' => 'https://api.telegram.org']);
        $message = 0;
        Http::fake(['api.telegram.org/*' => function () use (&$message) {
            return Http::response(['ok' => true, 'result' => ['message_id' => ++$message]]);
        }]);
        $this->owner->forceFill(['telegram_id' => '7001'])->save();
        $this->otherOwner->forceFill(['telegram_id' => '7002'])->save();
    }

    /** @return array<string, array{0: bool}> */
    public static function stores(): array
    {
        return ['with the courier app' => [false], 'without it' => [true]];
    }

    // --- the search

    #[DataProvider('stores')]
    public function test_the_acceptance_of_a_paid_order_starts_it(bool $elsewhere): void
    {
        $this->work()->assertOk();
        $order = $this->newOrder($elsewhere);
        $this->assertNull($this->deliveryOf($order));
        $order = $this->moved($order, OrderStatus::ACCEPTED);
        $delivery = $this->deliveryOf($order);
        $this->assertSame(['rizqim', null, 'offered'], $this->turn($order));
        $this->assertSame([$this->rizqim->id, 40, 180], [$delivery->courier_id, (int) now()->diffInSeconds($delivery->offer_expires_at), (int) now()->diffInSeconds($delivery->search_ends_at)]);
        // The order itself is as any accepted one: the kitchen works
        $this->assertSame(['accepted', null], [$order->status->value, $order->courier_id]);
    }

    public function test_paid_after_the_acceptance_it_starts_with_the_payment(): void
    {
        $this->work()->assertOk();
        $order = $this->newOrder(false, ['payment_status' => 'pending'], OrderStatus::PREPARING);
        $this->assertNull($this->deliveryOf($order));
        $payment = Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'amount' => '112000.00', 'status' => 'paid', 'paid_at' => now()]);
        event(new PaymentPaid($payment));
        $this->assertSame([PaymentStatus::PAID, 'rizqim', $this->rizqim->id], [$order->refresh()->payment_status, $this->turn($order)[0], $this->with($order)]);
        // The provider says it twice: one search
        event(new PaymentPaid($payment));
        $this->assertSame(1, (int) $this->deliveryOf($order)->offers_count);
    }

    public function test_paid_and_accepted_by_itself_it_starts_too(): void
    {
        $this->work()->assertOk();
        $order = $this->newOrder(false, ['payment_status' => 'pending']);
        event(new PaymentPaid(Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'amount' => '112000.00', 'status' => 'paid', 'paid_at' => now()])));
        $this->assertSame(['accepted', $this->rizqim->id], [$order->refresh()->status->value, $this->with($order)]);
    }

    public function test_a_cash_order_is_the_stores_from_the_start(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted(false, ['payment_method' => 'cash', 'payment_status' => 'pending']);
        $this->assertNull($this->deliveryOf($order));
        $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
        $this->assertArrayNotHasKey('fleet', $this->staffReads($order));
        $this->assertTrue($this->staffReads($order)['can_send_out']);
        $this->assertSame(0, $this->live());
    }

    public function test_whoever_has_waited_longest_is_asked_first(): void
    {
        $early = $this->onShift();
        $this->travel(60)->seconds();
        $late = $this->onShift();
        $first = $this->accepted();
        $this->assertSame($early['user']->id, $this->with($first));
        $this->yes($early, $first);
        $this->moved($first, OrderStatus::PREPARING, OrderStatus::READY);
        $this->carried($this->deliveryOf($first), 'delivered', $early);
        $this->travel(5)->seconds();
        // Off their hands a moment ago: the other one has waited longer
        $this->assertSame($late['user']->id, $this->with($this->accepted()));
        $this->assertSame($early['user']->id, $this->with($this->accepted()), 'the one who is free');
    }

    public function test_who_is_not_asked(): void
    {
        $other = app(FleetZones::class)->save(['name' => 'Chekka', 'center_lat' => 41.36, 'center_lng' => 69.3, 'radius_m' => 1000]);
        $this->onShift($other);                                         // another zone
        $this->inZone($this->phone($this->fleetCourier()));             // not on shift
        $this->work($this->phone($this->fleetCourier()))->assertOk();   // nobody said where they work
        $this->travel(17)->hours();                                     // past the hours of a shift
        $busy = $this->onShift();
        $blocked = $this->onShift();
        app(FleetCouriers::class)->block($blocked['user'], null, 'sinov');
        $one = $this->accepted();
        $this->assertSame($busy['user']->id, $this->with($one));
        $two = $this->accepted(true);
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($two));
        $this->assertSame(1, $this->live());
    }

    public function test_one_after_the_other_and_then_the_store(): void
    {
        [$a, $b] = [$this->onShift(), null];
        $this->travel(1)->seconds();
        $b = $this->onShift();
        $order = $this->accepted();
        $this->assertSame($a['user']->id, $this->with($order));
        $this->no($a, $order);
        $this->assertSame([$b['user']->id, 'offered'], [$this->with($order), $this->turn($order)[2]], 'at once, not at the next minute');
        $this->later(39);
        $this->assertSame($b['user']->id, $this->with($order));
        $this->later(1);
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($order));
        $this->assertSame(['offered', 'declined', 'offered', 'offer_expired'], $this->events($this->deliveryOf($order)));
        // For good: nobody who comes now is asked
        $this->onShift();
        $this->later(60);
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($order));
        $this->assertCount(1, $this->alerts($order));
    }

    public function test_nobody_free_is_the_store_at_once(): void
    {
        $order = $this->accepted();
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($order));
        $this->assertCount(1, $this->alerts($order));
        $this->assertSame(0, $this->live());
    }

    public function test_the_whole_search_is_three_minutes(): void
    {
        config(['fleet.search.missed_max' => 99]);
        $phones = array_map(fn () => $this->onShift(), range(1, 6));
        $order = $this->accepted();
        $asked = [];
        for ($second = 0; $second < 200 && $this->turn($order)[0] === 'rizqim'; $second++) {
            $asked[$this->with($order)] ??= (int) now()->diffInSeconds($this->deliveryOf($order)->offer_expires_at);
            $this->later(1);
        }
        $this->assertSame([[40, 40, 40, 40, 20], 180], [array_values($asked), $second]);
        $this->assertCount(6, $phones);
    }

    public function test_a_courier_who_comes_or_is_free_during_it_is_asked(): void
    {
        $a = $this->onShift();
        $order = $this->accepted();
        $this->later(20);
        $b = $this->onShift();
        $this->later(20);
        $this->assertSame($b['user']->id, $this->with($order), 'came on shift');

        $busy = $this->accepted(true);
        $this->assertSame($a['user']->id, $this->with($busy));
        $this->yes($a, $busy);
        $order2 = $this->newOrder();
        $this->yes($b, $order);
        $this->travel(1)->seconds();
        $c = $this->onShift();
        $this->moved($order2, OrderStatus::ACCEPTED);
        $this->assertSame($c['user']->id, $this->with($order2));
        $this->moved($busy, OrderStatus::CANCELED);
        $this->no($c, $order2);
        $this->assertSame($a['user']->id, $this->with($order2), 'their order was cancelled meanwhile');
    }

    /** Plan 6.5, without a position: a phone in a pocket holds up two orders and no more. */
    public function test_two_unanswered_offers_are_the_last_until_the_app_is_opened(): void
    {
        $this->work()->assertOk();
        foreach ([1, 2] as $_) {
            $order = $this->accepted();
            $this->assertSame($this->rizqim->id, $this->with($order));
            $this->later(40);
        }
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($this->accepted()));
        $this->fleet($this->rizqimPhone, 'GET', 'deliveries')->assertOk();
        $this->assertSame([0, $this->rizqim->id], [FleetShift::query()->sole()->missed_offers, $this->with($this->accepted())]);
    }

    /** The job looks at the right second; what it does not find due it leaves. */
    /** @return array<string, array{0: string, 1: bool}> */
    public static function leavers(): array
    {
        return ['shift end' => ['shift', false], 'shift end, somebody else is free' => ['shift', true], 'sign-out' => ['sign-out', false], 'sign-out, somebody else is free' => ['sign-out', true]];
    }

    /** Whoever leaves with an unanswered offer is not asked again: the next one, or the store. */
    #[DataProvider('leavers')]
    public function test_a_courier_who_leaves_while_asked(string $how, bool $second): void
    {
        $phone = $this->onShift();
        $order = $this->accepted();
        $this->assertSame($phone['user']->id, $this->with($order));
        $this->travel(1)->seconds();
        $next = $second ? $this->onShift() : null;
        $how === 'shift' ? $this->fleet($phone, 'POST', 'shift/end')->assertOk() : app(\App\Domain\Fleet\FleetShifts::class)->signOut($phone['user']->id);
        $this->assertFalse(FleetShift::query()->where('courier_id', $phone['user']->id)->whereNull('ended_at')->exists());
        $this->assertSame($second ? [['rizqim', null, 'offered'], $next['user']->id, 2] : [['store', 'nobody', 'released'], null, 1],
            [$this->turn($order), $this->with($order), (int) $this->deliveryOf($order)->offers_count]);
    }

    /** Accepted and never came: that was their turn. An offer that was only taken back was not. */
    public function test_a_no_show_goes_to_the_end_of_the_line(): void
    {
        $first = $this->onShift();
        $this->travel(1)->seconds();
        $second = $this->onShift();
        $order = $this->accepted();
        $this->assertSame($first['user']->id, $this->with($order));
        app(FleetAssignments::class)->release($order);
        $this->moved($order, OrderStatus::CANCELED);

        $order = $this->accepted();
        $this->assertSame($first['user']->id, $this->with($order), 'taken back, never answered: still the first');
        // Cancelled while their phone rings: that was no turn either
        $this->moved($order, OrderStatus::CANCELED);
        $this->assertSame(['canceled', null], [($row = FleetAssignment::query()->orderByDesc('id')->firstOrFail())->state->value, $row->accepted_at]);
        $order = $this->accepted();
        $this->assertSame($first['user']->id, $this->with($order), 'cancelled, never answered: still the first');
        $this->yes($first, $order);
        $this->travel(5)->seconds();
        app(FleetAssignments::class)->drop($order);
        $this->assertSame($second['user']->id, $this->with($this->accepted()));
    }

    /** The queue is down: the acceptance stands, `fleet:tick` does the rest. */
    public function test_a_queue_that_is_down_fails_nothing(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted();
        $delivery = $this->deliveryOf($order);
        $this->app->bind(\Illuminate\Contracts\Bus\Dispatcher::class, fn () => throw new \RuntimeException('the queue is down'));
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        $this->assertSame('accepted', $this->turn($order)[2]);
    }

    /** The payment was committed and its event was lost: the provider's repeat starts the search, once. */
    public function test_a_replayed_payment_starts_it_too(): void
    {
        $this->work()->assertOk();
        $order = $this->newOrder(false, [], OrderStatus::PREPARING);
        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
        event(new PaymentPaid($payment, replay: true));
        $this->assertSame([['rizqim', null, 'offered'], 1], [$this->turn($order), (int) $this->deliveryOf($order)->offers_count]);
        event(new PaymentPaid($payment, replay: true));
        $this->assertSame(1, (int) $this->deliveryOf($order)->offers_count);
    }

    public function test_a_job_is_queued_for_the_end_of_the_offer_and_of_the_wait(): void
    {
        $this->work()->assertOk();
        Queue::fake([LookAtDeliveryChain::class]);
        $order = $this->accepted();
        Queue::assertPushed(LookAtDeliveryChain::class, fn ($job) => $job->orderId === $order->id && (int) now()->diffInSeconds($job->delay) === 41);
        $chain = app(DeliveryChain::class);
        $chain->look($order->store_id, $order->id);
        $this->assertSame('offered', $this->turn($order)[2]);
        $this->travel(41)->seconds();
        $chain->look($order->store_id, $order->id);
        $chain->look($order->store_id, $order->id);
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($order));

        $late = $this->accepted();
        $this->yes($this->rizqimPhone, $late);
        $this->moved($late, OrderStatus::PREPARING, OrderStatus::READY);
        Queue::assertPushed(LookAtDeliveryChain::class, fn ($job) => $job->orderId === $late->id && (int) now()->diffInSeconds($job->delay) === 20 * 60 + 1);
        $this->travel(20 * 60 + 1)->seconds();
        $chain->look($late->store_id, $late->id);
        $this->assertSame(['store', 'late', 'released'], $this->turn($late));
    }

    // --- falling to the store

    #[DataProvider('stores')]
    public function test_a_courier_who_falls_out_leaves_it_to_the_store(bool $elsewhere): void
    {
        foreach (['decline', 'block', 'shift', 'released'] as $how) {
            foreach ([OrderStatus::PREPARING, OrderStatus::READY] as $status) {
                $phone = $this->onShift();
                $next = $this->onShift();
                FleetShift::query()->where('courier_id', $next['user']->id)->update(['started_at' => now()->addSecond()]);
                $order = $this->accepted($elsewhere);
                $this->assertSame($phone['user']->id, $this->with($order), $how);
                $this->yes($phone, $order);
                $this->moved($order, ...($status === OrderStatus::READY ? [OrderStatus::PREPARING, OrderStatus::READY] : [OrderStatus::PREPARING]));
                $this->assertSame($status === OrderStatus::READY ? 'courier_assigned' : 'preparing', $order->refresh()->status->value);
                match ($how) {
                    'decline' => $this->no($phone, $order),
                    'block' => app(FleetCouriers::class)->block($phone['user'], null, 'sinov'),
                    'shift' => $this->fleet($phone, 'POST', 'shift/end')->assertOk(),
                    'released' => app(FleetAssignments::class)->drop($order),
                };
                // Nobody else is asked, although somebody is free
                $this->assertSame([['store', 'gone', 'released'], $status->value, null], [$this->turn($order), $order->refresh()->status->value, $order->courier_id], $how);
                $this->assertCount(1, $this->alerts($order), "{$how} {$status->value}");
                $this->later(60);
                $this->assertSame([['store', 'gone', 'released'], 1], [$this->turn($order), count($this->alerts($order))]);
                $this->fleet($next, 'POST', 'shift/end')->assertOk();
                FleetShift::query()->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'manual']);
            }
        }
    }

    public function test_a_courier_is_late_five_minutes_after_the_later_of_the_two(): void
    {
        $this->work()->assertOk();
        // Ready at once: they have the quarter of an hour, and five minutes
        $order = $this->accepted();
        $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
        $this->later(20 * 60 - 1);
        $this->assertSame(['rizqim', null, 'accepted'], $this->turn($order));
        $delivery = $this->deliveryOf($order);
        $this->later(1);
        $this->assertSame([['store', 'late', 'released'], 'ready', null], [$this->turn($order), $order->refresh()->status->value, $order->courier_id]);
        $this->assertCount(1, $this->alerts($order));
        // They come after all
        $result = $this->did($this->rizqimPhone, 'picked_up', $delivery);
        $this->assertSame(['rejected', 'not_assigned', FleetAssignments::NOT_YOURS], [$result['status'], $result['reason'], $result['data']['message'] ?? null]);
        $this->assertSame('ready', $order->refresh()->status->value);

        // Ready half an hour after they accepted: five minutes from then
        $order = $this->accepted();
        $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING);
        $this->later(30 * 60);
        $this->assertSame(['rizqim', null, 'accepted'], $this->turn($order), 'the food is not ready: nobody is late');
        $this->moved($order, OrderStatus::READY);
        $this->later(5 * 60 - 1);
        $this->assertSame('accepted', $this->turn($order)[2]);
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'picked_up', $this->deliveryOf($order))['status'], 'in time');
        $this->later(120);
        $this->assertSame(['rizqim', null, 'picked_up'], $this->turn($order));
        $this->assertNull($this->deliveryOf($order)->pickup_due_at);
    }

    /** Called back to the kitchen after "Tayyor", and never finished there: nobody is late every five minutes, but the hour is the end. */
    #[DataProvider('stores')]
    public function test_a_recalled_line_holds_the_courier_an_hour_at_most(bool $elsewhere): void
    {
        $this->work()->assertOk();
        $order = $this->accepted($elsewhere);
        $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING);
        $this->later(17 * 60);
        $this->moved($order, OrderStatus::READY);
        \App\Models\OrderItem::query()->create(['order_id' => $order->id, 'product_name' => 'Osh', 'variant_name' => '', 'quantity' => 1, 'unit_price' => '100000.00', 'total_price' => '100000.00', 'kitchen_status' => 'pending']);
        for ($minute = 18; $minute < 60; $minute++) {
            $this->later(60);
        }
        $this->assertSame([['rizqim', null, 'accepted'], 'courier_assigned'], [$this->turn($order), $order->refresh()->status->value]);
        $this->later(60);
        $this->assertSame([['store', 'late', 'released'], null, 0], [$this->turn($order), $order->refresh()->courier_id, $this->live()]);
        $this->assertCount(1, $this->alerts($order));
    }

    /** A store that says "Tayyor" to nobody: the food leaves all the same. */
    #[DataProvider('stores')]
    public function test_the_food_leaves_before_anybody_said_ready(bool $elsewhere): void
    {
        $this->work()->assertOk();
        $order = $this->accepted($elsewhere);
        $delivery = $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING);
        $this->assertSame(['preparing', null], [$order->refresh()->status->value, $order->courier_id]);
        $this->travel(30)->seconds();
        $delivery = $this->carried($delivery, 'delivered');
        $this->assertSame(['delivered', $this->rizqim->id, 'delivered'], [$order->refresh()->status->value, $order->courier_id, $delivery->state->value]);
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function lateWords(): array
    {
        $cases = [];
        foreach (['late', 'released', 'shift', 'own courier', 'blocked', 'late, then blocked'] as $how) {
            foreach (self::stores() as $name => [$elsewhere]) {
                $cases["{$how}, {$name}"] = [$how, $elsewhere];
            }
        }

        return $cases;
    }

    /** "Oldim" pressed without a connection before the order fell to the store: the food is with them, whatever was decided since. */
    #[DataProvider('lateWords')]
    public function test_food_taken_before_the_fall_is_with_the_courier(string $how, bool $elsewhere): void
    {
        $this->work()->assertOk();
        $order = $this->accepted($elsewhere);
        $delivery = $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
        $this->travel(19)->minutes();
        $op = $this->op('picked_up', $delivery, [], null, true);
        $this->travel(1)->seconds();
        match ($how) {
            'released' => app(FleetAssignments::class)->drop($order),
            'shift' => $this->fleet($this->rizqimPhone, 'POST', 'shift/end')->assertOk(),
            'blocked' => app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat'),
            default => null,
        };
        $this->later(61);
        $this->assertSame('store', $this->turn($order)[0]);
        if ($how === 'late, then blocked') {
            app(FleetCouriers::class)->block($this->rizqim, null, 'Telefonini olmayapti');
            $this->later(61);
        }
        $owner = $elsewhere ? $this->otherOwner : $this->owner;
        if ($how === 'own courier') {
            $own = $this->makeStaff(\App\Enums\UserRole::COURIER, $order->branch, $order->store);
            app(OrderStatusService::class)->transition($order, OrderStatus::COURIER_ASSIGNED, $owner, ['courier_id' => $own->id]);
        }
        $told = count($this->alerts($order));
        $result = $this->fleetSync($this->rizqimPhone, [$op])->assertOk()->json('data.results.0');
        $this->assertSame(['applied', 'picked_up'], [$result['status'], $result['delivery']['state'] ?? null], json_encode($result) ?: '');
        $this->assertSame([['rizqim', null, 'picked_up'], 'on_the_way', $this->rizqim->id, null, 1], [$this->turn($order), $order->refresh()->status->value, $order->courier_id, $order->self_by, $this->live()]);
        $this->assertTrue($this->deliveryOf($order)->picked_up_at->equalTo(\Illuminate\Support\Carbon::parse($op['occurred_at'])->startOfSecond()));
        $line = $this->staffReads($order);
        $this->assertSame(['found', "RIZQIM kuryeri: Sardor Aliyev, {$this->rizqim->phone}", false], [$line['fleet']['state'], $line['fleet']['text'], $line['can_send_out']]);
        $alerts = array_slice($this->alerts($order), $told);
        $this->assertCount(1, $alerts, implode("\n", $alerts));
        $this->assertStringContainsString("RIZQIM kuryeri ovqatni oldi", $alerts[0]);
        // RIZQIM hears of it too when it is a courier they have blocked, until the food is brought
        $this->assertContains(BlockedCourierFoodSource::class, array_map(fn ($source) => $source::class, iterator_to_array(app()->tagged(AttentionSource::TAG))));
        $waits = app(BlockedCourierFoodSource::class)->collect(5);
        $this->assertSame(str_contains($how, 'blocked') ? [1, ["/orders/{$order->uuid}"]] : [0, []], [$waits['count'], array_map(fn ($item) => $item->href, $waits['items'])]);
        $this->assertStringNotContainsString((string) $this->customer->phone, json_encode($waits) ?: '');
        // Said again: once
        $this->assertSame('duplicate', $this->fleetSync($this->rizqimPhone, [$op])->json('data.results.0.status'));
        $this->assertCount($told + 1, $this->alerts($order));

        $this->assertSame('applied', $this->did($this->rizqimPhone, 'arrived', $delivery)['status']);
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'delivered', $delivery)['status']);
        $this->assertSame(['delivered', null, 0], [$order->refresh()->status->value, $order->settlement_error, $this->live()]);
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
        $this->assertSame(0, app(BlockedCourierFoodSource::class)->collect(5)['count']);
        // Their word was heard and the food is brought: a blocked one has nothing left to say
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertStatus(str_contains($how, 'blocked') ? 401 : 200);
    }

    /** Whether `fleet:tick` has seen it or not: the payment was taken back, and the food is with them. Not of an order that is closed. */
    #[DataProvider('stores')]
    public function test_food_taken_before_the_payment_went_back(bool $elsewhere): void
    {
        foreach (['before the tick', 'after it', 'closed'] as $how) {
            $phone = $this->onShift();
            $order = $this->accepted($elsewhere);
            $delivery = $this->yes($phone, $order);
            $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
            $op = $this->op('picked_up', $delivery, [], null, true);
            $this->travel(5)->seconds();
            $order->forceFill(['payment_status' => 'refunded'])->save();
            if ($how !== 'before the tick') {
                $this->later(5);
                $this->assertSame(['store', 'gone', 'released'], $this->turn($order));
            }
            if ($how === 'closed') {
                $this->moved($order, OrderStatus::CANCELED);
            }
            $told = count($this->alerts($order));
            $result = $this->fleetSync($phone, [$op])->assertOk()->json('data.results.0');
            if ($how === 'closed') {
                $this->assertSame(['not_assigned', 'canceled', null], [$result['reason'], $order->refresh()->status->value, $order->courier_id]);
            } else {
                $this->assertSame('applied', $result['status'], $how . json_encode($result));
                $this->assertSame([['rizqim', null, 'picked_up'], 'on_the_way', $phone['user']->id], [$this->turn($order), $order->refresh()->status->value, $order->courier_id], $how);
                // Told to bring it themselves, or nothing yet: the usual message where the order had fallen
                $this->assertCount($how === 'after it' ? $told + 1 : $told, $this->alerts($order), $how);
                $this->assertSame('applied', $this->did($phone, 'arrived', $delivery)['status']);
                $this->assertSame('applied', $this->did($phone, 'delivered', $delivery)['status']);
            }
            FleetShift::query()->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'manual']);
        }
    }

    /** The refusal stays: said after the fall, said online, by a clock that is ahead, declined, too old, or the store has gone with it. */
    public function test_a_late_word_that_changes_nothing(): void
    {
        foreach (['after', 'online', 'ahead', 'declined', 'too old', 'store went', 'delivered', 'canceled', 'never accepted'] as $how) {
            $phone = $this->onShift();
            $order = $this->accepted();
            $this->assertSame($phone['user']->id, $this->with($order), $how);
            $delivery = $how === 'never accepted' ? $this->deliveryOf($order) : $this->yes($phone, $order);
            $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
            $before = $this->op('picked_up', $delivery, [], null, $how !== 'online');
            $this->travel(1)->minutes();
            match ($how) {
                'declined' => $this->no($phone, $order),
                // The offer has run out
                'never accepted' => null,
                default => app(FleetAssignments::class)->drop($order),
            };
            $this->later(1);
            $this->assertSame('store', $this->turn($order)[0], $how);
            $op = match ($how) {
                'after' => $this->op('picked_up', $delivery, [], null, true),
                'ahead' => ['occurred_at' => now()->addHour()->utc()->format('Y-m-d\TH:i:s.v\Z')] + $before,
                default => $before,
            };
            match ($how) {
                'too old' => $this->travel((int) config('courier.sync.max_age_hours') + 1)->hours(),
                'store went', 'delivered' => app(OrderStatusService::class)->transition($order, OrderStatus::ON_THE_WAY, $this->owner, ['self_delivery' => true]),
                'canceled' => $this->moved($order, OrderStatus::CANCELED),
                default => null,
            };
            if ($how === 'delivered') {
                $this->moved($order, OrderStatus::DELIVERED);
            }
            $was = [$this->turn($order), $order->refresh()->status->value, $order->courier_id, count($this->alerts($order))];
            $result = $this->fleetSync($phone, [$op])->assertOk()->json('data.results.0');
            // Pressed without a connection: the food is with them, "do not take it" would be too late
            $said = $how === 'online' ? 'Bu buyurtma endi sizda emas. Ovqatni olmang.' : "Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling.";
            $this->assertSame(['rejected', 'not_assigned', ['message' => $said]], [$result['status'], $result['reason'], $result['data']], $how);
            $this->assertSame([$was, 0], [[$this->turn($order), $order->refresh()->status->value, $order->courier_id, count($this->alerts($order))], $this->live()], $how);
            FleetShift::query()->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'manual']);
        }
    }

    /** With food in hand they are asked for another order: that one goes on to somebody else, or to its store. One they have accepted stays theirs. */
    public function test_food_in_hand_and_another_order(): void
    {
        foreach (['offered', 'accepted'] as $how) {
            $phone = $this->onShift();
            $order = $this->accepted();
            $delivery = $this->yes($phone, $order);
            $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
            $op = $this->op('picked_up', $delivery, [], null, true);
            $this->travel(1)->minutes();
            app(FleetAssignments::class)->drop($order);
            $second = $this->accepted(true);
            $this->assertSame([$phone['user']->id, 'offered'], [$this->with($second), $this->turn($second)[2]]);
            if ($how === 'accepted') {
                $this->yes($phone, $second);
            }
            $result = $this->fleetSync($phone, [$op])->assertOk()->json('data.results.0');
            $this->assertSame($how === 'offered' ? 'applied' : 'rejected', $result['status'], json_encode($result) ?: '');
            $this->assertSame($how === 'offered' ? [['rizqim', null, 'picked_up'], ['store', 'nobody', 'released']] : [['store', 'gone', 'released'], ['rizqim', null, 'accepted']], [$this->turn($order), $this->turn($second)]);
            $this->assertSame(1, $this->live());
            if ($how === 'offered') {
                $this->assertSame('applied', $this->did($phone, 'arrived', $delivery)['status']);
                $this->assertSame('applied', $this->did($phone, 'delivered', $delivery)['status']);
            }
            FleetShift::query()->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'manual']);
        }
    }

    /** A store that never says "Tayyor", and a courier who never comes: an hour from the acceptance. */
    #[DataProvider('stores')]
    public function test_an_hour_without_a_pickup_is_the_end(bool $elsewhere): void
    {
        $this->work()->assertOk();
        $order = $this->accepted($elsewhere);
        $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING);
        $this->later(60 * 60 - 1);
        $this->assertSame(['rizqim', null, 'accepted'], $this->turn($order));
        $this->later(1);
        $this->assertSame([['store', 'late', 'released'], 'preparing', null, 0], [$this->turn($order), $order->refresh()->status->value, $order->courier_id, $this->live()]);
        $this->assertCount(1, $this->alerts($order));

        // "Tayyor" at the last minute: five minutes from then, as ever
        $order = $this->accepted($elsewhere);
        $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING);
        $this->later(59 * 60);
        $this->moved($order, OrderStatus::READY);
        $this->later(5 * 60 - 1);
        $this->assertSame(['rizqim', null, 'accepted'], $this->turn($order));
        $this->later(1);
        $this->assertSame(['store', 'late', 'released'], $this->turn($order));
    }

    // --- the money after each fall

    /** @return array<string, array{0: string, 1: bool}> */
    public static function falls(): array
    {
        $falls = [];
        foreach (['nobody', 'gone', 'late', 'store'] as $how) {
            foreach (self::stores() as $name => [$elsewhere]) {
                $falls["{$how}, {$name}"] = [$how, $elsewhere];
            }
        }

        return $falls;
    }

    #[DataProvider('falls')]
    public function test_the_store_brings_it_and_keeps_the_fee(string $how, bool $elsewhere): void
    {
        if ($how !== 'nobody') {
            $this->work()->assertOk();
        }
        $order = $this->moved($this->accepted($elsewhere), OrderStatus::PREPARING);
        if (in_array($how, ['gone', 'late'], true)) {
            $this->yes($this->rizqimPhone, $order);
        }
        $order = $this->moved($order, OrderStatus::READY);
        match ($how) {
            'gone' => $this->no($this->rizqimPhone, $order),
            'late' => $this->later(20 * 60),
            default => null,
        };
        $owner = $elsewhere ? $this->otherOwner : $this->owner;
        // `store`: a courier is being asked at this very moment
        $this->assertSame($how === 'store' ? 'offered' : 'released', $this->turn($order)[2]);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $sent = $this->actingAs($owner->fresh(), 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'on_the_way']);
        $sent->assertOk();
        $this->assertSame([$owner->id, $owner->id, 'store', 0], [$order->refresh()->courier_id, $order->self_by, $this->turn($order)[0], $this->live()]);
        $this->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'delivered'])->assertOk();
        $this->assertSame(['delivered', null], [$order->refresh()->status->value, $order->settlement_error]);
        $this->assertSame(['102000.00', '0.00', '10000.00'], $this->sides($order));
        $this->assertSame([null, null], [$this->deliveryOf($order)->courier_pay, $this->deliveryOf($order)->platform_part]);
    }

    // --- whose choice it is

    /** @return array<string, array{0: string}> */
    public static function choices(): array
    {
        return ["O'zim yetkazaman" => ['store'], 'Faqat olib ketish' => ['none']];
    }

    #[DataProvider('choices')]
    public function test_another_choice_never_gets_a_courier(string $by): void
    {
        $this->work()->assertOk();
        // Placed under it: no order of RIZQIM's at all
        $this->choose($by);
        $order = $this->deliveryOrder(OrderStatus::NEW, ['payment_method' => 'click', 'payment_status' => 'paid']);
        $this->moved($order, OrderStatus::ACCEPTED);
        $this->assertNull($this->deliveryOf($order));
        $this->assertSame(FleetOffer::ORDER_REFUSED, $this->offer($order));
        // Placed under RIZQIM and accepted under it: theirs, and no news to them
        $order = $this->accepted();
        $this->assertSame(['store', 'own', 'released'], $this->turn($order));
        $this->assertSame([], $this->alerts($order));
        $this->assertArrayNotHasKey('fleet', $this->staffReads($order));
        // Chosen while a courier is asked: nobody after them
        $this->choose('rizqim');
        $this->travel(1)->seconds();
        $this->onShift();
        $order = $this->accepted();
        $this->assertSame($this->rizqim->id, $this->with($order));
        $this->choose($by);
        $this->no($this->rizqimPhone, $order);
        $this->assertSame(['store', 'own', 'released'], $this->turn($order));
        $this->assertSame(0, $this->live());
    }

    public function test_a_closed_zone_and_the_switch_end_a_search(): void
    {
        $this->work()->assertOk();
        app(FleetZones::class)->setOpen($this->zone, false);
        $this->assertSame(['store', 'nobody', 'released'], $this->turn($this->accepted()));
        app(FleetZones::class)->setOpen($this->zone, true);
        $order = $this->accepted();
        $this->assertSame('offered', $this->turn($order)[2]);
        config(['fleet.enabled' => false]);
        $this->later(5);
        $this->assertSame([['store', 'nobody', 'released'], 0], [$this->turn($order), $this->live()]);
    }

    // --- the debt

    public function test_a_store_at_its_debt_limit_brings_it_itself(): void
    {
        $this->work()->assertOk();
        $order = $this->newOrder(false, ['payment_owner' => 'STORE']);
        $this->store->forceFill(['credit_limit' => '50000.00', 'debt_balance' => '50000.00'])->save();
        $this->assertSame($this->rizqim->id, $this->with($this->moved($order, OrderStatus::ACCEPTED)), 'at the limit, not over it');
        $this->no($this->rizqimPhone, $order);
        $next = $this->onShift();
        $order = $this->newOrder(false, ['payment_owner' => 'STORE']);
        $this->store->forceFill(['debt_balance' => '50000.01'])->save();
        $this->moved($order, OrderStatus::ACCEPTED);
        $this->assertSame(['store', 'debt', 'released'], $this->turn($order));
        $this->assertSame([0, 1], [$this->live(), count($this->alerts($order))]);
        // What RIZQIM was paid for owes nobody anything
        $this->assertNotNull($this->with($this->accepted()));
        $this->assertNotEmpty($next);
    }

    // --- what goes on during it

    public function test_a_cancelled_order_ends_it(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted();
        $this->moved($order, OrderStatus::CANCELED);
        $this->assertSame([0, 'canceled'], [$this->live(), $this->turn($order)[2]]);
        $this->later(60);
        $this->assertSame([[], 'canceled'], [$this->alerts($order), $this->turn($order)[2]]);
    }

    public function test_money_that_went_back_ends_it_without_a_word(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted();
        $order->forceFill(['payment_status' => 'pending'])->save();
        $this->no($this->rizqimPhone, $order);
        $this->assertSame([0, [], 'store'], [$this->live(), $this->alerts($order), $this->turn($order)[0]]);
        $this->assertArrayNotHasKey('fleet', $this->staffReads($order));
    }

    /** An error of ours is no reason to refuse an order. */
    public function test_a_search_that_fails_leaves_the_acceptance(): void
    {
        $order = $this->newOrder();
        $this->mock(\App\Domain\Courier\Deliveries\DeliveryAdoption::class)->shouldReceive('adopt')->andThrow(new \RuntimeException('xato'));
        $this->app->forgetInstance(DeliveryChain::class);
        try {
            app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $this->otherOwner);
        } catch (OrderTransitionException) {
        }
        $order2 = $this->newOrder(true);
        app(OrderStatusService::class)->transition($order2, OrderStatus::ACCEPTED, $this->otherOwner);
        $this->assertSame('accepted', $order2->refresh()->status->value);
    }

    // --- what the store and the customer read

    /** @return array<string, mixed> */
    private function staffReads(Order $order, ?\App\Models\User $viewer = null): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $viewer ??= (int) $order->store_id === (int) $this->store->id ? $this->owner : $this->otherOwner;
        $list = $this->actingAs($viewer->fresh(), 'sanctum')->getJson('/api/v1/staff/orders?per_page=100')->assertOk()->json('data');
        $one = $this->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->json('data');
        $row = collect($list)->firstWhere('uuid', $order->uuid);
        $this->assertSame($one['fleet'] ?? null, $row['fleet'] ?? null, 'the list and the order say the same');

        return $one;
    }

    /** @return array<string, mixed> */
    private function customerReads(Order $order): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return collect($this->actingAs($this->customer->fresh(), 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data'))->firstWhere('uuid', $order->uuid);
    }

    #[DataProvider('stores')]
    public function test_the_line_on_the_order(bool $elsewhere): void
    {
        $this->work()->assertOk();
        $order = $this->newOrder($elsewhere);
        $this->assertArrayNotHasKey('fleet', $this->staffReads($order));
        $this->assertArrayNotHasKey('fleet', $this->customerReads($order));
        $price = $this->customerReads($order)['total_price'];
        $this->moved($order, OrderStatus::ACCEPTED);
        $this->assertSame(['state' => 'searching', 'text' => 'RIZQIM kuryeri qidirilmoqda', 'name' => null, 'phone' => null], $this->staffReads($order)['fleet']);
        $this->assertSame(['state' => 'searching', 'text' => 'Kuryer qidirilmoqda'], $this->customerReads($order)['fleet']);
        $this->yes($this->rizqimPhone, $order);
        $found = ['state' => 'found', 'text' => "RIZQIM kuryeri: Sardor Aliyev, {$this->rizqim->phone}", 'name' => 'Sardor Aliyev', 'phone' => $this->rizqim->phone];
        $this->assertSame($found, $this->staffReads($order)['fleet']);
        $this->assertSame(['state' => 'found', 'text' => 'Kuryer kelmoqda'], $this->customerReads($order)['fleet']);
        $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
        $this->assertSame([$found, false], [$this->staffReads($order)['fleet'], $this->staffReads($order)['can_send_out']]);
        $this->no($this->rizqimPhone, $order);
        $reads = $this->staffReads($order);
        $this->assertSame([['state' => 'yours', 'text' => "Kuryer topilmadi, o'zingiz yetkazing", 'name' => null, 'phone' => null], true], [$reads['fleet'], $reads['can_send_out']]);
        $this->assertNotEmpty($reads['customer']['phone'] ?? null);
        $this->assertSame(['state' => 'store', 'text' => "Buyurtmani restoran o'zi yetkazadi"], $this->customerReads($order)['fleet']);
        $this->assertSame($price, $this->customerReads($order)['total_price']);
        app(OrderStatusService::class)->transition($order, OrderStatus::ON_THE_WAY, $elsewhere ? $this->otherOwner : $this->owner, ['self_delivery' => true]);
        $this->assertArrayNotHasKey('fleet', $this->staffReads($order));
        $this->assertArrayNotHasKey('fleet', $this->customerReads($order));
    }

    /** Their name and phone go where the customer's go, and no further. */
    public function test_a_cook_reads_no_phone(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted();
        $this->yes($this->rizqimPhone, $order);
        $cook = $this->makeStaff(\App\Enums\UserRole::COOK, $this->branch, $this->store);
        $this->assertSame(['state' => 'found', 'text' => 'RIZQIM kuryeri', 'name' => null, 'phone' => null], $this->staffReads($order, $cook)['fleet']);
    }

    /** A change of the line alone, with the order's row as it was: the lists read with an ETag are new ones, and the screens hear of it. */
    public function test_the_screens_hear_of_it(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted();
        $tag = function (\App\Models\User $user, string $path) {
            $this->app['auth']->forgetGuards();
            $this->flushHeaders();

            return $this->actingAs($user->fresh(), 'sanctum')->getJson($path)->assertOk()->headers->get('ETag');
        };
        $read = fn () => [$tag($this->owner, '/api/v1/staff/orders'), $tag($this->customer, '/api/v1/orders')];
        $before = $read();
        $this->assertSame($before, $read());
        Event::fake([OrderStatusChangedBroadcast::class]);
        $this->yes($this->rizqimPhone, $order);
        $after = $read();
        $this->assertNotSame($before[0], $after[0]);
        $this->assertNotSame($before[1], $after[1]);
        Event::assertDispatched(OrderStatusChangedBroadcast::class);
        Event::fake([OrderStatusChangedBroadcast::class]);
        $this->no($this->rizqimPhone, $order);
        $this->assertNotSame($after[0], $read()[0]);
        Event::assertDispatched(OrderStatusChangedBroadcast::class);
    }

    public function test_the_bots_card_has_the_line_and_says_ready(): void
    {
        $this->work()->assertOk();
        $order = $this->moved($this->accepted(), OrderStatus::PREPARING);
        $card = function () use ($order) {
            [$text, $keyboard] = app(TelegramNotificationService::class)->buildMessageAndKeyboard($order->refresh());

            return [(string) $text, json_encode($keyboard, JSON_UNESCAPED_UNICODE)];
        };
        [$text, $buttons] = $card();
        // A message already sent is not drawn again when a courier is found: it says nothing that is untrue then
        $this->assertStringNotContainsString('qidirilmoqda', $text);
        $this->assertStringContainsString('RIZQIM kuryeri chaqirildi', $text);
        $this->assertStringContainsString('Tayyor', $buttons);
        $this->assertStringNotContainsString('Yetkazishga berish', $buttons);
        $this->yes($this->rizqimPhone, $order);
        $this->assertStringContainsString('Sardor Aliyev', $card()[0]);
        $this->no($this->rizqimPhone, $order);
        $this->assertStringContainsString('Kuryer topilmadi', $card()[0]);
    }

    /** While RIZQIM has it nobody of the store is told "no courier"; once it is theirs, once. */
    public function test_one_alert(): void
    {
        $this->work()->assertOk();
        $order = $this->accepted();
        $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
        $this->app['auth']->forgetGuards();
        app(\App\Services\Notifications\OrderAlertService::class)->statusChanged($order->refresh(), 'ready');
        $this->assertSame([], $this->alerts($order));
        $this->later(40);
        $alerts = $this->alerts($order);
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString("o'zingiz yetkazing", $alerts[0]);
        $this->assertStringContainsString((string) $this->customer->phone, $alerts[0]);
        $this->travel(6)->minutes();
        dispatch_sync(new ReadyWaitingJob());
        $this->assertCount(1, $this->alerts($order), 'it was ready when they were told');
    }

    /** "KURYER KECHIKMOQDA" is of the store's own couriers: of RIZQIM's the store hears once, when the order is its own. */
    #[DataProvider('stores')]
    public function test_the_stores_check_of_late_couriers_is_not_theirs(bool $elsewhere): void
    {
        $this->work()->assertOk();
        $this->makeStaff(\App\Enums\UserRole::MANAGER, $elsewhere ? null : $this->branch, $elsewhere ? $this->other : $this->store)
            ->forceFill(['telegram_id' => '7003', 'branch_id' => ($order = $this->accepted($elsewhere))->branch_id])->save();
        $this->yes($this->rizqimPhone, $order);
        $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
        $this->travel(16)->minutes();
        dispatch_sync(new \App\Jobs\CheckUnacceptedAssignmentsJob());
        $this->assertCount(0, Http::recorded(fn ($request) => str_contains((string) ($request['text'] ?? ''), 'KECHIKMOQDA')));
    }

    /** The staff were not told "ready" while RIZQIM had it: they are, once it is theirs without another word. */
    public function test_the_ready_alert_comes_back_with_the_order(): void
    {
        foreach (['switch', 'own', 'not ready'] as $how) {
            config(['fleet.enabled' => true]);
            $this->choose('rizqim');
            $phone = $this->onShift();
            $order = $this->accepted();
            if ($how === 'switch') {
                $this->yes($phone, $order);
            }
            $this->moved($order, OrderStatus::PREPARING, ...($how === 'not ready' ? [] : [OrderStatus::READY]));
            app(\App\Services\Notifications\OrderAlertService::class)->statusChanged($order->refresh(), 'ready');
            $said = fn () => Http::recorded(fn ($request) => str_contains((string) ($request['text'] ?? ''), 'Buyurtma tayyor') && str_contains((string) $request['text'], (string) $order->short_code) && (string) $request['chat_id'] === '7001')->count();
            $this->assertSame(0, $said(), $how);
            $how === 'switch' ? config(['fleet.enabled' => false]) : $this->choose('store');
            $this->later(41);
            $this->assertSame(['store', 'released', null], [$this->turn($order)[0], $this->turn($order)[2], $order->refresh()->courier_id], $how);
            $this->assertSame($how === 'not ready' ? 0 : 1, $said(), $how);
            // And, as of any order that nobody has taken, once more after its five minutes: the first word may have gone to the couriers alone
            $waits = fn () => count(preg_grep('/kutib qoldi/', $this->alerts($order)) ?: []);
            dispatch_sync(new ReadyWaitingJob());
            $this->assertSame(0, $waits(), $how);
            $this->travel(6)->minutes();
            dispatch_sync(new ReadyWaitingJob());
            dispatch_sync(new ReadyWaitingJob());
            $this->assertSame($how === 'not ready' ? [0, 0] : [1, 1], [$said(), $waits()], $how);
            FleetShift::query()->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'manual']);
        }
    }

    // --- off

    public function test_off_nothing_is_begun_and_nothing_asked(): void
    {
        $this->work()->assertOk();
        $asked = [];
        config(['fleet.enabled' => false]);
        DB::listen(function ($query) use (&$asked) {
            if (preg_match('/fleet_|current_provider|"deliveries"/', $query->sql) === 1) {
                $asked[] = $query->sql;
            }
        });
        $order = $this->newOrder(true);
        app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $this->otherOwner);
        $this->assertCount(1, $asked, 'FleetAssignments::tracks, as before: ' . implode("\n", $asked));
        $asked = [];
        $this->staffReads($order);
        $this->assertArrayNotHasKey('fleet', $this->customerReads($order));
        $this->assertSame([], array_filter($asked, fn (string $sql) => !str_contains($sql, 'delivery_has_code')));
    }

    /** @return list<string> what was sent to the staff of the order's store about "bring it yourself" or "nobody took it" */
    private function alerts(Order $order): array
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage') && in_array((string) $request['chat_id'], ['7001', '7002'], true) && str_contains((string) $request['text'], (string) $order->short_code)
            && preg_match("/yetkazing|yetkazmang|kutib qoldi|kuryer yo'q/", (string) $request['text']) === 1)->map(fn (array $pair) => (string) $pair[0]['text'])->values()->all();
    }
}
