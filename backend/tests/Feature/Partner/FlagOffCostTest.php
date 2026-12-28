<?php

namespace Tests\Feature\Partner;

use App\Enums\OrderStatus;
use App\Features\Features;
use App\Listeners\PartnerOrderAlert;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PushFixtures;
use Tests\TestCase;

/**
 * Phase 8: what the alarm costs a store without the app: one read of its flag in a request or a job, however many of its
 * places ask, and nothing else.
 */
class FlagOffCostTest extends TestCase
{
    use PartnerFixtures;
    use PushFixtures;
    use RefreshDatabase;

    /** The manager's session is a phone's: where the answer came from (AlertSource) costs a read of the devices row */
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        // The push of a new order asks for the flag too
        $this->setUpPush();
        $this->fakeFirebase();
        $this->phone($this->manager);
        $this->token = app(TokenService::class)->issuePair($this->manager, Device::query()->where('user_id', $this->manager->id)->sole())->accessToken;
    }

    /** @return array<string, array{string}> */
    public static function steps(): array
    {
        return ['order creation' => ['create'], 'a move' => ['move'], 'a cancel' => ['cancel'], 'the staff order detail' => ['detail'], 'all in one job' => ['job']];
    }

    #[DataProvider('steps')]
    public function test_a_store_without_the_app_pays_one_read_of_the_flag_at_most(string $step): void
    {
        $this->queriesOf($step); // what is read once per process is read here
        $listener = app(PartnerOrderAlert::class);
        $with = $this->queriesOf($step);

        // The same without the partner's code: no listener, and its other reads of the flag taken off the count
        $this->app->instance(PartnerOrderAlert::class, new class extends PartnerOrderAlert
        {
            public function __construct() {}

            public function handleCreated(\App\Events\OrderCreated $event): void {}

            public function handleMoved(\App\Events\OrderStatusUpdated $event): void {}

            public function handleCancelled(\App\Events\OrderCancelled $event): void {}
        });
        $without = array_values(array_filter($this->queriesOf($step), fn (string $query) => !$this->readsTheFlag($query)));
        $this->app->instance(PartnerOrderAlert::class, $listener);

        $this->assertGreaterThan(0, count($without));
        $this->assertLessThanOrEqual(1, count(array_filter($with, $this->readsTheFlag(...))), implode("\n", $with));
        $this->assertLessThanOrEqual(count($without) + 1, count($with), 'more than without: ' . implode("\n", array_diff($with, $without)));
        $this->assertSame([], array_values(array_filter($with, fn (string $query) => str_contains($query, 'order_alert'))));
    }

    /** A switch in the middle of the same request is seen, and the next request or job reads again. */
    public function test_the_flag_read_once_is_not_kept_longer_than_the_request(): void
    {
        event(new \App\Events\OrderCreated($off = $this->makeOrder(OrderStatus::NEW)));
        DB::table('features')->updateOrInsert(['name' => Features::PARTNER_APP, 'scope' => 'App\\Models\\Store|' . $this->store->id], ['value' => 'true']);
        event(new \App\Events\OrderCreated($same = $this->makeOrder(OrderStatus::NEW)));
        $this->app->forgetScopedInstances(); // as the queue worker does before each job, and every request starts
        event(new \App\Events\OrderCreated($next = $this->makeOrder(OrderStatus::NEW)));
        $this->assertSame([$next->id], DB::table('order_alerts')->pluck('order_id')->all());
        $this->partnerApp(false);
        event(new \App\Events\OrderCreated($last = $this->makeOrder(OrderStatus::NEW)));
        $this->assertSame(0, DB::table('order_alerts')->whereIn('order_id', [$off->id, $same->id, $last->id])->count());
    }

    /**
     * @return list<string> every query of the step, with its bindings
     */
    private function queriesOf(string $step): array
    {
        $order = $step === 'create' ? null : $this->makeOrder(OrderStatus::NEW);
        $customer = User::query()->findOrFail($this->customer->id);
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        match ($step) {
            'create' => $this->checkout($customer, 1),
            'move' => $this->move($order, ['status' => 'accepted']),
            'cancel' => $this->move($order, ['status' => 'rejected', 'reason' => 'other']),
            'detail' => $this->withToken($this->token)->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->assertJsonMissingPath('data.next_statuses'),
            'job' => [$this->checkout($customer, 1), $this->move($order, ['status' => 'accepted']), $this->move($order, ['status' => 'canceled', 'reason' => 'other'])],
        };
        DB::disableQueryLog();

        return array_map(fn (array $query) => $query['query'] . ' ' . json_encode($query['bindings']), DB::getQueryLog());
    }

    private function move(Order $order, array $to): void
    {
        $this->withToken($this->token)->postJson("/api/v1/orders/{$order->uuid}/status", $to)->assertOk();
    }

    private function readsTheFlag(string $query): bool
    {
        return str_contains($query, 'from "features"') && str_contains($query, '"' . Features::PARTNER_APP . '"');
    }
}
