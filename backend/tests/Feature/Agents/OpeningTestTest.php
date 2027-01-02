<?php

namespace Tests\Feature\Agents;

use App\Actions\Order\CreateOrderAction;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Opening\FinishTestOrder;
use App\Domain\Agents\Opening\OpeningDoor;
use App\Domain\Agents\Opening\OpeningTest;
use App\Domain\Agents\Opening\TestOrder;
use App\Domain\Agents\Opening\TestOrderSweep;
use App\Domain\Agents\Places\PlacePresenter;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Today\TodayFigures;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Jobs\SendTelegramRequest;
use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\Device;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Orders\Attention\UnacceptedOrdersSource;
use App\Services\Admin\Orders\OrderSlaWatcher;
use App\Services\Admin\Orders\StoreQualityService;
use App\Services\Admin\Today\PlatformStatsCalculator;
use App\Services\Order\CancellationReportService;
use App\Services\Order\CustomerReportService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Services\Order\OwnerAnalyticsService;
use App\Services\Order\OwnerQualityService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** The test order before an opening: the one door into a hidden restaurant, what ends it, and that nothing of it is ever counted. */
class OpeningTestTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;
    use SentPlaces;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->prepareSentPlaces();
        config(['agents.test_order_minutes' => 7]);
    }

    public function test_the_staff_take_it_on_and_it_is_gone(): void
    {
        $agent = $this->makeAgent();
        $place = $this->approvedPlace($agent);
        Queue::fake([FinishTestOrder::class]);
        $answer = $this->send($place);
        AgentContract::assertAnswers('agents.test_order', $answer);
        $answer->assertJsonPath('data', ['state' => 'waiting', 'expires_at' => now()->addMinutes(7)->toIso8601String(), 'passed_at' => null]);

        $order = $this->orderOf($place);
        $this->assertEquals(['SINOV BUYURTMA', 'cash', 'pickup', OrderStatus::NEW, $agent->user_id, '3000.00'], [$order->notes, $order->payment_method, $order->order_type->value, $order->status, $order->user_id, (string) $order->total_price]);
        $this->assertSame(OrderAlertState::RINGING, OrderAlert::query()->where('order_id', $order->id)->sole()->state);
        $this->assertSame('waiting', $this->seen($place)['state']);
        AgentContract::assertAnswers('agents.test_order.409.test_running', $this->send($place));

        $this->moveOrder($this->staffOf($place, 'manager'), $order, 'accepted')->assertOk()->assertJsonPath('data.status', 'accepted');
        $passed = ['state' => 'passed', 'expires_at' => null, 'passed_at' => now()->toIso8601String()];
        $this->assertSame($passed, $this->seen($place));
        $this->assertSame(['approved', 'test_passed'], $place->events()->pluck('kind')->map(fn ($kind) => $kind->value)->all());
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status);

        $this->finish($place);
        $order->refresh();
        $this->assertSame([OrderStatus::CANCELED, CancelReason::OTHER->value, null], [$order->status, $order->cancel_reason->value ?? $order->cancel_reason, $order->cancelled_by]);
        // What stops the phones is queued and reads the order: not at once
        $this->finish($place);
        $this->assertNotSoftDeleted($order);
        $this->travel(OpeningTest::FORGOTTEN_AFTER_S + 1)->seconds();
        $this->finish($place);
        $this->assertSoftDeleted($order);

        // Once is enough: another tap sends nothing
        $this->send($place)->assertOk()->assertJsonPath('data', $passed);
        $this->assertSame(1, Order::withTrashed()->where('store_id', $order->store_id)->count());
    }

    /** Whatever the staff tapped first, and whoever else moved it. */
    public function test_only_the_restaurants_own_people_pass_it(): void
    {
        $agent = $this->makeAgent();
        Queue::fake([FinishTestOrder::class]);

        $refused = $this->approvedPlace($agent);
        $this->send($refused)->assertOk();
        $this->moveOrder($this->staffOf($refused), $this->orderOf($refused), 'rejected', ['reason' => 'other', 'note' => 'Sinov'])->assertOk();
        $this->assertSame('not_accepted', $this->seen($refused)['state']);
        // And another may be sent at once
        $this->send($refused)->assertOk()->assertJsonPath('data.state', 'waiting');

        $byOffice = $this->approvedPlace($agent);
        $this->send($byOffice)->assertOk();
        app(OrderStatusService::class)->transition($this->orderOf($byOffice), OrderStatus::ACCEPTED, User::forceCreate(['name' => 'Ofis xodimi', 'role' => UserRole::SUPER_ADMIN->value]));
        $this->assertNull($byOffice->refresh()->test_passed_at);
    }

    public function test_one_nobody_takes_ends_by_itself(): void
    {
        $agent = $this->makeAgent();
        $place = $this->approvedPlace($agent);
        $this->send($place)->assertOk();
        $order = $this->orderOf($place);
        $sweep = app(TestOrderSweep::class);

        $this->travel(6)->minutes();
        $this->assertSame(1, $sweep->run());
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);

        $this->travel(1)->minutes();
        $this->assertSame(['state' => 'not_accepted', 'expires_at' => null, 'passed_at' => null], $this->seen($place));
        $this->artisan('agents:sweep')->expectsOutput('test orders: 1')->assertSuccessful();
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
        $this->assertSame(OrderAlertState::VOID, OrderAlert::query()->where('order_id', $order->id)->sole()->state);
        $this->travel(2)->minutes();
        $sweep->run();
        $this->assertSoftDeleted($order);
        $this->assertSame(0, $sweep->run());
        $this->send($place)->assertOk()->assertJsonPath('data.state', 'waiting');
    }

    /** Nobody else would: it rings in the restaurant, is among its orders and can be given to nobody. */
    public function test_one_that_waits_when_the_agents_are_switched_off_is_taken_back(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $this->send($place)->assertOk();
        $order = $this->orderOf($place);
        $other = $this->approvedPlace($this->makeAgent());
        $this->send($other)->assertOk();
        config(['agents.enabled' => false]);

        // The job in the queue, and the sweep where it was lost
        $this->travel(8)->minutes();
        (new FinishTestOrder((int) $other->id))->handle(app(OpeningTest::class));
        $this->assertSame([OrderStatus::CANCELED, OrderStatus::NEW], [$this->orderOf($other)->status, $order->refresh()->status]);
        $this->artisan('agents:sweep')->expectsOutput('test orders: 2')->assertSuccessful();
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
        $this->travel(2)->minutes();
        $this->artisan('agents:sweep')->assertSuccessful();
        $this->assertSoftDeleted($order);

        // Nothing is out: one question, and no more
        DB::enableQueryLog();
        $this->artisan('agents:sweep')->doesntExpectOutputToContain('test orders')->assertSuccessful();
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_it_can_never_be_delivered(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        Queue::fake([FinishTestOrder::class]);
        $this->send($place)->assertOk();
        $order = $this->orderOf($place);
        $owner = $this->staffOf($place);
        foreach (['accepted', 'preparing', 'ready'] as $status) {
            $this->moveOrder($owner, $order, $status)->assertOk();
        }
        $this->moveOrder($owner, $order, 'delivered')->assertStatus(422);
        foreach ([null, $owner] as $actor) {
            try {
                app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::DELIVERED, $actor);
                $this->fail('Delivered');
            } catch (OrderTransitionException) {
                $this->assertSame(OrderStatus::READY, $order->refresh()->status);
            }
        }
        $this->finish($place);
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
    }

    public function test_every_refusal(): void
    {
        $agent = $this->makeAgent();
        $this->send($this->sentPlace($agent))->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');
        $this->send($this->approvedPlace($this->makeAgent()), $agent)->assertNotFound();

        $place = $this->approvedPlace($agent);
        $store = $this->storeOf($place);
        $branch = Branch::query()->where('store_id', $store->id)->sole();
        // The cheapest is switched off in the branch: the next one; nothing left: nothing to order
        $tea = ProductVariant::query()->where('price', 3000)->whereRelation('product', 'store_id', $store->id)->sole();
        BranchProductVariant::query()->create(['branch_id' => $branch->id, 'variant_id' => $tea->id, 'is_active' => false]);
        $this->send($place)->assertOk();
        $this->assertSame('35000.00', (string) $this->orderOf($place)->total_price);
        $this->travel(1)->hours();
        ProductVariant::query()->whereRelation('product', 'store_id', $store->id)->update(['is_active' => false]);
        AgentContract::assertAnswers('agents.test_order.409.no_dish', $this->send($place));
        ProductVariant::query()->whereRelation('product', 'store_id', $store->id)->update(['is_active' => true]);

        // Somebody at the restaurant has shut it
        $open = $store->payment_settings;
        $store->forceFill(['is_open' => false])->save();
        AgentContract::assertAnswers('agents.test_order.409.store_closed_now', $this->send($place));
        $store->forceFill(['is_open' => true, 'payment_settings' => $open])->save();

        // Stopped by the office before it was opened
        $store->forceFill(['status' => StoreStatus::SUSPENDED])->save();
        $this->send($place)->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');
        $store->forceFill(['status' => StoreStatus::PENDING])->save();
        $this->send($place)->assertOk();
    }

    /** A restaurant that only delivers, with a smallest order. */
    public function test_a_restaurant_that_gives_nothing_out_at_the_door(): void
    {
        $place = $this->approvedPlace($this->makeAgent(), work: ['pickup' => false]);
        $this->storeOf($place)->forceFill(['min_order_amount' => 10000])->save();
        $this->send($place)->assertOk()->assertJsonPath('data.state', 'waiting');
        $this->assertSame('12000.00', (string) $this->orderOf($place)->total_price);
    }

    /** The owner has come in before the opening and takes cards alone. */
    public function test_a_restaurant_that_has_switched_cash_off(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $store = $this->storeOf($place);
        $store->update(['payment_settings' => ['cash' => ['enabled' => false], 'click' => ['enabled' => true]] + $store->payment_settings]);
        $this->send($place)->assertOk()->assertJsonPath('data.state', 'waiting');
        $this->assertSame('cash', $this->orderOf($place)->payment_method);

        // Nobody else: the same restaurant once it is open
        $store->forceFill(['status' => StoreStatus::ACTIVE, 'is_active' => true])->save();
        $this->app['auth']->forgetGuards();
        $answer = $this->withToken(User::factory()->create(['role' => UserRole::CUSTOMER])->createToken('x')->plainTextToken)->postJson('/api/v1/orders', [
            'store_id' => $store->id, 'type' => 'pickup', 'branch_id' => Branch::query()->where('store_id', $store->id)->value('id'), 'payment_method' => 'cash',
            'items' => [['variant_id' => ProductVariant::query()->whereRelation('product', 'store_id', $store->id)->value('uuid'), 'quantity' => 1]],
        ]);
        $answer->assertStatus(400)->assertJsonPath('message', "Restoran naqd to'lov qabul qilmaydi.");
    }

    /** The checkout says many of its refusals in plain words; each is an answer to the agent. */
    public function test_what_else_the_checkout_refuses(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $store = $this->storeOf($place);
        Log::spy();

        // Its till has gone silent
        config(['marketplace.reachability.enabled' => true]);
        $store->forceFill(['marketplace_offline_minutes' => 5])->save();
        $till = Device::query()->create(['name' => 'Kassa', 'type' => 'pos', 'status' => 'active', 'store_id' => $store->id, 'branch_id' => Branch::query()->where('store_id', $store->id)->value('id'), 'token_hash' => hash('sha256', 'sinov'), 'last_seen_at' => now()->subHour()]);
        $this->send($place)->assertStatus(409)->assertJsonPath('data.reason', 'store_closed_now');
        Log::shouldNotHaveReceived('warning');
        $till->forceFill(['last_seen_at' => now()])->save();

        // One nobody has thought of here: written down
        $limit = $store->credit_limit;
        $store->forceFill(['credit_limit' => '-1.00', 'debt_balance' => '5.00'])->save();
        $this->send($place)->assertStatus(409)->assertJsonPath('data.reason', 'no_dish');
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['place'] === $place->id && str_contains($context['refusal'], 'qabul qilmayapti'));
        $store->forceFill(['credit_limit' => $limit, 'debt_balance' => '0.00'])->save();
        $this->send($place)->assertOk();
    }

    public function test_a_fault_of_the_checkout_is_no_refusal(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $this->mock(CreateOrderAction::class)->shouldReceive('execute')->andThrow(new \RuntimeException('Nosoz'));
        $this->send($place)->assertStatus(500);
        $this->assertNull($place->refresh()->test_order_id);
    }

    public function test_payload_cannot_open_it(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $store = $this->storeOf($place);
        $dish = ProductVariant::query()->whereRelation('product', 'store_id', $store->id)->firstOrFail();
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $body = ['store_id' => $store->id, 'type' => 'pickup', 'branch_id' => Branch::query()->where('store_id', $store->id)->value('id'), 'payment_method' => 'cash', 'items' => [['variant_id' => $dish->uuid, 'quantity' => 1]], 'notes' => TestOrder::NOTE];
        foreach ([[], ['door' => true], ['door' => ['place' => $place->id]], ['test' => true], ['opening' => true]] as $trick) {
            $this->app['auth']->forgetGuards();
            $answer = $this->withToken($customer->createToken('x')->plainTextToken)->postJson('/api/v1/orders', $body + $trick);
            $this->assertGreaterThanOrEqual(400, $answer->status());
            $this->assertStringContainsString('hozircha buyurtma qabul qilmayapti', (string) $answer->getContent());
        }
        $this->assertSame(0, Order::withTrashed()->where('store_id', $store->id)->count());

        // Made in one place alone
        $makers = array_filter(iterator_to_array(new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())), '/\.php$/')),
            fn ($file) => str_contains((string) file_get_contents((string) $file), 'new OpeningDoor'));
        $this->assertSame([app_path('Domain/Agents/Opening/OpeningTest.php')], array_values(array_map(strval(...), $makers)));
    }

    public function test_the_door_is_of_one_hidden_restaurant(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $store = $this->storeOf($place);
        $door = new OpeningDoor($place);
        $this->assertTrue($door->opens($store));
        $this->assertFalse($door->opens($this->storeOf($this->approvedPlace($this->makeAgent()))));
        foreach ([StoreStatus::SUSPENDED, StoreStatus::REJECTED, StoreStatus::ACTIVE, StoreStatus::FINANCE_HOLD] as $status) {
            $this->assertFalse($door->opens((clone $store)->forceFill(['status' => $status])), $status->value);
        }
        config(['agents.enabled' => false]);
        $this->assertFalse($door->opens($store));
    }

    /** A customer who writes the same words orders as anybody else. */
    public function test_the_words_alone_make_no_test_order(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->assertFalse(TestOrder::is((new Order())->forceFill(['notes' => TestOrder::NOTE, 'user_id' => $customer->id])));
        $agent = $this->makeAgent();
        $this->assertTrue(TestOrder::is((new Order())->forceFill(['notes' => TestOrder::NOTE, 'user_id' => $agent->user_id])));
        DB::enableQueryLog();
        $this->assertFalse(TestOrder::is((new Order())->forceFill(['notes' => 'Piyozsiz', 'user_id' => $agent->user_id])));
        $this->assertSame([], DB::getQueryLog());
    }

    /** While it waits nobody in the control centre is called because of it; with the agents off the lists are as they were. */
    public function test_the_office_is_not_called_for_it(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        config(['agents.test_order_minutes' => 600]);
        $this->send($place)->assertOk();
        $this->travel(3)->hours();
        $order = $this->orderOf($place);
        OrderAlert::query()->where('order_id', $order->id)->sole()->forceFill(['state' => OrderAlertState::EXPIRED, 'next_ring_at' => null, 'closed_at' => now()])->save();
        $source = app(UnacceptedOrdersSource::class);
        $this->assertSame(0, app(OrderSlaWatcher::class)->run());
        $this->assertSame(0, $source->collect(5)['count']);

        config(['agents.enabled' => false]);
        $this->assertSame(1, $source->collect(5)['count']);
        $this->assertSame(1, app(OrderSlaWatcher::class)->run());
    }

    /**
     * The whole database before a test order and after it: only the order itself (deleted), what hangs on it and the journals
     * differ. No money, ledger, commission, keshbek, receipt, stock, customer or settlement row is new or changed.
     */
    public function test_it_leaves_no_trace(): void
    {
        config(['services.telegram.bot_token' => '1:token']);
        Queue::fake([SendTelegramRequest::class, FinishTestOrder::class]);
        $place = $this->approvedPlace($this->makeAgent());
        $store = $this->storeOf($place);
        $owner = $this->staffOf($place);
        $owner->createToken('panel');
        $rows = $this->everything();
        $figures = $this->figures($store);

        $this->send($place)->assertOk();
        $order = $this->orderOf($place);
        $this->moveOrder($owner, $order, 'accepted')->assertOk();
        $this->moveOrder($owner, $order, 'preparing')->assertOk();
        $this->moveOrder($owner, $order, 'ready')->assertOk();
        $this->finish($place);
        $this->travel(2)->minutes();
        $this->finish($place);
        $this->assertSoftDeleted($order);

        $this->assertEquals($figures, $this->figures($store));
        $changed = array_keys(array_diff_assoc($this->everything(), $rows));
        sort($changed);
        $this->assertSame([
            'agent_place_events', 'agent_places', 'audit_logs', 'order_alerts', 'order_items', 'order_status_histories', 'orders', 'payments', 'personal_access_tokens', 'telegram_actions',
        ], $changed);
        // The one payment row says that no money came, and the alarm is of the kind nobody counts
        $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->whereIn('status', ['paid', 'success', 'completed', 'refunded'])->count());
        $this->assertSame(['void'], DB::table('order_alerts')->where('order_id', $order->id)->pluck('state')->all());
    }

    /** @return array<string, string> table => what its rows come to */
    private function everything(): array
    {
        $tables = DB::table('pg_tables')->where('schemaname', 'public')->where('tablename', 'not like', 'audit_logs_%')->orderBy('tablename')->pluck('tablename');

        return $tables->mapWithKeys(fn (string $table) => [$table => (string) DB::table($table, 't')->selectRaw("coalesce(md5(string_agg(t::text, '|' order by t::text)), '') as sum")->value('sum')])->all();
    }

    /** @return array<string, mixed> */
    private function figures(Store $store): array
    {
        $today = CarbonImmutable::now('Asia/Tashkent')->startOfDay();
        $analytics = app(OwnerAnalyticsService::class);
        $orders = $analytics->ordersBetween($store->id, null, $today, $today);

        return [
            'platform' => app(PlatformStatsCalculator::class)->aggregate($today, $today->addDay()),
            'quality' => app(StoreQualityService::class)->report($store->id),
            'owner_quality' => app(OwnerQualityService::class)->report($store, null, $today, $today),
            'cancellations' => app(CancellationReportService::class)->report($store, null, $today, $today),
            'customers' => app(CustomerReportService::class)->report($store, null, $today, $today),
            'sales' => $analytics->groupTotals($orders),
            'dishes' => $analytics->topProductRows($orders),
            'today' => array_diff_key(app(TodayFigures::class)->of($store, null), ['computed_at' => 1]),
        ];
    }

    private function send(AgentPlace $place, ?Agent $agent = null): TestResponse
    {
        return $this->agentJson($agent ?? $place->agent, 'POST', "places/{$place->uuid}/test-order");
    }

    /** What the agent's screen shows of it. */
    private function seen(AgentPlace $place): array
    {
        return app(TenantContext::class)->closed(fn () => Agents::rows(fn () => PlacePresenter::place($place->refresh())))['checks']['test_order'];
    }

    private function orderOf(AgentPlace $place): Order
    {
        return Order::query()->findOrFail($place->refresh()->test_order_id);
    }

    private function finish(AgentPlace $place): void
    {
        (new FinishTestOrder($place->id))->handle(app(OpeningTest::class));
    }
}
