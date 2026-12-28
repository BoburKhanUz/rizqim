<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Confirmation\HandoverCode;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Models\User;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md Z4, Z5): the customer's code at the door, in the app and in the Mini App.
 */
class CourierConfirmationTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->setUpCourierApp(['confirmation' => 'code']);
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    private function code(Delivery $delivery): string
    {
        return (string) app(DeliveryConfirmation::class)->codeFor($delivery->order);
    }

    private function wrong(Delivery $delivery): string
    {
        return $this->code($delivery) === '0000' ? '1111' : '0000';
    }

    private function complete(Delivery $delivery, ?string $code, ?User $actor = null): string
    {
        try {
            app(HandoverCode::class)->complete($delivery->order->refresh(), $actor ?? $this->courier, $code);

            return 'ok';
        } catch (OrderTransitionException $e) {
            return "{$e->status}:{$e->reason}" . (isset($e->data['attempts_left']) ? ":{$e->data['attempts_left']}" : '');
        }
    }

    public function test_the_code_is_the_orders_own_and_is_stored_nowhere(): void
    {
        $delivery = $this->assigned();
        $other = $this->assigned();
        $code = $this->code($delivery);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $this->assertSame($code, $this->code($delivery));
        config(['courier.confirmation.code_key' => 'another-test-only']);
        $changed = [$this->code($delivery), $this->code($other)];
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->assertNotSame([$code, $this->code($other)], $changed);

        $this->bring($this->phone, $delivery, 'at_customer');
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery, ['code' => $code])['status']);
        $this->assertSame('code_ok', $delivery->refresh()->confirm_result?->value);
        $this->assertNull(app(DeliveryConfirmation::class)->codeFor($delivery->order), 'over');
        foreach (['deliveries' => ['confirm_mode', 'confirm_result', 'code_attempts'], 'courier_ops' => ['result_data', 'reason'], 'delivery_events' => ['payload']] as $table => $columns) {
            $this->assertStringNotContainsString("\"{$code}\"", (string) DB::table($table)->get($columns)->toJson(), $table);
        }
    }

    public function test_online_a_missing_or_wrong_code_is_refused_and_counted(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $refused = fn (string $reason, array $result) => CourierContract::assertMatches("courier.sync.result.rejected.{$reason}", ['success' => true, 'message' => 'OK', 'data' => ['results' => [$result], 'rev' => '1', 'server_time' => '']]);

        $missing = $this->act($this->phone, 'delivered', $delivery);
        $refused('confirmation_required', $missing);
        $this->assertSame(['confirmation_required', 5], [$missing['reason'], $missing['delivery']['code_attempts_left']]);
        $wrong = $this->act($this->phone, 'delivered', $delivery, ['code' => $this->wrong($delivery)]);
        $refused('code_invalid', $wrong);
        $this->assertSame(['code_invalid', ['attempts_left' => 4], 4], [$wrong['reason'], $wrong['data'], $wrong['delivery']['code_attempts_left']]);
        $this->assertSame(OrderStatus::ON_THE_WAY, $delivery->order->refresh()->status);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery, ['code' => $this->code($delivery)])['status']);
    }

    /**
     * One counter for the app and the Mini App (HandoverCode is what POST /orders/{uuid}/complete calls): the fifth wrong
     * code locks both, for the right code too. The staff still can.
     */
    public function test_five_wrong_codes_from_both_paths_lock_the_code(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $wrong = $this->wrong($delivery);
        $this->assertSame('422:confirmation_required', $this->complete($delivery, null));
        $this->assertSame('422:code_invalid:4', $this->complete($delivery, $wrong));
        $this->assertSame(['attempts_left' => 3], $this->act($this->phone, 'delivered', $delivery, ['code' => $wrong])['data']);
        $this->assertSame('422:code_invalid:2', $this->complete($delivery, $wrong));
        $this->assertSame(['attempts_left' => 1], $this->act($this->phone, 'delivered', $delivery, ['code' => $wrong])['data']);
        $this->assertSame('422:code_locked', $this->complete($delivery, $wrong));

        $locked = $this->act($this->phone, 'delivered', $delivery, ['code' => $this->code($delivery)]);
        CourierContract::assertMatches('courier.sync.result.rejected.code_locked', ['success' => true, 'message' => 'OK', 'data' => ['results' => [$locked], 'rev' => '1', 'server_time' => '']]);
        $this->assertSame(['code_locked', null, 0], [$locked['reason'], $locked['data'], $locked['delivery']['code_attempts_left']]);
        $this->assertSame('422:code_locked', $this->complete($delivery, $this->code($delivery)));
        $this->assertSame(5, $delivery->refresh()->code_attempts);
        $this->assertSame(5, count(array_keys($this->events($delivery), 'code_rejected', true)));

        $this->setStatus($delivery->order, $this->manager, 'delivered')->assertOk();
        $this->assertSame('override', $delivery->refresh()->confirm_result?->value);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'delivery.confirmed_without_code')->where('user_id', $this->manager->id)->count());
    }

    /**
     * Z5: offline the food is with the customer already.
     */
    public function test_offline_a_wrong_missing_or_locked_code_is_applied_and_marked(): void
    {
        foreach (['wrong', 'missing', 'locked'] as $case) {
            $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
            if ($case === 'locked') {
                $delivery->update(['code_attempts' => 5]);
            }
            $answer = $this->sync($this->phone, [$this->op('delivered', $delivery, $case === 'missing' ? [] : ['code' => $this->wrong($delivery)], null, true)]);
            CourierContract::assertMatches('courier.sync.offline_no_code', $answer->json());
            $this->assertSame(['applied', true], [$answer->json('data.results.0.status'), $answer->json('data.results.0.delivery.flags.disputed')], $case);
            $this->assertSame(['delivered', 'code_mismatch', true], [$delivery->refresh()->state->value, $delivery->confirm_result?->value, $delivery->disputed]);
            $this->assertSame(['code_mismatch:delivered'], $this->issues($delivery));
            $this->assertSame(OrderStatus::DELIVERED, $delivery->order->refresh()->status);
        }
        $right = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->act($this->phone, 'delivered', $right, ['code' => $this->code($right)], null, true);
        $this->assertSame(['code_ok', false], [$right->refresh()->confirm_result?->value, $right->disputed]);
    }

    /**
     * The routes that know no code (the status button, Telegram's "yetkazdim") do not go around it, nor does /complete without one.
     */
    public function test_the_courier_does_not_go_around_the_code(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $refused = $this->setStatus($delivery->order, $this->courier, 'delivered')->assertStatus(409);
        $this->assertSame(['confirmation_required', "Kodni ilova yoki Mini App'da kiriting."], [$refused->json('data.reason'), $refused->json('message')]);
        // /complete takes the code (K1-S2: 7.3), and asks for it
        $refused = $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$delivery->order->uuid}/complete")->assertStatus(422);
        $this->assertSame(['reason' => 'confirmation_required'], $refused->json('data'));
        $this->assertSame('on_the_way', $delivery->order->refresh()->status->value);
        // Standing in as the courier an owner needs the code too
        $own = $this->assigned($this->owner);
        $this->setStatus($own->order, $this->owner, 'on_the_way')->assertOk();
        $this->setStatus($own->order, $this->owner, 'delivered')->assertStatus(409);
        $this->assertSame('ok', $this->complete($own, $this->code($own), $this->owner));
        $this->assertSame('code_ok', $own->refresh()->confirm_result?->value);
    }

    /** A store that changes its setting changes the next deliveries; a new courier starts with five tries. */
    public function test_the_mode_is_the_deliverys_and_the_counter_the_couriers(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->act($this->phone, 'delivered', $delivery, ['code' => $this->wrong($delivery)]);
        $this->settings(['confirmation' => 'none']);
        $this->assertSame('confirmation_required', $this->act($this->phone, 'delivered', $delivery)['reason']);
        $this->assertSame('none', $this->assigned()->confirm_mode->value);

        $colleague = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch);
        $this->statuses()->transition($delivery->order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $colleague->id, 'reassign_on_the_way' => true]);
        $this->assertSame([0, 'code'], [$delivery->refresh()->code_attempts, $delivery->confirm_mode->value]);
    }

    /**
     * Two couriers and offers that run out: the order goes round by itself, nobody of the staff in between, and brings no new
     * tries. The staff who give it to somebody else do, and the journal says who.
     */
    public function test_only_the_staff_give_new_tries_not_an_order_that_goes_on_by_itself(): void
    {
        $colleague = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->startShift($this->phone($colleague))->assertOk();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'courier_assigned'])->assertOk();
        $delivery = $this->deliveryOf($order);
        $this->assertSame('offered', $delivery->state->value);
        $holder = $delivery->courier_id === $colleague->id ? $colleague : $this->courier;
        foreach (range(1, 5) as $try) {
            $this->complete($delivery, $this->wrong($delivery), $holder);
        }
        $this->assertSame(5, $delivery->refresh()->code_attempts);

        $this->travel(10)->minutes();
        $this->artisan('courier:offers-expire')->assertSuccessful();

        $next = $holder->is($colleague) ? $this->courier : $colleague;
        $this->assertSame([$next->id, 'offered', 5], [$delivery->refresh()->courier_id, $delivery->state->value, $delivery->code_attempts]);
        $this->assertSame('422:code_locked', $this->complete($delivery, $this->code($delivery), $next));

        $this->assign($order->refresh(), $holder);
        $this->assertSame([$holder->id, 0], [$delivery->refresh()->courier_id, $delivery->code_attempts]);
        $this->assertSame($this->manager->id, (int) DB::table('delivery_events')->where('delivery_id', $delivery->id)->where('type', 'reassigned')->latest('id')->value('actor_id'));
    }

    /** Without a key on the server no code can be shown: nobody is asked for one. */
    public function test_a_server_without_a_key_asks_for_no_code(): void
    {
        foreach ([null, ''] as $key) {
            config(['courier.confirmation.code_key' => $key]);
            $delivery = $this->assigned();
            $this->assertSame('none', $delivery->confirm_mode->value);
            $this->assertNull(app(DeliveryConfirmation::class)->codeFor($delivery->order));
            $this->assertSame('none', $this->api($this->phone, 'GET', 'me')->json('data.settings.confirmation'));
            $this->bring($this->phone, $delivery, 'at_customer');
            $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);
            $this->travel(1)->seconds();
        }
    }

    public function test_with_the_flag_off_complete_asks_nothing(): void
    {
        $this->courierApp(false);
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->assertTrue(app(HandoverCode::class)->complete($order->refresh(), $this->courier, null)->changed);
        $this->assertSame(0, Delivery::query()->count());
        $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
    }
}
