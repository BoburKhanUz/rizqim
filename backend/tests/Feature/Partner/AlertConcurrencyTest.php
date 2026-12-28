<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\Jobs\SendAlertRing;
use App\Domain\Partner\Alerts\Jobs\SendAlertSms;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Alerts\Push\AlertFcmClient;
use App\Domain\Partner\Alerts\Push\AlertPusher;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Events\OrderCreated;
use App\Models\Category;
use App\Models\Device;
use App\Models\IdempotencyKey;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\SmsSessionProof;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use App\Services\Push\PushContent;
use App\Services\Push\PushOutcome;
use App\Services\Push\PushStatus;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 8, H0-S1 under real concurrency (forked processes, each with its own connection, as MenuConcurrencyTest): two
 * workers never ring twice for one step, an answer and a ring that cross end in silence, two people cannot both leave
 * their branch, a cap holds to the message, and an order never waits for the alarm. Fixtures are committed and removed
 * in tearDown.
 */
class AlertConcurrencyTest extends TestCase
{
    use \Tests\Feature\AuditLogCleanup;
    use \Tests\Support\PurgesStores;
    use PartnerFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        Http::fake();
        // The clock stands still in every process: a step is due when the test says so
        Carbon::setTestNow(now()->startOfSecond());
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
        $this->dir = sys_get_temp_dir() . '/rizqim-alerts-' . uniqid();
        mkdir($this->dir);

