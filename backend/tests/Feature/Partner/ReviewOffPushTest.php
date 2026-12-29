<?php

namespace Tests\Feature\Partner;

use App\Domain\Courier\Events\DeliveryOffered;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Partner\Alerts\AlertAudience;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderAssignedBroadcast;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\StaffReview;
use App\Services\Notifications\NotificationRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * H2-FL: with the store reviewers' sign-in off (StaffReview::isClosed) their account is told of no order: no alarm, no
 * push, nothing on its own channel, and its phone is none that could answer.
 */
class ReviewOffPushTest extends TestCase
{
    use AlertEngineFixtures;
    use RefreshDatabase;

    private const PHONES = ['partner' => '+998900000071', 'courier' => '+998900000072'];

    private const CODES = ['partner' => '580317', 'courier' => '926405'];

    private const TOKENS = ['partner' => 'reviewer-phone-1', 'courier' => 'reviewer-courier-1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        config(['staff_review.store_id' => (string) $this->store->id]);
    }

    private function reviewer(string $app): User
    {
        $user = $this->makeStaff($app === 'partner' ? UserRole::MANAGER : UserRole::COURIER, null, null, ['phone' => null, 'telegram_id' => null]);
        app(StaffPhoneLoginService::class)->vouch($user, self::PHONES[$app]);
        config(["staff_review.apps.{$app}" => ['enabled' => true, 'phone' => self::PHONES[$app], 'code' => self::CODES[$app]]]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/phone/verify', ['phone' => self::PHONES[$app], 'code' => self::CODES[$app], 'account' => 'staff',
            'device' => ['type' => ($app === 'partner' ? DeviceType::PARTNER_MOBILE : DeviceType::COURIER)->value, 'uuid' => (string) Str::uuid(),
                'name' => 'Pixel 8', 'platform' => 'android', 'push_token' => self::TOKENS[$app]]])->assertOk();
        Device::query()->where('user_id', $user->id)->update(['alert_ready_at' => now()]);

        return $user->refresh();
    }

    /** @return array<string, array{bool}> */
    public static function review(): array
    {
        return ['control: on' => [true], 'off' => [false]];
    }

    #[DataProvider('review')]
    public function test_a_new_order_rings_on_the_reviewers_phone_only_while_the_review_is_on(bool $on): void
    {
        $this->reviewer('partner');
        config(['staff_review.apps.partner.enabled' => $on]);

        $this->assertSame($on ? [(int) $this->branch->id] : [], app(AlertAudience::class)->readyBranches((int) $this->store->id, [(int) $this->branch->id]));
        $this->placed();
        $this->runTo(30);
        $this->assertSame($on, array_key_exists(self::TOKENS['partner'], $this->rung()));
        $this->assertSame($on, $this->pushesTo(self::TOKENS['partner']) > 0);
    }

    #[DataProvider('review')]
    public function test_an_order_given_to_the_reviewers_courier_is_pushed_only_while_the_review_is_on(bool $on): void
    {
        $courier = $this->reviewer('courier');
        config(['staff_review.apps.courier.enabled' => $on]);
        $order = $this->makeOrder(OrderStatus::PREPARING, ['type' => 'delivery']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $courier->id])
            ->assertStatus($on ? 200 : 422); // closed, nobody can sign in to the account: it is given no order at all

        $this->assertSame($on, $this->pushesTo(self::TOKENS['courier']) > 0);
        $this->assertSame($on, app(NotificationRouter::class)->reachable($courier->refresh()));
    }

    private function pushesTo(string $token): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->body(), $token))->count();
    }

    /**
     * A socket that is open already: Reverb never asks again, so the events of the account's own channel stop at their
     * source. (`store.{id}` and `branch.{id}` are everybody's there: docs/AUTH.md.)
     */
    #[DataProvider('review')]
    public function test_the_couriers_own_channel_is_silent_once_the_number_is_taken_from_the_account(bool $on): void
    {
        $courier = $this->reviewer('courier');
        if (!$on) {
            app(StaffPhoneLoginService::class)->vouch($courier, null);
        }
        $order = $this->makeOrder(OrderStatus::PREPARING, ['type' => 'delivery', 'courier_id' => $courier->id]);
        $delivery = (new Delivery)->forceFill(['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $courier->id]);
        $events = [new OrderAssignedBroadcast($order), new OrderStatusChangedBroadcast($order, (int) $courier->id), new DeliveryOffered($delivery, (string) $order->uuid)];
        foreach ($events as $event) {
            $channels = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
            $this->assertSame($on, in_array("private-courier.{$courier->id}", $channels, true), $event::class);
            $this->assertSame(!$event instanceof DeliveryOffered, in_array("private-store.{$this->store->id}", $channels, true), 'the store hears it as ever');
        }
    }

    public function test_the_question_costs_no_query_and_other_stores_events_none_either(): void
    {
        $closed = $this->reviewer('courier');
        config(['staff_review.apps.courier.enabled' => false]);
        $order = $this->makeOrder(OrderStatus::PREPARING, ['type' => 'delivery', 'courier_id' => $this->courier->id]);
        config(['staff_review.store_id' => (string) ($this->store->id + 1000)]);

        DB::enableQueryLog();
        $this->assertTrue(app(StaffReview::class)->isClosed($closed));
        $this->assertFalse(app(StaffReview::class)->isClosed($this->courier));
        $this->assertContains("private-courier.{$this->courier->id}", array_map(fn ($channel) => $channel->name, (new OrderAssignedBroadcast($order))->broadcastOn()));
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }
}
