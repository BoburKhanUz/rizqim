<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Features\Features;
use App\Jobs\SendTelegramRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\System\FeatureFlagAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Feature\AdminSystem\AdminSystemFixtures;
use Tests\TestCase;

/**
 * Phase 7, K2-S7 (docs/PHASE7_K2_PLAN.md section 5, question 1, and I-12): the control centre switches a store's courier app off
 * only when the cash of its couriers is settled, or by force; the balances then stay as they are. On again, the deliveries
 * catch up with their orders and what nobody saw is left to a person.
 */
class CourierAppSwitchTest extends TestCase
{
    use AdminSystemFixtures;
    use CourierAppFixtures;
    use OpenCashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->useCashBook();
        config(['services.telegram.bot_token' => '123456:switch-test-token']);
        $this->owner->forceFill(['telegram_id' => '900100'])->save();
        $this->store->update(['telegram_admin_chat_id' => '-100500']);
        $this->courier->update(['name' => 'Karimov Sardor']);
    }

    private function switch(bool $active, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->adminJson('PUT', "/system/feature-flags/courier_app/stores/{$this->store->id}", $this->superToken(), $body + ['active' => $active, 'reason' => 'Pilot tugadi']);
    }

    private function isOn(): bool
    {
        Feature::flushCache();

        return Feature::for($this->store)->active(Features::COURIER_APP);
    }

    /** @return array<string, string> */
    private function balances(): array
    {
        return DB::table('courier_cash_accounts')->orderBy('id')->pluck('balance', 'courier_id')->all();
    }

    /** @return list<array{chat: string, text: string}> */
    private function sent(): array
    {
        return Bus::dispatched(SendTelegramRequest::class)->map(fn (SendTelegramRequest $job) => ['chat' => (string) $job->params['chat_id'], 'text' => (string) ($job->params['text'] ?? '')])->values()->all();
    }

    public function test_the_app_is_not_switched_off_while_a_balance_is_open(): void
    {
        $owed = $this->makeStaff(UserRole::COURIER, $this->branch);
        $even = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->balance($this->courier, '70000.00');
        $this->balance($owed, '-15000.00');
        $this->balance($even, '0.00');
        // Blocked, or gone from the staff: the money is the store's all the same
        $this->courier->forceFill(['blocked_at' => now()])->save();
        $this->startShift($this->phone($owed))->assertOk();
        Bus::fake([SendTelegramRequest::class]);

        $refused = $this->switch(false)->assertStatus(409)->assertJsonPath('code', 'courier_cash_outstanding')->assertJsonPath('data.reason', 'courier_cash_outstanding');
        $this->assertSame([
            ['courier_id' => (int) $this->courier->id, 'name' => 'Karimov Sardor', 'balance' => '70000.00', 'held' => '0.00'],
            ['courier_id' => (int) $owed->id, 'name' => $owed->name, 'balance' => '-15000.00', 'held' => '0.00'],
        ], $refused->json('data.couriers'));
        $this->assertStringContainsString('2 ta kuryer', $refused->json('message'));
        // Nothing happened: the app is on, the shift goes on, nobody was told, nothing is in the audit
        $this->assertTrue($this->isOn());
        $this->assertTrue($this->shiftOf($owed)->isOpen());
        $this->assertSame([], $this->sent());
        $this->assertSame(0, AuditLog::where('action', 'admin.system.feature_flag_set')->count());
        // `force` needs its reason like everything here
        $this->switch(false, ['force' => true, 'reason' => ''])->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->balance($this->courier, '0.00');
        $this->balance($owed, '0.00');
        $this->switch(false)->assertOk()->assertJsonPath('data.flags.courier_app.active', false);
        $this->assertFalse($this->isOn());
        $this->assertFalse($this->shiftOf($owed)->isOpen());
        $this->assertArrayNotHasKey('forced', AuditLog::where('action', 'admin.system.feature_flag_set')->sole()->payload_json);
        $this->assertSame([], $this->sent());
    }

    public function test_forced_with_a_reason_the_owner_gets_the_list_and_the_sums_stay(): void
    {
        $owed = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->balance($this->courier, '70000.00');
        $this->balance($owed, '-15000.00');
        $before = $this->balances();
        Bus::fake([SendTelegramRequest::class]);

        $this->switch(false, ['force' => true, 'reason' => 'Ilovada xato, shoshilinch'])->assertOk()
            ->assertJsonPath('data.courier_app', ['live_deliveries' => 0, 'open_shifts' => 0, 'cash_outstanding' => 2]);
        $this->assertFalse($this->isOn());

        $audit = AuditLog::where('action', 'admin.system.feature_flag_set')->sole();
        $this->assertSame([true, 'Ilovada xato, shoshilinch', [
            ['courier_id' => (int) $this->courier->id, 'balance' => '70000.00', 'held' => '0.00'],
            ['courier_id' => (int) $owed->id, 'balance' => '-15000.00', 'held' => '0.00'],
        ]], [$audit->payload_json['forced'], $audit->payload_json['reason'], $audit->payload_json['courier_cash']]);

        // The owner, and not the store's group chat
        $sent = $this->sent();
        $this->assertSame(['900100'], array_column($sent, 'chat'));
        $this->assertStringContainsString("Karimov Sardor: kuryer restoranga 70 000 so'm qarz", $sent[0]['text']);
        $this->assertStringContainsString("{$owed->name}: restoran kuryerga 15 000 so'm qarz", $sent[0]['text']);

        // Off already: pressing again neither refuses nor tells again
        $this->switch(false)->assertOk();
        $this->assertCount(1, $this->sent());

        // Frozen: an order goes through the old way with cash, the reconcile and the switch back write nothing to the accounts
        $order = $this->assign($this->deliveryOrder(\App\Enums\OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->setStatus($order, $this->courier, 'delivered')->assertOk();
        $this->artisan("courier:reconcile {$this->store->id} --apply")->expectsOutputToContain("cash not settled, left as it is: courier {$this->courier->id}, balance 70000.00, held 0.00")->assertSuccessful();
        $this->assertSame($before, $this->balances());
        $this->switch(true)->assertOk()->assertJsonPath('data.courier_app.cash_outstanding', 2);
        $this->assertSame($before, $this->balances());
        $this->assertSame(0, DB::table('courier_cash_entries')->count());
    }

    public function test_back_to_the_defaults_is_the_same_switch(): void
    {
        $this->balance($this->courier, '70000.00');
        $reset = fn (array $body = []) => $this->adminJson('DELETE', "/system/feature-flags/stores/{$this->store->id}", $this->superToken(), $body + ['reason' => 'Pilot tugadi']);

        $reset()->assertStatus(409)->assertJsonPath('code', 'courier_cash_outstanding')->assertJsonPath('data.couriers.0.balance', '70000.00');
        $this->assertTrue($this->isOn());
        $reset(['force' => true])->assertOk();
        $this->assertFalse($this->isOn());
        $audit = AuditLog::where('action', 'admin.system.feature_flags_reset')->sole();
        $this->assertSame([true, [Features::COURIER_APP]], [$audit->payload_json['forced'], $audit->payload_json['flags']]);
    }

    public function test_another_flag_and_another_store_are_not_held_by_it(): void
    {
        $this->balance($this->courier, '70000.00');
        $neighbour = $this->makeStore('Neighbour');
        $this->courierApp(true, $neighbour);
        $flags = app(FeatureFlagAdmin::class);
        $this->assertSame(['before' => true, 'cash' => []], $flags->set($neighbour, Features::COURIER_APP, false));
        Feature::for($this->store)->activate(Features::NEW_CHECKOUT_COPY);
        $this->assertSame(['before' => true, 'cash' => []], $flags->set($this->store, Features::NEW_CHECKOUT_COPY, false));
    }

    /** Food on the way holds nothing up (K1); the cash of a delivered order that is not booked yet does. */
    public function test_goods_on_the_way_do_not_refuse_and_cash_not_booked_yet_does(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $flags = app(FeatureFlagAdmin::class);
        $this->assertSame(0, $flags->storeRows([$this->store])[0]['courier_app']['cash_outstanding']);
        $this->assertSame([], $flags->set($this->store, Features::COURIER_APP, false)['cash']);
        $flags->set($this->store, Features::COURIER_APP, true);

        Delivery::query()->whereKey($delivery->id)->update(['state' => 'delivered', 'cash_held_by' => null, 'cash_held_amount' => null, 'completed_at' => now(), 'ended_at' => now(), 'cash_booking' => 'due']);
        $this->assertSame(1, $flags->storeRows([$this->store])[0]['courier_app']['cash_outstanding']);
        // It is a debt, not goods in hand (CourierCashBook::outstanding)
        $this->switch(false)->assertStatus(409)->assertJsonPath('data.couriers.0.balance', (string) $delivery->cash_to_collect)->assertJsonPath('data.couriers.0.held', '0.00');
        $this->assertTrue($this->isOn());
    }

    /**
     * I-12: an order that was picked up with the app and delivered the old way while it was off. On again, its row says so:
     * the cash is a person's to decide, no balance moves; a row from before the couriers' cash was kept says nothing.
     */
    public function test_on_again_what_was_delivered_unseen_waits_for_a_person(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $old = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->setStatus($old->order, $this->owner, 'delivered')->assertOk();
        Delivery::query()->whereKey($old->id)->update(['cash_booking' => null, 'cash_booked_at' => null]);
        DB::table('courier_cash_accounts')->delete();
        $unseen = $this->bring($phone, $this->assigned(), 'picked_up');
        $under = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->balance($this->courier, '40000.00');

        $this->switch(false, ['force' => true])->assertOk();
        $this->setStatus($unseen->order->refresh(), $this->owner, 'delivered')->assertOk();
        $this->assertSame('picked_up', $unseen->refresh()->state->value, 'nobody follows it while the app is off');
        $this->switch(true)->assertOk();

        $this->assertSame(['delivered', 'review', null], [$unseen->refresh()->state->value, $unseen->cash_booking?->value, $unseen->cash_held_by]);
        $this->assertSame(['cash_unsettled:delivered'], $this->issues($unseen));
        $this->assertSame(['picked_up', null, (int) $this->courier->id], [$under->refresh()->state->value, $under->cash_booking, $under->cash_held_by], 'still on its way');
        $this->assertSame([null, []], [$old->refresh()->cash_booking, $this->issues($old)]);
        $this->assertSame([$this->courier->id => '40000.00'], $this->balances());
        // Once: the next switch on finds nothing to say
        $this->switch(true)->assertOk();
        $this->assertCount(1, $this->issues($unseen));
    }

    public function test_a_row_that_cannot_catch_up_does_not_keep_the_app_off(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        [$broken, $fine] = [$this->bring($phone, $this->assigned(), 'picked_up'), $this->bring($phone, $this->assigned(), 'picked_up')];
        $this->courierApp(false);
        foreach ([$broken, $fine] as $delivery) {
            $this->setStatus($delivery->order->refresh(), $this->owner, 'delivered')->assertOk();
        }
        Delivery::updating(fn (Delivery $delivery) => $delivery->id === $broken->id ? throw new \RuntimeException('broken row') : null);

        $this->switch(true)->assertOk();
        $this->assertTrue($this->isOn());
        $this->assertSame(['picked_up', 'delivered'], [$broken->refresh()->state->value, $fine->refresh()->state->value]);
    }

    public function test_the_list_counts_for_each_store_of_the_page(): void
    {
        $this->balance($this->courier, '70000.00');
        $left = $this->makeStore('Left');
        $person = User::create(['name' => 'Ketgan', 'telegram_id' => '900900']);
        $this->balance($person, '-1000.00', $left->id);
        $never = $this->makeStore('Never');

        $rows = app(FeatureFlagAdmin::class)->storeRows([$this->store, $left, $never]);
        $this->assertSame([
            ['live_deliveries' => 0, 'open_shifts' => 0, 'cash_outstanding' => 1],
            // Off, and shown for as long as money is open there
            ['live_deliveries' => 0, 'open_shifts' => 0, 'cash_outstanding' => 1],
            null,
        ], array_column($rows, 'courier_app'));
    }
}
