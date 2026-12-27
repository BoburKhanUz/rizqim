<?php

namespace Tests\Feature\CustomerApp;

use App\Actions\Order\CreateOrderAction;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderCreatedBroadcast;
use App\Events\OrderCreated;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Notifications\OrderAlertService;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Push\OrderPushMessages;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\Feature\PushFixtures;
use Tests\TestCase;

/**
 * Review of C0-S2, m1: a new order is announced four ways (the store's Telegram card, the realtime event, the staff's
 * push, the branch managers' alert). One that fails is reported and silences neither the others nor the order (201).
 */
class OrderAnnouncementTest extends TestCase
{
    use AppCheckout;
    use OrderLifecycleFixtures;
    use PushFixtures;
    use RefreshDatabase;

    private const CARD = 'Telegram card';

    private const REALTIME = 'realtime event';

    private const PUSH = 'push';

    private const ALERT = 'manager alert';

    private bool $broadcast = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPush();
        $this->setUpLifecycleStore();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['services.telegram.bot_token' => '123456:announcement-test']);
        $this->fakeFirebase();
        Exceptions::fake();

        $this->store->forceFill(['telegram_admin_chat_id' => '-100777'])->save();
        $this->manager->update(['telegram_id' => '5001']);
        $this->makeDevice($this->manager, DeviceType::PARTNER_MOBILE, 'manager-app-token');
        Event::listen(OrderCreatedBroadcast::class, function () {
            $this->broadcast = true;
        });
    }

    /**
     * Every way that was heard of.
     *
     * @return list<string>
     */
    private function heard(): array
    {
        $sent = Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage'))->map(fn ($pair) => $pair[0]);

        return array_values(array_filter([
            $sent->contains(fn ($request) => (string) $request['chat_id'] === '-100777') ? self::CARD : null,
            $this->broadcast ? self::REALTIME : null,
            $this->fcmTokens() === ['manager-app-token'] ? self::PUSH : null,
            $sent->contains(fn ($request) => (string) $request['chat_id'] === '5001' && str_contains($request['text'], 'Yangi buyurtma keldi!')) ? self::ALERT : null,
        ]));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function broken(): array
    {
        return ['nothing breaks' => [null], self::CARD => [self::CARD], self::REALTIME => [self::REALTIME], self::PUSH => [self::PUSH], self::ALERT => [self::ALERT]];
    }

    #[DataProvider('broken')]
    public function test_one_announcement_that_fails_silences_no_other(?string $broken): void
    {
        $fail = fn () => throw new \Error("no {$broken}");
        match ($broken) {
            self::CARD => $this->mock(TelegramNotificationService::class)->shouldReceive('sendOrderCreated')->andReturnUsing($fail),
            self::REALTIME => Event::listen(OrderCreatedBroadcast::class, $fail),
            self::PUSH => $this->partialMock(OrderPushMessages::class)->shouldReceive('forNewOrder')->andReturnUsing($fail),
            self::ALERT => $this->mock(OrderAlertService::class)->shouldReceive('newOrder')->andReturnUsing($fail),
            null => null,
        };

        $this->place($this->miniAppToken($this->customer), null)->assertCreated()->assertJsonPath('data.order_uuid', fn ($uuid) => $uuid === Order::sole()->uuid);

        $expected = array_diff([self::CARD, self::REALTIME, self::PUSH, self::ALERT], [$broken]);
        // The realtime event went out before the listener that breaks
        $this->assertSame($broken === self::REALTIME ? [self::CARD, self::REALTIME, self::PUSH, self::ALERT] : array_values($expected), $this->heard());
        $broken === null ? Exceptions::assertNothingReported() : Exceptions::assertReported(fn (\Error $e) => $e->getMessage() === "no {$broken}");
    }

    /**
     * A listener that does not guard itself: the realtime event comes after it, and the caller of the checkout gets the order.
     */
    public function test_a_listener_that_throws_stops_neither_the_next_event_nor_the_checkout(): void
    {
        $fail = fn (string $event) => fn () => throw new \Error("a listener of {$event}");
        Event::listen(OrderCreated::class, $fail('created'));
        Event::listen(OrderCreatedBroadcast::class, $fail('broadcast'));

        $order = $this->app->make(CreateOrderAction::class)->execute(
            $this->customer,
            [['variant_id' => $this->variant->uuid, 'quantity' => 1]],
            ['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'type' => 'pickup', 'payment_method' => 'cash'],
        );

        $this->assertTrue($order->is(Order::sole()));
        $this->assertSame([self::CARD, self::REALTIME, self::PUSH], $this->heard());
        foreach (['created', 'broadcast'] as $event) {
            Exceptions::assertReported(fn (\Error $e) => $e->getMessage() === "a listener of {$event}");
        }
    }

    public function test_a_card_or_an_alert_that_one_person_cannot_get_reaches_the_next(): void
    {
        $this->app->instance(TelegramMessenger::class, new class($this->app->make(\App\Services\Telegram\TelegramBotApi::class)) extends TelegramMessenger
        {
            public function sendMessage(int|string $chatId, string $text, array $options = [], ?array $notification = null): void
            {
                (string) $chatId === '-100777' ? throw new \RuntimeException('this chat is broken') : parent::sendMessage($chatId, $text, $options, $notification);
            }
        });
        $second = $this->makeStaff(UserRole::MANAGER, $this->branch, attributes: ['telegram_id' => '5003']);
        $router = $this->app->make(NotificationRouter::class);
        $told = [];
        $this->partialMock(NotificationRouter::class, function ($mock) use ($router, &$told) {
            $mock->shouldReceive('withoutBlocked')->andReturnUsing(fn ($query) => $router->withoutBlocked($query));
            $mock->shouldReceive('send')->andReturnUsing(function (User $person, NotificationMessage $message) use (&$told) {
                if ($person->is($this->manager) && $message->push === null) {
                    throw new \RuntimeException('this manager is broken');
                }
                if ($message->push === null) {
                    $told[] = $person->id; // an alert, not the staff's push of the same order
                }

                return [];
            });
        });

        $this->place($this->miniAppToken($this->customer), null)->assertCreated();

        $cards = Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage'))->map(fn ($pair) => (string) $pair[0]['chat_id'])->all();
        $this->assertEqualsCanonicalizing(['5001', '5003'], $cards);
        $this->assertContains($second->id, $told);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'this chat is broken');
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'this manager is broken');
    }
}