        $this->app->bind(AlertPusher::class, fn ($app) => new class($app->make(AlertFcmClient::class), "{$this->dir}/sent") extends AlertPusher
        {
            public function __construct(AlertFcmClient $fcm, private string $file)
            {
                parent::__construct($fcm);
            }

            public function send(Device $device, PushContent $content): PushOutcome
            {
                file_put_contents($this->file, $content->data['event'] . " {$device->id} " . ($content->data['seq'] ?? '') . "\n", FILE_APPEND | LOCK_EX);

                return new PushOutcome(PushStatus::SENT);
            }
        });
        $this->app->bind(SmsServiceInterface::class, fn () => new class("{$this->dir}/sent") implements SmsServiceInterface
        {
            public function __construct(private string $file) {}

            public function send(string $phone, string $message, ?int $ttlSeconds = null): bool
            {
                file_put_contents($this->file, "sms\n", FILE_APPEND | LOCK_EX);

                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            NotificationLog::whereIn('user_id', $userIds)->delete();
            // Those that a journal names go after it
            Device::whereIn('user_id', $userIds)->whereNotIn('id', OrderAlertDelivery::query()->whereNotNull('device_id')->select('device_id'))
                ->whereNotIn('id', DB::table('audit_logs')->whereNotNull('device_id')->select('device_id'))->delete();
            $categoryId = $this->product->category_id;
            $this->purgeStoreJournals([$this->store->id], $userIds);
            Device::whereIn('user_id', $userIds)->delete();
            $this->purgeStores([$this->store->id], $userIds);
            DB::table('features')->where('scope', 'App\\Models\\Store|' . $this->store->id)->delete();
            Category::whereKey($categoryId)->forceDelete();
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_workers_racing_for_one_step_ring_each_phone_once(): void
    {
        $phones = [$this->phone($this->manager), $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'second')];
        $alert = $this->alert();
        $results = $this->race(4, function () use ($alert) {
            app(AlertEngine::class)->step($alert->id);
        }, fn () => OrderAlert::query()->whereKey($alert->id)->lockForUpdate()->first());

        $this->assertSame(['ok', 'ok', 'ok', 'ok'], $results);
        $this->assertEqualsCanonicalizing(array_map(fn (Device $phone) => "ring {$phone->id} 1", $phones), $this->sent());
        $this->assertSame([1, 2], [$alert->refresh()->rings_sent, OrderAlertDelivery::query()->where('alert_id', $alert->id)->rings()->count()]);
    }

    public function test_only_one_of_the_workers_takes_the_step(): void
    {
        $this->phone($this->manager);
        $alert = $this->alert();
        // What each worker sends on, counted: a second chain of steps would ring in step with the first for ever
        $results = $this->race(4, function () use ($alert) {
            Bus::fake([SendAlertRing::class, RingOrderAlert::class]);
            app(AlertEngine::class)->step($alert->id);

            return Bus::dispatched(SendAlertRing::class)->count() . '+' . Bus::dispatched(RingOrderAlert::class)->count();
        }, fn () => OrderAlert::query()->whereKey($alert->id)->lockForUpdate()->first());
        sort($results);
        $this->assertSame(['0+0', '0+0', '0+0', '1+1'], $results);
    }

    public function test_one_rings_job_given_to_two_workers_rings_once(): void
    {
        $phone = $this->phone($this->manager);
        $alert = $this->alert(['rings_sent' => 1, 'tier' => 1, 'next_ring_at' => now()->addSeconds(30)]);
        $results = $this->race(3, function () use ($alert, $phone) {
            SendAlertRing::dispatch($alert->id, $phone->id, $this->manager->id, 1, 1);
        }, fn () => OrderAlert::query()->whereKey($alert->id)->lockForUpdate()->first());
        $this->assertSame(['ok', 'ok', 'ok'], $results);
        $this->assertSame(["ring {$phone->id} 1"], $this->sent());
    }

    public function test_an_answer_that_crosses_a_ring_leaves_the_phone_quiet(): void
    {
        $phone = $this->phone($this->manager);
        for ($round = 0; $round < 4; $round++) {
            $order = $this->makeOrder(OrderStatus::NEW);
            $alert = $this->alert([], $order);
            $results = $this->race(2, function (int $i) use ($alert, $order) {
                $i === 0 ? app(AlertEngine::class)->step($alert->id) : $this->setStatus($order, $this->manager, 'accepted')->assertOk();
            }, fn () => OrderAlert::query()->whereKey($alert->id)->lockForUpdate()->first(), 100_000);
            $this->assertSame(['ok', 'ok'], $results);

            if ($alert->refresh()->state === OrderAlertState::RINGING) {
                // The listener gave up waiting for the row: its fallback step was not due either way
                app(AlertEngine::class)->step($alert->id);
            }
            $this->assertSame(OrderAlertState::ACKED, $alert->refresh()->state);
            $sent = $this->sent();
            if ($sent !== []) {
                $this->assertSame("stop {$phone->id}", trim((string) end($sent)), implode(' | ', $sent));
            }
        }
    }

    public function test_two_people_press_seen_at_once_and_both_hear_who_was_first(): void
    {
        $order = $this->makeOrder(OrderStatus::ACCEPTED, ['payment_method' => 'click', 'payment_status' => 'paid']);
        $alert = $this->alert(['kind' => OrderAlertKind::SEEN], $order);
        $results = $this->race(2, function (int $i) use ($alert) {
            return $this->actingAs($i === 0 ? $this->manager : $this->owner, 'sanctum')->postJson("/api/v1/staff/alerts/{$alert->id}/ack")->assertOk()->json('data.acked_by.id');
        }, fn () => OrderAlert::query()->whereKey($alert->id)->lockForUpdate()->first());

        $this->assertSame([(string) $alert->refresh()->acked_by], array_values(array_unique($results)));
        $this->assertSame(2, $alert->version);
    }

    public function test_two_people_who_leave_at_the_same_moment_cannot_both_go(): void
    {
        $second = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $this->phone($this->manager);
        $this->phone($second);
        $results = $this->race(2, function (int $i) use ($second) {
            // One goes away, the other switches the branch off: one lock for both
            $this->actingAs($i === 0 ? $this->manager : $second, 'sanctum');
            $response = $i === 0
                ? $this->putJson('/api/v1/me/order-alert-away', ['minutes' => 60])
                : $this->putJson('/api/v1/me/order-alert-subscriptions', ['subscriptions' => [['branch_id' => null, 'mode' => 'off']]]);

            return $response->status();
            // Both have looked who else listens before either can write: only the lock around both keeps one of them back
        }, fn () => DB::statement('LOCK TABLE order_alert_subscriptions IN SHARE MODE'), 1_500_000);

        sort($results);
        $this->assertSame(['200', '409'], $results);
        $this->assertSame(1, OrderAlertSubscription::query()->where('store_id', $this->store->id)->count());
    }

    public function test_the_listener_and_the_sweep_open_one_alert(): void
    {
        $phone = $this->phone($this->manager);
        $order = $this->makeOrder(OrderStatus::NEW);
        $results = $this->race(3, function (int $i) use ($order) {
            $i === 0 ? event(new OrderCreated($order)) : app(OrderAlerts::class)->open($order, OrderAlertKind::ACCEPT);
        }, fn () => null);
        $this->assertSame(['ok', 'ok', 'ok'], $results);
        $this->assertSame(1, OrderAlert::query()->where('order_id', $order->id)->count());
        $this->assertSame(["ring {$phone->id} 1"], $this->sent());
    }

    public function test_the_last_sms_of_the_day_is_sent_once(): void
    {
        config(['partner.alerts.sms.store_daily_limit' => 1]);
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $alerts = array_map(fn () => $this->alert(['next_ring_at' => now()->addSeconds(30)]), range(0, 2));
        $results = $this->race(3, function (int $i) use ($alerts) {
            SendAlertSms::dispatch($alerts[$i]->id, $this->manager->id);
            // All three have counted before any can write
        }, fn () => DB::statement('LOCK TABLE order_alert_deliveries IN SHARE MODE'), 1_500_000);
        $this->assertSame(['ok', 'ok', 'ok'], $results);
        $this->assertSame(['sms'], $this->sent());
        $this->assertSame(2, OrderAlertDelivery::query()->where('store_id', $this->store->id)->where('provider_status', 'dropped')->count());
    }

    public function test_an_order_is_accepted_and_placed_while_someone_holds_the_alarms_row(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $alert = $this->alert([], $order);
        // The parent lets go only after the child is done: a listener that waited for the row would never end
        $results = $this->race(1, function () use ($order) {
            Bus::fake([RingOrderAlert::class]); // a worker's, not the request's
            $this->setStatus($order, $this->manager, 'accepted')->assertOk();
            Bus::assertDispatchedTimes(RingOrderAlert::class, 1);
        }, fn () => OrderAlert::query()->whereKey($alert->id)->lockForUpdate()->first(), null);
        $this->assertSame(['ok'], $results);
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status);
        $this->assertSame(OrderAlertState::RINGING, $alert->refresh()->state);
        app(AlertEngine::class)->step($alert->id);
        $this->assertSame([OrderAlertState::ACKED, $this->manager->id], [$alert->refresh()->state, $alert->acked_by], 'the next step makes it good');

        // The order's own row held (a store that accepts this very moment): the checkout's listener gives up too
        $fresh = Order::withoutEvents(fn () => $this->makeOrder(OrderStatus::NEW));
        $results = $this->race(1, fn () => event(new OrderCreated($fresh)), fn () => Order::query()->whereKey($fresh->id)->lockForUpdate()->first(), null);
        $this->assertSame(['ok'], $results);
        $this->assertSame(0, OrderAlert::query()->where('order_id', $fresh->id)->count(), 'the sweep opens it if it still waits');
    }

    /**
     * Whoever takes a person out of the store, or erases them, holds their row first and then ends their sessions. A
     * sign-in with the code wants the same two: it waits for the row before it holds anything the other will ask for.
     */
    #[DataProvider('proofs')]
    public function test_a_sign_in_waits_for_the_persons_row_with_nothing_of_theirs_in_its_hands(bool $proved): void
    {
        app(StaffPhoneLoginService::class)->vouch($this->manager, $number = '+998901112233');
        $phone = $this->phone($this->manager);
        $issued = app(TokenService::class)->issuePair($this->manager, $phone);
        if ($proved) {
            app(SmsSessionProof::class)->record($this->manager, $phone, $number);
        }
        $signIn = fn () => $this->postJson('/api/v1/auth/phone/select-account', [
            'selection_token' => app(StaffPhoneLoginService::class)->issueTicket($number, new Collection([$this->manager])),
            'user_id' => $this->manager->id, 'device' => ['type' => 'partner_mobile', 'uuid' => $phone->uuid, 'name' => 'Telefon'],
        ]);
        $results = $this->race(2, function (int $i) use ($signIn, $phone) {
            if ($i === 0) {
                return $signIn()->status();
            }
            usleep(600_000); // the sign-in is waiting by now

            return DB::transaction(fn () => Device::query()->whereKey($phone->id)->lock('for update nowait')->pluck('id')->count()
                + RefreshToken::query()->where('device_id', $phone->id)->whereNull('revoked_at')->lock('for update nowait')->pluck('id')->count());
        }, fn () => User::query()->whereKey($this->manager->id)->lockForUpdate()->first(), 1_500_000);

        $this->assertSame(['200', '2'], $results);
        $this->assertNotNull(RefreshToken::query()->where('token_hash', TokenService::hash($issued->refreshToken))->sole()->revoked_at, 'and the sign-in went through afterwards');
        $this->assertTrue(app(SmsSessionProof::class)->holderKnows($this->manager->refresh()));
    }

    /** @return array<string, array{bool}> */
    public static function proofs(): array
    {
        return ['the first sign-in with the code' => [false], 'one more' => [true]];
    }

    /**
     * @return list<string>
     */
    private function sent(): array
    {
        $lines = @file("{$this->dir}/sent", FILE_IGNORE_NEW_LINES) ?: [];
        @unlink("{$this->dir}/sent");

        return array_map('trim', $lines);
    }

    /**
     * Forks `$count` children that each do `$work` on a connection of their own while the parent holds what `$hold`
     * locked, for `$holdFor` microseconds (null: until every child has ended, 30 s at most). Returns what each gave
     * back ('ok' for nothing) or its error.
     *
     * @param  callable(int): mixed  $work
     * @param  callable(): mixed  $hold
     * @return list<string>
     */
    private function race(int $count, callable $work, callable $hold, ?int $holdFor = 700_000): array
    {
        $pids = [];
        DB::beginTransaction();
        $hold();

        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');

            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    // The parent's open transaction is not the child's: what waits for a commit would wait for ever
                    $this->app['db.transactions']->rollback(DB::getDefaultConnection(), 0);
                    $this->app['auth']->forgetGuards();
                    $given = $work($i);
                    $result = is_scalar($given) ? (string) $given : 'ok';
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$this->dir}/result-{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }

            $pids[] = $pid;
        }

        if ($holdFor === null) {
            $until = microtime(true) + 30;
            while ($pids !== [] && microtime(true) < $until) {
                $pids = array_values(array_filter($pids, fn (int $pid) => pcntl_waitpid($pid, $status, WNOHANG) === 0));
                usleep(20_000);
            }
            foreach ($pids as $pid) {
                posix_kill($pid, SIGKILL); // still waiting for the parent's lock: no result, the test fails on it
            }
        } else {
            usleep($holdFor);
        }
        DB::commit();

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $results = array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $count - 1));
        array_map('unlink', glob("{$this->dir}/result-*") ?: []);

        return $results;
    }
}
