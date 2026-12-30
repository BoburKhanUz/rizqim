<?php

namespace Tests\Feature\Courier\Notify;

use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Courier\Staff\StoreSwitchedOff;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\TelegramAction;
use App\Services\Auth\PermissionService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S5 (docs/PHASE7_PLAN.md 5.3, 5.4; docs/PHASE7_K2_PLAN.md 2.3): what the couriers and the staff are told about
 * the couriers' cash, on the wire.
 */
class CashNoticesTest extends TestCase
{
    use CashNoticeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpNotices();
    }

    // --- the courier: a push per hand-over

    public function test_the_courier_is_told_of_every_hand_over_once(): void
    {
        $this->accepted();
        $this->forgetMessages();
        $this->receive($this->courier, '50000', 'one')->assertOk();
        $this->receive($this->courier, '50000', 'one')->assertOk();
        $push = $this->cashPush('cash_received', '50000.00', '-50000.00');
        $this->assertSame(['Pul qabul qilindi', "Restoran sizdan 50 000 so'm oldi."], [$push['notification']['title'], $push['notification']['body']]);

        $this->forgetMessages();
        $this->payout($this->courier, '20000', 'two', $this->owner)->assertOk();
        $this->payout($this->courier, '20000', 'two', $this->owner)->assertOk();
        $back = $this->cashPush('cash_paid_out', '20000.00', '-30000.00');
        $this->assertSame("Restoran sizga 20 000 so'm berdi.", $back['notification']['body']);
        $this->assertNotSame($push['android']['notification']['tag'], $back['android']['notification']['tag'], 'one does not replace the other');
    }

    public function test_a_refused_or_undone_hand_over_is_no_news(): void
    {
        $this->receive($this->courier, '50000')->assertStatus(422);
        $this->accepted();
        $this->forgetMessages();
        try {
            DB::transaction(function () {
                $this->receive($this->courier, '50000')->assertOk();
                throw new \RuntimeException('undone');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->pushesTo(self::PUSH));
    }

    public function test_push_that_cannot_be_sent_does_not_stop_the_money(): void
    {
        $this->accepted();
        $this->app->bind(\App\Services\Notifications\NotificationRouter::class, fn () => throw new \RuntimeException('no messages today'));
        $this->receive($this->courier, '50000')->assertOk();
        $this->assertSame('-50000.00', $this->balance());
    }

    // --- the staff: a courier who must pay

    public function test_a_refused_pickup_asks_the_staff_for_the_money_once(): void
    {
        $colleague = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $elsewhere = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $delivery = $this->refusedPickup();

        $sent = $this->telegram('sendMessage');
        $this->assertEqualsCanonicalizing([$this->manager->telegram_id, $colleague->telegram_id], array_map(fn (array $call) => (string) $call['chat_id'], $sent));
        $this->assertSame("💵 Kuryer pul to'lashi kerak\nBuyurtma: #{$delivery->order->short_code}. Kuryer: {$this->courier->name}.\nBuyurtmani olib ketishdan oldin to'laydi: 50 000 so'm.\nPulni sanab oling, keyin tugmani bosing.", $sent[0]['text']);
        $this->assertArrayNotHasKey('parse_mode', $sent[0], 'a name is not Markdown');
        $this->assertSame([["✅ Pulni oldim: 50 000 so'm", $this->token()]], array_map(fn (array $b) => array_values($b), $this->buttons($sent[0])));
        $this->assertNamesNoCustomer($delivery->order, $sent);

        // Every other try, from any screen: nothing new
        $this->refuse($delivery);
        $this->travel(2)->hours();
        $this->refuse($delivery);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertStatus(409);
        $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertStatus(409);
        $this->assertCount(2, $this->telegram('sendMessage'));
        $this->assertSame([], $this->telegram('editMessageText'));
        $this->assertSame([], $this->telegram('sendMessage', $elsewhere->telegram_id));
    }

    /** The assignment alone is no reason: the plan speaks of the refusal. */
    public function test_an_accepted_order_is_not_a_message_yet(): void
    {
        $this->forgetMessages();
        $this->accepted();
        $this->assertSame([], TelegramAction::query()->where('action', 'like', 'cash_%')->pluck('action')->all());
    }

    public function test_the_messages_follow_the_money_wherever_it_is_taken(): void
    {
        $delivery = $this->refusedPickup();
        $first = $this->token();
        // A part of it, in the Mini App
        $this->receive($this->courier, '20000')->assertOk();
        $edit = $this->edited();
        $this->assertStringContainsString("to'laydi: 30 000 so'm", $edit['text']);
        $this->assertSame("✅ Pulni oldim: 30 000 so'm", $this->buttons($edit)[0]['text']);
        $this->assertNotSame($first, $this->buttons($edit)[0]['callback_data']);
        $this->assertSame(['cash_due'], $this->remembered());

        $this->receive($this->courier, '30000', null, $this->owner)->assertOk();
        $edit = $this->edited();
        $this->assertSame("✅ Kuryer to'lagan\nBuyurtma: #{$delivery->order->short_code}. Kuryer: {$this->courier->name}.\nOlingan pul: 30 000 so'm. Qabul qildi: {$this->owner->name}.", $edit['text']);
        $this->assertSame([], $this->buttons($edit));
        $this->assertCount(1, $this->telegram('sendMessage'));
        // Followed while the food is here: the credit may go to another order (CashPaidNoticeTest)
        $this->assertSame(['cash_due'], $this->remembered());
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->assertSame([], $this->remembered());
        $this->assertSame($edit['text'], $this->edited()['text']);
    }

    public function test_a_limit_that_was_raised_or_an_order_that_left_closes_the_question(): void
    {
        $delivery = $this->refusedPickup();
        app(CashOffice::class)->setLimit($this->store->id, $this->courier->id, Money::of('100000'), $this->owner);
        $this->assertStringContainsString("Hozir pul to'lash shart emas.", $this->edited()['text']);

        app(CashOffice::class)->setLimit($this->store->id, $this->courier->id, Money::of('0'), $this->owner);
        $this->forgetMessages();
        $this->refuse($delivery);
        $this->assertCount(1, $this->telegram('sendMessage'), 'asked again: it is news');
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->assertStringContainsString("✅ Bu so'rov yopildi", $this->edited()['text']);
        $this->assertSame([], $this->remembered());
    }

    public function test_where_a_till_is_open_the_money_goes_there(): void
    {
        $this->openTill($this->otherBranch->id);
        $delivery = $this->refusedPickup();
        $this->assertCount(1, $this->buttons($this->telegram('sendMessage')[0]), "another branch's till");
        $this->openTill();
        $this->forgetMessages();
        $this->refuse($delivery);
        $edit = $this->edited();
        $this->assertStringContainsString('Kassa ochiq: pulni kassada qabul qiling.', $edit['text']);
        $this->assertSame([], $this->buttons($edit));
        $this->assertSame([], $this->telegram('sendMessage'));
    }

    // --- who

    public function test_the_owner_is_told_when_nobody_else_can_be(): void
    {
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COURIER_CASH_MANAGE, false);
        $this->refusedPickup();
        $this->assertSame([(string) $this->owner->telegram_id], array_map(fn (array $call) => (string) $call['chat_id'], $this->telegram('sendMessage')));
    }

    /** The group of the store is not told a person's debt. */
    public function test_with_nobody_to_tell_it_is_written_down_only(): void
    {
        $this->store->update(['telegram_chat_id' => '-100555']);
        \App\Models\User::query()->whereIn('id', [$this->owner->id, $this->manager->id])->update(['telegram_id' => null]);
        Log::spy();
        $this->refusedPickup();
        $this->assertSame([], $this->telegram('sendMessage'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $text) => str_contains($text, "courier's cash"))->once();
    }

    public function test_a_blocked_bot_stops_nothing(): void
    {
        $this->telegramAnswers['sendMessage'] = [403, ['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user']];
        $delivery = $this->refusedPickup();
        $this->assertSame([], $this->remembered());
        $this->refuse($delivery);
        $this->assertCount(1, $this->telegram('sendMessage'));
        $this->receive($this->courier, '50000')->assertOk();
        $this->applied($this->phone, 'picked_up', $delivery);
    }

    public function test_with_the_flag_off_nobody_hears_anything(): void
    {
        $delivery = $this->refusedPickup();
        $this->courierApp(false);
        $this->forgetMessages();
        app(\App\Domain\Courier\Notify\CashNotices::class)->refused($delivery->order_id, $this->courier->id);
        app(\App\Domain\Courier\Notify\CashNotices::class)->deliveryMoved($this->store->id, $delivery->uuid, $this->courier->id);
        app(\App\Domain\Courier\Notify\CashNotices::class)->accountChanged($this->store->id);
        $this->artisan('courier:cards-sweep')->assertSuccessful();
        $this->assertSame([[], [], []], [$this->telegram('sendMessage'), $this->telegram('editMessageText'), $this->pushesTo(self::PUSH)]);
    }

    // --- editing

    public function test_an_edit_that_failed_is_made_up_for_by_the_sweep(): void
    {
        $delivery = $this->refusedPickup();
        $this->telegramAnswers['editMessageText'] = [500, ['ok' => false, 'description' => 'Internal Server Error']];
        $this->receive($this->courier, '50000')->assertOk();
        $this->assertSame(['cash_due'], $this->remembered());
        $this->telegramAnswers = [];
        $this->forgetMessages();
        $this->artisan('courier:cards-sweep')->assertSuccessful();
        $this->assertStringContainsString("Kuryer to'lagan", $this->edited()['text']);

        // The last one failed too: the row goes with the sweep's
        $this->telegramAnswers['editMessageText'] = [500, ['ok' => false, 'description' => 'Internal Server Error']];
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->assertSame(['cash_due'], $this->remembered());
        $this->telegramAnswers = [];
        $this->artisan('courier:cards-sweep')->assertSuccessful();
        $this->assertSame([], $this->remembered());
    }

    /** The courier's own cards are not notices, and the notices are not cards. */
    public function test_a_finished_order_does_not_rewrite_a_notice_as_a_card(): void
    {
        $delivery = $this->refusedPickup();
        $this->receive($this->courier, '20000')->assertOk();
        TelegramOrderMessage::query()->where('kind', 'cash_due')->sole();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        foreach ($this->telegram('editMessageText', $this->manager->telegram_id) as $edit) {
            $this->assertStringNotContainsString('UZS', $edit['text']);
        }
    }

    // --- issues

    public function test_an_issue_about_cash_goes_to_whoever_manages_it_and_is_closed_in_the_message(): void
    {
        $delivery = $this->accepted();
        $this->forgetMessages();
        $ops = [$this->op('picked_up', $delivery, [], null, true), $this->op('delivered', $delivery, [], null, true)];
        $this->sync($this->phone, $ops)->assertOk();
        $this->sync($this->phone, $ops)->assertOk();
        $sent = $this->telegram('sendMessage', $this->manager->telegram_id);
        $this->assertCount(1, $sent, json_encode($sent));
        $this->assertStringContainsString('limitidan oshib', $sent[0]['text']);
        $this->assertStringContainsString("#{$delivery->order->short_code}", $sent[0]['text']);
        $this->assertNamesNoCustomer($delivery->order, $sent);
        $this->assertSame(['over_limit'], $this->remembered());

        $issue = CourierSyncIssue::query()->sole();
        $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => 'dismiss'])->assertOk();
        $this->assertSame("✅ Kuryer muammosi hal qilindi\nBuyurtma: #{$delivery->order->short_code}. Kuryer: {$this->courier->name}.\nKo'rib chiqildi. Hal qildi: {$this->manager->name}.", $this->edited()['text']);
        $this->assertSame([], $this->remembered());
    }

    public function test_an_issue_is_not_told_to_who_only_assigns_couriers(): void
    {
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COURIER_CASH_MANAGE, false);
        $delivery = $this->accepted();
        $this->forgetMessages();
        $this->sync($this->phone, [$this->op('picked_up', $delivery, [], null, true)])->assertOk();
        $this->assertSame([[], 1], [$this->telegram('sendMessage', $this->manager->telegram_id), count($this->telegram('sendMessage', $this->owner->telegram_id))]);
    }

    /** The list of issues opens for orders.cancel, and what became of the cash is said by courier_cash.manage: a message to who has one of them leads nowhere */
    public function test_an_issue_is_told_only_to_who_can_open_it(): void
    {
        $permissions = app(PermissionService::class);
        $permissions->setOverride($this->store, UserRole::CASHIER, Permission::COURIER_CASH_MANAGE, true);
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $told = fn () => array_map(fn (array $call) => (string) $call['chat_id'], array_values(array_filter($this->telegram('sendMessage'), fn (array $call) => str_contains((string) $call['text'], 'Kuryer muammosi'))));

        $delivery = $this->accepted();
        $this->forgetMessages();
        $this->sync($this->phone, [$this->op('picked_up', $delivery, [], null, true)])->assertOk();
        $this->assertSame([(string) $this->manager->telegram_id], $told());

        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_CANCEL, false);
        $delivery = $this->accepted();
        $this->forgetMessages();
        $this->sync($this->phone, [$this->op('picked_up', $delivery, [], null, true)])->assertOk();
        $this->assertSame([(string) $this->owner->telegram_id], $told());
        $this->assertNotNull($cashier->telegram_id);

        // Taking the money needs no more than courier_cash.manage
        $third = $this->refusedPickup();
        $this->assertStringContainsString("Kuryer pul to'lashi kerak", $this->says($third));
    }

    /** The button in the app and the closed message say the same. */
    public function test_a_closed_issue_says_what_the_button_said(): void
    {
        foreach (['cash_kept' => 'Pul kuryerda: hisobiga yozildi.', 'cash_settled' => 'Kuryer pulni bergan.'] as $decision => $words) {
            $delivery = $this->away();
            $this->courierApp(false);
            $this->setStatus($delivery->order->refresh(), $this->owner, 'delivered')->assertOk();
            $this->courierApp(true);
            app(StoreSwitchedOff::class)->switchedOn($this->store->id);
            $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->sole();
            $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => $decision])->assertOk();
            $this->assertStringContainsString("\n{$words} Hal qildi: {$this->manager->name}.", $this->edited()['text']);
        }
    }

    // --- money that goes back to the courier

    public function test_a_canceled_order_the_courier_paid_for_is_owed_back(): void
    {
        $delivery = $this->accepted();
        $this->receive($this->courier, '50000')->assertOk();
        $this->forgetMessages();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $sent = $this->notices('Kuryerga pul qaytarish kerak');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString("Qaytariladigan pul, jami: 50 000 so'm.", $sent[0]['text']);
        $this->assertSame([], $this->buttons($sent[0]));
        $this->assertNamesNoCustomer($delivery->order, $sent);

        $this->payout($this->courier, '50000', null, $this->owner)->assertOk();
        $this->assertStringContainsString("✅ Kuryerga pul qaytarildi", $this->edited()['text']);
        $this->assertStringContainsString("Berilgan pul: 50 000 so'm. Berdi: {$this->owner->name}.", $this->edited()['text']);
        $this->assertSame([], $this->remembered());
    }

    public function test_food_that_came_back_is_owed_when_the_store_has_it_and_only_what_no_other_order_needs(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame([], $this->notices('Kuryerga pul qaytarish kerak'), 'the food is still with the courier');
        // Another order waits for 20 000 of it
        $this->accepted(null, ['total_price' => 20000]);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $sent = $this->notices('Kuryerga pul qaytarish kerak');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString("30 000 so'm", $sent[0]['text']);
    }

    /** Paid by one, taken by another; and a second order of theirs that ends the same way: one account, one sum. */
    public function test_an_order_taken_over_after_it_was_paid_is_owed_to_who_paid(): void
    {
        $delivery = $this->accepted();
        $this->receive($this->courier, '50000')->assertOk();
        $other = $this->accepted(null, ['total_price' => 20000]);
        $this->receive($this->courier, '20000')->assertOk();
        $this->forgetMessages();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $sent = $this->notices('Kuryerga pul qaytarish kerak');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString($this->courier->name, $sent[0]['text']);
        $this->assertStringContainsString("jami: 50 000 so'm", $sent[0]['text']);

        $this->setStatus($other->order, $this->owner, 'canceled')->assertOk();
        $this->assertStringContainsString("jami: 70 000 so'm", $this->edited()['text'], 'the first one shows the same');
        $this->payout($this->courier, '70000', null, $this->owner)->assertOk();
        $this->assertSame([], $this->remembered());
    }

    public function test_food_that_was_lost_owes_nobody(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => "To'kilib ketdi"])->assertOk();
        $this->assertSame([], $this->notices('Kuryerga pul qaytarish kerak'));
    }

    /** @return list<array<string, mixed>> */
    private function notices(string $title): array
    {
        return array_values(array_filter($this->telegram('sendMessage'), fn (array $call) => str_contains((string) $call['text'], $title)));
    }

    /** The one push of $event to the courier's phone: the fixture's keys, channel and lifetime. */
    private function cashPush(string $event, string $amount, string $balance): array
    {
        $pushes = array_values(array_filter($this->pushesTo(self::PUSH), fn (array $m) => ($m['data']['event'] ?? null) === $event));
        $this->assertCount(1, $pushes, json_encode($this->pushEvents(self::PUSH)));
        $fixture = CourierContract::fixture("push.{$event}");
        $this->assertEqualsCanonicalizing(['type' => 'courier_tasks', 'event' => $event, 'amount' => $amount, 'balance' => $balance], $pushes[0]['data']);
        $this->assertEqualsCanonicalizing(array_keys($fixture['data']), array_keys($pushes[0]['data']));
        $this->assertSame([$fixture['channel_id'], $fixture['ttl_s'] . 's'], [$pushes[0]['android']['notification']['channel_id'], $pushes[0]['android']['ttl']]);

        return $pushes[0];
    }
}
