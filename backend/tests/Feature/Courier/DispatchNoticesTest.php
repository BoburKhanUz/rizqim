<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Enums\CourierPushEvent;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Jobs\SendPushNotification;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\DeviceService;
use App\Services\Auth\TokenService;
use App\Services\Push\PushContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md section 4 "Xabarlar", 7.4): what the couriers, the customer and the staff are
 * told, on the wire: the pushes are the fixtures' (packages/api-spec/fixtures/courier/push.*), no text names the
 * customer, and a courier's Telegram card loses the customer's details when the order is over or somebody else's.
 */
class DispatchNoticesTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use RefreshDatabase;

    private const TOKEN = 'courier-phone-token-1';

    private const SECOND = 'courier-phone-token-2';

    private User $second;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->setUpMessages();
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phone = $this->phone($this->courier);
        $this->phone['device']->update(['push_token' => self::TOKEN]);
        $this->startShift($this->phone)->assertOk();
    }

    private function secondPhone(): array
    {
        $phone = $this->phone($this->second);
        $phone['device']->update(['push_token' => self::SECOND]);

        return $phone;
    }

    /** The only push to $token since the last look is $event's fixture: same keys, channel, TTL and tag. */
    private function assertPush(string $token, CourierPushEvent $event, ?Delivery $delivery, ?int $ttl = null): array
    {
        $pushes = array_values(array_filter($this->pushesTo($token), fn (array $m) => ($m['data']['event'] ?? null) === $event->value));
        $this->assertCount(1, $pushes, "{$event->value}: " . json_encode($this->pushEvents($token)));
        $push = $pushes[0];
        $fixture = CourierContract::fixture("push.{$event->value}");
        $this->assertEqualsCanonicalizing(array_keys($fixture['data']), array_keys($push['data']));
        $this->assertSame('courier_tasks', $push['data']['type']);
        $this->assertSame($fixture['channel_id'], $push['android']['notification']['channel_id']);
        $this->assertSame(($ttl ?? $fixture['ttl_s']) . 's', $push['android']['ttl']);
        $this->assertSame((string) (now()->getTimestamp() + ($ttl ?? $fixture['ttl_s'])), $push['apns']['headers']['apns-expiration']);
        $this->assertSame($delivery !== null ? "delivery-{$delivery->uuid}" : 'courier-shift', $push['android']['notification']['tag']);
        if ($delivery !== null) {
            $this->assertSame($delivery->uuid, $push['data']['delivery_uuid']);
            $this->assertStringContainsString("#{$delivery->order->short_code}", $push['notification']['body']);
            $this->assertStringContainsString($this->branch->name, $push['notification']['body']);
            $this->assertNamesNoCustomer($delivery->order, $push);
        }

        return $push;
    }

    public function test_an_offer_rings_for_as_long_as_it_is_open_and_once_more_at_half_time(): void
    {
        $delivery = $this->assigned();
        $push = $this->assertPush(self::TOKEN, CourierPushEvent::OFFER, $delivery);
        $this->assertSame($delivery->offer_expires_at->toJSON(), $push['data']['expires_at']);
        $this->assertSame($delivery->order->uuid, $push['data']['order_uuid']);
        $this->assertSame(['offer'], $this->pushEvents(self::TOKEN), 'the old "order assigned" push is not sent besides');

        $this->forgetMessages();
        $this->travel(90)->seconds();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertPush(self::TOKEN, CourierPushEvent::OFFER, $delivery, 90);
    }

    public function test_the_other_moves_push_their_fixture_to_the_right_courier(): void
    {
        $this->settings(['offer_mode' => 'assign']);
        $second = $this->secondPhone();
        $delivery = $this->assigned();
        $push = $this->assertPush(self::TOKEN, CourierPushEvent::ASSIGNED, $delivery);
        $this->assertSame($delivery->order->uuid, $push['data']['order_uuid']);

        // To another courier before the pickup
        $this->forgetMessages();
        $this->assign($delivery->order, $this->second);
        $this->assertPush(self::TOKEN, CourierPushEvent::RELEASED, $delivery);
        $this->assertPush(self::SECOND, CourierPushEvent::ASSIGNED, $delivery);

        // On the way back to the first one
        $this->startShift($second)->assertOk();
        $this->assertSame('applied', $this->act($second, 'picked_up', $delivery)['status']);
        $this->forgetMessages();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$delivery->order->uuid}/assign-courier", ['courier_id' => $this->courier->id, 'reassign_on_the_way' => true]);
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id, 'reassign_on_the_way' => true]);
        $this->assertSame($this->courier->id, $delivery->refresh()->courier_id);
        $this->assertPush(self::SECOND, CourierPushEvent::REASSIGNED, $delivery);
        $this->assertPush(self::TOKEN, CourierPushEvent::ASSIGNED, $delivery);

        // Cancelled before the first one confirmed: the food is with the second
        $this->forgetMessages();
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'other']);
        $this->assertPush(self::SECOND, CourierPushEvent::RETURN_FOOD, $delivery);
        $this->assertPush(self::TOKEN, CourierPushEvent::CANCELED, $delivery);
    }

    public function test_the_customer_hears_who_brings_the_order_now(): void
    {
        $this->customer->update(['telegram_id' => '5009']);
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->second->update(['phone' => '+998901112233']);
        $this->forgetMessages();
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->second->id, 'reassign_on_the_way' => true]);

        $told = $this->telegram('sendMessage', '5009');
        $this->assertCount(1, $told, 'only that: not "on its way" once more');
        $this->assertStringContainsString('Kuryeringiz almashdi', $told[0]['text']);
        $this->assertStringContainsString($this->second->name, $told[0]['text']);
        $this->assertStringContainsString('+998901112233', $told[0]['text']);
    }

    public function test_a_shift_that_ended_with_the_job_does_not_ask_to_start_another(): void
    {
        $told = function (): string {
            $push = $this->assertPush(self::TOKEN, CourierPushEvent::SHIFT_ENDED, null);

            return $push['notification']['body'];
        };
        $end = fn () => app(\App\Domain\Courier\Shifts\CourierShifts::class)->endByStaff((int) $this->courier->id, (int) $this->store->id, $this->owner);
        $end();
        $this->assertStringContainsString('smenani qayta boshlang', $told());

        foreach ([UserRole::COOK, UserRole::MANAGER] as $role) {
            $this->courier->update(['role' => UserRole::COURIER]);
            $this->startShift($this->phone)->assertOk();
            $this->forgetMessages();
            $this->courier->update(['role' => $role]);
            $end();
            $this->assertSame('Smenangiz yakunlandi. Yangi buyurtma endi sizga kelmaydi.', $told(), $role->value);
        }
    }

    public function test_a_shift_ended_by_somebody_else_and_a_revoked_phone_are_pushed(): void
    {
        app(\App\Domain\Courier\Shifts\CourierShifts::class)->end($this->shiftOf($this->courier), \App\Domain\Courier\Enums\CourierShiftEndReason::FORCED, $this->manager);
        $this->assertPush(self::TOKEN, CourierPushEvent::SHIFT_ENDED, null);

        foreach (['logout-all', 'device', 'block'] as $how) {
            $this->phone = $this->phone($this->courier);
            $this->phone['device']->update(['push_token' => self::TOKEN]);
            $this->startShift($this->phone)->assertOk();
            $this->forgetMessages();
            match ($how) {
                'logout-all' => app(TokenService::class)->revokeAllForUser($this->courier),
                'device' => app(DeviceService::class)->revoke($this->phone['device'], $this->manager),
                'block' => app(\App\Services\Admin\Customers\UserBlocking::class)->block($this->courier, $this->owner, 'test'),
            };
            $this->assertFalse($this->shiftOf($this->courier)->isOpen(), $how);
            $this->assertPush(self::TOKEN, CourierPushEvent::SESSION_REVOKED, null);
        }
    }

    public function test_nothing_is_said_of_a_move_that_was_rolled_back_nor_before_the_commit(): void
    {
        $delivery = $this->assigned();
        $this->forgetMessages();
        try {
            DB::transaction(function () use ($delivery) {
                app(CourierNotifier::class)->canceled($delivery);
                app(CourierNotifier::class)->offersExhausted($delivery);
                Http::assertNothingSent();
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }
        Http::assertNothingSent();
    }

    public function test_a_broken_notifier_never_breaks_the_move(): void
    {
        $this->app->bind(\App\Domain\Courier\Notify\StaffNotices::class, fn () => throw new \RuntimeException('no staff notices'));
        $this->mock(\App\Services\Push\PushSender::class)->shouldReceive('isConfigured')->andThrow(new \RuntimeException('no push'));
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);
        $delivery = $this->deliveryOf($order);
        $this->assertSame('offered', $delivery->state->value);
        $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $this->assertSame('released', $delivery->refresh()->state->value);
    }

    /** C0-S2: every announcement after the commit stands alone; the courier's card rewriting is one of them. */
    public function test_broken_card_rewriting_breaks_neither_the_move_nor_the_announcements_after_it(): void
    {
        $this->customer->update(['telegram_id' => '5009']);
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->forgetMessages();
        $this->app->bind(\App\Domain\Courier\Notify\CourierCards::class, fn () => throw new \RuntimeException('no cards'));
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::DELIVERED, $this->manager);

        $this->assertSame([OrderStatus::DELIVERED, 'delivered'], [$delivery->order->refresh()->status, $delivery->refresh()->state->value]);
        $this->assertCount(1, $this->telegram('sendMessage', '5009'));
    }

    public function test_a_push_that_is_over_is_not_sent_and_one_queued_before_the_deploy_is(): void
    {
        $device = $this->phone['device'];
        SendPushNotification::dispatchSync($device->id, new PushContent('A', 'B', [], null, 'orders', now()->subSecond()->getTimestamp()));
        $this->assertSame([], $this->pushesTo(self::TOKEN));

        // As the previous release serialized it: without the two new properties
        $old = unserialize(preg_replace('/^(O:\d+:"[^"]+"):6:/', '$1:4:', preg_replace('/s:9:"channelId";N;s:9:"expiresAt";N;/', '', serialize(new PushContent('A', 'B', ['x' => '1'], 'k')))));
        $this->assertInstanceOf(PushContent::class, $old);
        SendPushNotification::dispatchSync($device->id, $old);
        $push = $this->pushesTo(self::TOKEN)[0];
        $this->assertSame((string) config('push.android_channel_id'), $push['android']['notification']['channel_id']);
        $this->assertArrayNotHasKey('ttl', $push['android']);
    }

    // --- the staff

    public function test_the_staff_who_hand_out_couriers_hear_that_nobody_took_the_order(): void
    {
        $this->manager->update(['telegram_id' => '5001']);
        $this->owner->update(['telegram_id' => '5003']);
        $elsewhere = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $elsewhere->update(['telegram_id' => '5004']);
        $stranger = $this->makeStaff(UserRole::MANAGER, null, $this->makeStore('Other'));
        $stranger->update(['telegram_id' => '5005']);
        $delivery = $this->assigned();
        $this->forgetMessages();
        $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();

        $told = array_values(array_filter($this->telegram('sendMessage'), fn (array $call) => str_contains($call['text'], 'Kuryer kerak')));
        $this->assertSame(['5001'], array_map(fn (array $call) => (string) $call['chat_id'], $told), 'the branch\'s manager; the owner only when nobody else can be reached');
        $this->assertStringContainsString("#{$delivery->order->short_code}", $told[0]['text']);
        $this->assertNamesNoCustomer($delivery->order, $told);
    }

    public function test_the_owner_the_stores_chat_and_at_last_the_log_hear_it_when_nobody_else_can(): void
    {
        $said = function (): array {
            $this->forgetMessages();
            $delivery = $this->assigned();
            $this->statuses()->locked($delivery->order, fn () => app(\App\Domain\Courier\Deliveries\DeliveryHandBack::class)->letGo($delivery, \App\Domain\Courier\Enums\DeliveryEventType::RELEASED, null));

            return array_map(fn (array $call) => (string) $call['chat_id'], array_values(array_filter($this->telegram('sendMessage'), fn (array $call) => str_contains($call['text'], 'Kuryer kerak'))));
        };
        $this->manager->update(['telegram_id' => 'temp_abc']);
        $this->owner->update(['telegram_id' => '5003']);
        $this->assertSame(['5003'], $said());

        $this->owner->update(['telegram_id' => 'temp_def']);
        $this->store->update(['telegram_admin_chat_id' => '-100777']);
        $this->assertSame(['-100777'], $said());

        $this->store->update(['telegram_admin_chat_id' => null]);
        Log::spy();
        $this->assertSame([], $said());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'Nobody of the store'))->once();
    }

    /** K3: what is said when a phone goes silent; who calls these and when is K3-S5's */
    public function test_a_silent_phone_is_told_to_open_the_app_and_the_staff_only_with_an_order(): void
    {
        $this->manager->update(['telegram_id' => '5001']);
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
        $notifier = app(CourierNotifier::class);
        $this->forgetMessages();

        $notifier->locationLost($shift);
        $this->assertPush(self::TOKEN, CourierPushEvent::LOCATION_LOST, null);

        // No order: nobody to worry about
        $notifier->courierSilent($shift);
        $this->assertSame([], $this->telegram('sendMessage', '5001'));

        // Accepted and not collected: the store may give it to somebody else, and is told so
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->forgetMessages();
        $notifier->courierSilent($shift);
        $said = $this->telegram('sendMessage', '5001');
        $this->assertCount(1, $said);
        $this->assertStringContainsString($this->courier->name, $said[0]['text']);
        $this->assertStringContainsString("Hali olib ketilmagan buyurtmalari: #{$accepted->order->short_code}.", $said[0]['text']);
        $this->assertStringContainsString('boshqa kuryerga berishingiz mumkin', $said[0]['text']);
        $this->assertStringNotContainsString("Yo'ldagi", $said[0]['text']);
        $this->assertNamesNoCustomer($accepted->order, $said);

        $this->bring($this->phone, $this->assigned(), 'picked_up');
        $away = Delivery::query()->where('courier_id', $this->courier->id)->whereNotNull('picked_up_at')->firstOrFail();
        $this->forgetMessages();
        $notifier->courierSilent($shift);
        $said = $this->telegram('sendMessage', '5001');
        $this->assertCount(1, $said);
        $this->assertStringContainsString("Yo'ldagi buyurtmalari: #{$away->order->short_code}.", $said[0]['text']);
        $this->assertStringContainsString("Hali olib ketilmagan buyurtmalari: #{$accepted->order->short_code}.", $said[0]['text']);
        $this->assertNamesNoCustomer($away->order, $said);
    }

    public function test_a_blocked_courier_with_food_out_and_a_sync_issue_reach_the_staff(): void
    {
        $this->manager->update(['telegram_id' => '5001']);
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->forgetMessages();
        app(\App\Services\Admin\Customers\UserBlocking::class)->block($this->courier, $this->owner, 'test');
        $text = collect($this->telegram('sendMessage', '5001'))->pluck('text')->first(fn (string $text) => str_contains($text, 'Kuryer chiqib ketdi'));
        $this->assertNotNull($text);
        $this->assertStringContainsString("#{$delivery->order->short_code}", $text);
        $this->assertStringContainsString($this->courier->name, $text);

        $this->forgetMessages();
        app(\App\Domain\Courier\Deliveries\SyncIssues::class)->open($delivery, $this->courier->id, \App\Domain\Courier\Enums\CourierIssueReason::TOO_OLD, \App\Domain\Courier\Enums\CourierOpType::DELIVERED, null);
        $issue = $this->telegram('sendMessage', '5001');
        $this->assertCount(1, $issue);
        $this->assertStringContainsString('Kuryer muammosi', $issue[0]['text']);
        $this->assertNamesNoCustomer($delivery->order, $issue);
    }

    // --- the Telegram cards

    public function test_the_couriers_cards_are_remembered_and_rewritten_when_the_order_is_over(): void
    {
        $this->courier->update(['telegram_id' => '5002']);
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $cards = TelegramOrderMessage::query()->orderBy('id')->get();
        $this->assertSame([['5002', $this->courier->id, $delivery->order_id, $this->store->id], ['5002', $this->courier->id, $delivery->order_id, $this->store->id]],
            $cards->map(fn (TelegramOrderMessage $card) => [(string) $card->chat_id, $card->user_id, $card->order_id, $card->store_id])->all(), 'the offer and "on the way"');
        $this->assertSame([], $this->telegram('editMessageText'));
        $this->assertStringContainsString('taklif qilindi', $this->telegram('sendMessage', '5002')[0]['text']);

        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);
        $edits = $this->telegram('editMessageText', '5002');
        $this->assertEqualsCanonicalizing($cards->pluck('message_id')->all(), array_map(fn (array $call) => (int) $call['message_id'], $edits));
        $this->assertNamesNoCustomer($delivery->order, $edits);
        $this->assertStringContainsString("#{$delivery->order->short_code}", $edits[0]['text']);
        $this->assertSame(0, TelegramOrderMessage::query()->count());
    }

    public function test_a_card_is_rewritten_when_the_order_goes_to_somebody_else(): void
    {
        $this->courier->update(['telegram_id' => '5002']);
        $this->second->update(['telegram_id' => '5012']);
        $delivery = $this->assigned();
        $this->assign($delivery->order, $this->second);
        $edits = $this->telegram('editMessageText');
        $this->assertSame(['5002'], array_map(fn (array $call) => (string) $call['chat_id'], $edits));
        $this->assertStringContainsString('endi sizda emas', $edits[0]['text']);
        $this->assertSame([$this->second->id], TelegramOrderMessage::query()->pluck('user_id')->all());
    }

    /** Review, minor 4: an answer that will be the same for ever ends it; one that may pass keeps the card for the sweep. */
    #[\PHPUnit\Framework\Attributes\DataProvider('editAnswers')]
    public function test_an_edit_that_can_never_succeed_is_final(int $status, string $description, bool $final): void
    {
        $this->courier->update(['telegram_id' => '5002']);
        $delivery = $this->assigned();
        $this->telegramAnswers['editMessageText'] = [$status, ['ok' => false, 'error_code' => $status, 'description' => $description]];
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'other']);
        $this->assertCount(1, $this->telegram('editMessageText'));
        $this->assertSame($final ? 0 : 1, TelegramOrderMessage::query()->count());

        $this->artisan('courier:cards-sweep')->assertOk();
        $this->assertCount($final ? 1 : 2, $this->telegram('editMessageText'));
    }

    /** @return array<string, array{int, string, bool}> */
    public static function editAnswers(): array
    {
        return [
            'the courier blocked the bot' => [403, 'Forbidden: bot was blocked by the user', true],
            'the account is gone' => [403, 'Forbidden: user is deactivated', true],
            'rewritten already' => [400, 'Bad Request: message is not modified', true],
            'deleted' => [400, 'Bad Request: message to edit not found', true],
            'too old' => [400, "Bad Request: message can't be edited", true],
            'no such chat' => [400, 'Bad Request: chat not found', true],
            'an id Telegram does not know' => [400, 'Bad Request: MESSAGE_ID_INVALID', true],
            'the bot token is being changed' => [401, 'Unauthorized', false],
            'too many requests' => [429, 'Too Many Requests: retry after 5', false],
            'Telegram is down' => [502, 'Bad Gateway', false],
        ];
    }

    public function test_a_card_telegram_did_not_let_us_edit_is_tried_again_by_the_sweep(): void
    {
        $this->courier->update(['telegram_id' => '5002']);
        $delivery = $this->assigned();
        $this->telegramAnswers['editMessageText'] = [500, ['ok' => false, 'description' => 'Internal']];
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'other']);
        $this->assertSame(1, TelegramOrderMessage::query()->count());

        $this->telegramAnswers['editMessageText'] = [400, ['ok' => false, 'description' => 'Bad Request: message to edit not found']];
        $this->artisan('courier:cards-sweep')->assertOk();
        $this->assertSame(0, TelegramOrderMessage::query()->count(), 'the courier deleted it: nothing is left to do');
    }

    public function test_with_the_flag_off_the_old_push_goes_out_and_no_card_is_remembered(): void
    {
        $this->courierApp(false);
        $this->courier->update(['telegram_id' => '5002']);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->forgetMessages();
        $this->assign($order, $this->courier);
        $push = $this->pushesTo(self::TOKEN);
        $this->assertCount(1, $push);
        $this->assertArrayNotHasKey('event', $push[0]['data']);
        $this->assertStringContainsString('biriktirildi', $this->telegram('sendMessage', '5002')[0]['text']);
        $this->assertSame(0, TelegramOrderMessage::query()->count());
    }
}
