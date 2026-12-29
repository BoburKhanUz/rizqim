<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Admin\System\FeatureFlagAdmin;
use App\Services\Auth\DeviceService;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review of K1-S2, M2 and minor 1: every way a person's sessions end. In a store with the courier app what the courier had
 * not picked up goes back (what they had accepted only by an act of the staff); in a store that has switched it off the orders stay with the courier, as they always did, and only
 * the shift left over from the app ends. Whoever is no store's staff costs not one query more.
 */
class CourierSignOutTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function ways(): array
    {
        return array_combine($ways = ['logout', 'logout-all', 'login phone', 'block', 'close sessions', 'device', 'removed'], array_map(fn (string $way) => [$way], $ways));
    }

    /** @param array{device: \App\Models\Device, token: string, user: User} $phone */
    private function leave(string $way, array $phone): void
    {
        $user = $phone['user']->refresh();
        $this->app['auth']->forgetGuards();
        match ($way) {
            'logout', 'logout-all' => $this->withToken($phone['token'])->postJson("/api/v1/auth/{$way}")->assertOk(),
            'login phone' => $this->anotherLoginPhone($user),
            'block' => app(UserBlocking::class)->block($user, $this->owner, 'Sinov'),
            'close sessions' => app(UserBlocking::class)->closeSessions($user),
            'device' => app(DeviceService::class)->revoke($phone['device']->refresh(), $this->owner),
            'own device' => app(DeviceService::class)->revoke($phone['device']->refresh(), $user),
            'removed' => $this->withoutToken()->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$user->id}")->assertOk(),
        };
    }

    /** The owner puts another login phone on the employee (the employee form): their sessions end with the old number. */
    private function anotherLoginPhone(User $user): void
    {
        $user->forceFill(['phone' => '+998901110001', 'phone_verified_at' => null])->save();
        $user->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
        app(StaffPhoneLoginService::class)->vouch($user, '+998901110002');
    }

    /** @return list<array<string, mixed>> everything the database says of these orders */
    private function rows(Order ...$orders): array
    {
        return array_map(fn (Order $order) => [
            (array) DB::table('orders')->where('id', $order->id)->first(),
            DB::table('order_assignments')->where('order_id', $order->id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('order_status_histories')->where('order_id', $order->id)->count(),
        ], $orders);
    }

    #[DataProvider('ways')]
    public function test_with_the_app_switched_off_the_orders_stay_with_the_courier_and_the_shift_ends(string $way): void
    {
        $this->setUpCourierApp();
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $out = $this->bring($phone, $this->assigned(), 'picked_up');
        $accepted = $this->bring($phone, $this->assigned(), 'accepted');
        $offered = $this->assigned();
        app(FeatureFlagAdmin::class)->set($this->store, Features::COURIER_APP, false);
        $this->assertTrue($this->shiftOf($this->courier)->isOpen(), 'food is out: the shift waits');
        $this->setUpMessages();
        $phone['device']->forceFill(['push_token' => 'token-of-the-phone'])->save();
        $told = $this->notifier();
        $orders = [$out->order, $accepted->order, $offered->order];
        $state = 'picked_up';
        if ($way === 'removed') {
            // K2 (I-13): not with the store's food, whatever the flag says; once its order is over the old way, as ever
            $before = $this->rows(...$orders);
            $this->withoutToken()->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->courier->id}")->assertStatus(409)->assertJsonPath('data.reason', 'courier_has_cash');
            $this->assertSame([$before, true, $this->store->id], [$this->rows(...$orders), $this->shiftOf($this->courier)->isOpen(), $this->courier->refresh()->store_id]);
            DB::table('orders')->where('id', $out->order_id)->update(['status' => OrderStatus::DELIVERED->value]);
            $state = 'delivered';
        }
        $before = $this->rows(...$orders);
        $this->travel(1)->minutes();

        $this->leave($way, $phone);

        $this->assertSame($before, $this->rows(...$orders));
        $this->assertSame([$state, 'accepted', 'offered'], [$out->refresh()->state->value, $accepted->refresh()->state->value, $offered->refresh()->state->value]);
        $shift = $this->shiftOf($this->courier);
        $this->assertSame(['signed_out', false], [$shift->end_reason?->value, $shift->needs_reassign]);
        $this->assertNull(app(ShiftKey::class)->get($shift->id));
        // Nobody is told anything the old way did not tell, but that the cash of the food they held is on nobody's account
        $this->assertSame($way === 'removed' ? ["syncIssue:{$out->id}:cash_unsettled"] : [], $told->getArrayCopy());
        $this->assertCount(0, $this->fcmRequests());
        $this->assertSame([], $this->telegram('sendMessage'));
    }

    /** The switch went off behind the panel's back (or while the app was on for the shift): the shift is still open. */
    public function test_a_shift_the_switch_did_not_see_ends_without_a_hand_back(): void
    {
        $this->setUpCourierApp();
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $waiting = $this->bring($phone, $this->assigned(), 'accepted');
        $this->courierApp(false);
        $before = $this->rows($waiting->order);
        $this->leave('block', $phone);
        $this->assertSame($before, $this->rows($waiting->order));
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
    }

    /** @return array<string, array{string}> without the plain sign-out (CourierSessionEndTest) */
    public static function forcedWays(): array
    {
        return array_diff_key(self::ways(), ['logout' => true]);
    }

    #[DataProvider('forcedWays')]
    public function test_with_the_app_what_was_not_picked_up_goes_back(string $way): void
    {
        $this->setUpCourierApp();
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $offered = $this->assigned();
        if ($way !== 'removed') {
            $this->leave($way, $phone);
            $this->assertSame([OrderStatus::READY, null], [$offered->order->refresh()->status, $offered->order->courier_id]);
        } else {
            $this->setStatus($offered->order, $this->owner, 'canceled')->assertOk();
            $this->leave($way, $phone);
        }
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
    }

    /** @return array<string, array{string, bool}> the staff's act, and whether the courier's sessions were over before it */
    public static function staffActs(): array
    {
        $acts = [];
        foreach (['block', 'close sessions', 'device'] as $act) {
            $acts += [$act => [$act, false], "{$act} after a sign-out" => [$act, true]];
        }

        return $acts;
    }

    /** Somebody of the store decided: the accepted orders go back too, also when the shift only waited since a sign-out. */
    #[DataProvider('staffActs')]
    public function test_an_act_of_the_staff_takes_the_accepted_orders_back(string $act, bool $signedOut): void
    {
        $this->setUpCourierApp();
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $accepted = $this->bring($phone, $this->assigned(), 'accepted');
        $told = $this->notifier();
        if ($signedOut) {
            $this->leave('logout', $phone);
            $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);
        }
        $this->leave($act, $phone);

        $this->assertSame([OrderStatus::READY, null], [$accepted->order->refresh()->status, $accepted->order->courier_id]);
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        $this->assertSame(1, count(array_keys($told->getArrayCopy(), "shiftEnded:{$this->courier->id}:signed_out", true)));
        $this->assertSame($signedOut ? 1 : 0, count(array_keys($told->getArrayCopy(), "needsReassign:{$this->courier->id}", true)));
    }

    /** @return array<string, array{string}> the courier's own, and an act of the staff that says nothing of orders (another number for the sign-in) */
    public static function ownActs(): array
    {
        return ['logout' => ['logout'], 'logout-all' => ['logout-all'], 'own device' => ['own device'], 'login phone' => ['login phone']];
    }

    #[DataProvider('ownActs')]
    public function test_an_act_that_decides_nothing_of_the_orders_leaves_the_accepted_ones(string $act): void
    {
        $this->setUpCourierApp();
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $accepted = $this->bring($phone, $this->assigned(), 'accepted');
        $offered = $this->assigned();
        $this->leave($act, $phone);

        $this->assertSame(['accepted', $this->courier->id], [$accepted->refresh()->state->value, $accepted->courier_id]);
        $this->assertSame([OrderStatus::READY, null], [$offered->order->refresh()->status, $offered->order->courier_id]);
        $this->assertSame([true, true], [$this->shiftOf($this->courier)->isOpen(), $this->shiftOf($this->courier)->needs_reassign]);
    }

    /** @return list<string> the courier app's reads and the flag's, of $work */
    private function extra(\Closure $work): array
    {
        $seen = [];
        $on = true;
        DB::listen(function ($query) use (&$seen, &$on) {
            // The order list itself says which orders have a code: a part of a query is no query more
            if ($on && !str_contains($query->sql, 'from "orders"') && preg_match('/from "(features|courier_shifts|deliveries|courier_settings)"/', $query->sql, $match)) {
                $seen[] = $match[1];
            }
        });
        $this->app->forgetScopedInstances();
        $work();
        $on = false;

        return $seen;
    }

    public function test_whoever_is_no_stores_staff_costs_no_query_more(): void
    {
        $this->setUpLifecycleStore();
        config(['courier.confirmation.code_key' => 'test-only']);
        foreach ([OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY, OrderStatus::READY] as $status) {
            $this->deliveryOrder($status, ['courier_id' => $this->courier->id]);
        }
        $customer = $this->customer;
        $list = fn () => $this->actingAs($customer->refresh(), 'sanctum')->getJson('/api/v1/orders')->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame([], $this->extra($list));
        $this->assertSame([], $this->extra(fn () => $this->actingAs($customer, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()));
        foreach ([
            'logout-all' => fn (User $user) => app(TokenService::class)->revokeAllForUser($user),
            'login phone' => fn (User $user) => app(TokenService::class)->revokeAppSessions($user),
            'close sessions' => fn (User $user) => app(UserBlocking::class)->closeSessions($user),
            'block' => fn (User $user) => app(UserBlocking::class)->block($user, $this->owner, 'Sinov'),
        ] as $way => $work) {
            $this->assertSame([], $this->extra(fn () => $work($customer->refresh())), $way);
        }
    }

    #[DataProvider('ways')]
    public function test_staff_of_a_store_without_the_app_cost_one_read_of_the_flag_at_most(string $way): void
    {
        $this->setUpLifecycleStore();
        $phone = $this->phone($this->courier);
        $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $read = array_count_values($this->extra(fn () => $this->leave($way, $phone)));
        $this->assertLessThanOrEqual(1, $read['features'] ?? 0);
        $this->assertLessThanOrEqual(1, $read['courier_shifts'] ?? 0);
        // K2 (I-13): whoever is taken off the staff is asked for the store's money first, whatever its flag says: one read
        $this->assertSame($way === 'removed' ? 1 : 0, $read['deliveries'] ?? 0);

        // And with a shift the app left behind, still once
        $cook = $this->makeStaff(UserRole::COURIER, $this->branch);
        $next = $this->phone($cook);
        CourierShift::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $cook->id, 'device_id' => $next['device']->id, 'started_at' => now()]);
        $read = array_count_values($this->extra(fn () => $this->leave($way, $next)));
        $this->assertSame(1, $read['features'] ?? 0);
        $this->assertSame('signed_out', $this->shiftOf($cook)->end_reason?->value);
    }
}
