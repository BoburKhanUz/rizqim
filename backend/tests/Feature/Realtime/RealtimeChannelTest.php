<?php

namespace Tests\Feature\Realtime;

use App\Domain\Realtime\Broadcasting\RevisionLogBroadcaster;
use App\Domain\Realtime\Broadcasting\RevisionPusherBroadcaster;
use App\Domain\Realtime\ChangeRevision;
use App\Domain\Realtime\Health\RealtimeHealth;
use App\Domain\Realtime\Heartbeat\SendRealtimeHeartbeat;
use App\Enums\OrderStatus;
use App\Events\Broadcast\OrderCreatedBroadcast;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Pusher\Pusher;
use RuntimeException;
use Tests\Feature\StaffOrderFixtures;
use Tests\TestCase;

/**
 * Wave M2: every broadcast carries `rev` (the channel's change token after the change), the heartbeat reaches every
 * occupied staff channel with its token and proves the path for RealtimeHealth, GET /api/v1/realtime tells clients
 * whether to rely on real-time, and a repeated channel subscription is signed from the cache without the database.
 */
class RealtimeChannelTest extends TestCase
{
    use RefreshDatabase;
    use StaffOrderFixtures;

    private const KEY = 'test-app-key';

    private const SECRET = 'test-app-secret';

    /** What the fake Reverb client was asked: triggered, batches; what it answers: channels, fail */
    private \stdClass $calls;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => self::KEY,
            'broadcasting.connections.reverb.secret' => self::SECRET,
            'broadcasting.connections.reverb.app_id' => '1001',
        ]);

        $this->calls = (object) ['triggered' => [], 'batches' => [], 'channels' => [], 'fail' => false];
        $calls = $this->calls;
        $pusher = new class(self::KEY, self::SECRET, '1001', $calls) extends Pusher
        {
            public function __construct(string $key, string $secret, string $id, private \stdClass $calls)
            {
                parent::__construct($key, $secret, $id);
            }

            public function trigger($channels, string $event, $data, array $params = [], bool $already_encoded = false): object
            {
                $this->calls->triggered[] = ['channels' => (array) $channels, 'event' => $event, 'data' => $data];

                return (object) [];
            }

            public function triggerBatch(array $batch = [], bool $already_encoded = false): object
            {
                $this->calls->batches[] = $batch;

                return (object) [];
            }

            /** Reverb's GET /channels, decoded (the heartbeat asks for arrays) */
            public function get(string $path, array $params = [], $associative = false)
            {
                if ($this->calls->fail) {
                    throw new RuntimeException('Reverb is down');
                }
                $prefix = (string) ($params['filter_by_prefix'] ?? '');
                $channels = [];
                foreach ($this->calls->channels as $name) {
                    if (str_starts_with($name, $prefix)) {
                        $channels[$name] = [];
                    }
                }

                return ['channels' => $channels];
            }
        };

        $manager = app(BroadcastManager::class);
        $manager->purge('reverb');
        $manager->extend('reverb', fn () => new RevisionPusherBroadcaster($pusher));
        // The channels were registered at boot on the tests' null driver: register them on this one too
        require base_path('routes/channels.php');
    }

    public function test_the_reverb_and_log_drivers_stamp_rev(): void
    {
        // A freshly resolved manager (as in every request) builds the stamping drivers
        $this->app->forgetInstance(BroadcastManager::class);
        $manager = $this->app->make(BroadcastManager::class);
        $this->assertInstanceOf(RevisionPusherBroadcaster::class, $manager->connection('reverb'));
        $this->assertInstanceOf(RevisionLogBroadcaster::class, $manager->connection('log'));
    }

    public function test_an_order_event_carries_each_channels_token_after_the_change(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        event(new OrderCreatedBroadcast($order));

        $sent = collect($this->calls->triggered)->firstWhere('event', 'order.created');
        $this->assertNotNull($sent, 'the event reached the broadcaster');
        $revisions = app(ChangeRevision::class);
        $rev = $sent['data']['rev'];
        $this->assertSame($revisions->branch($this->branch->id), $rev["pos-branch.{$this->branch->id}"]);
        $this->assertSame($revisions->branch($this->branch->id), $rev["branch.{$this->branch->id}"]);
        $this->assertSame($revisions->store($this->store->id), $rev["store.{$this->store->id}"]);
        $channels = array_map(fn ($c) => preg_replace('/^private-/', '', (string) $c), $sent['channels']);
        $this->assertEqualsCanonicalizing($channels, array_keys($rev), 'one token per channel the event goes to');
        $this->assertSame((string) $order->uuid, $sent['data']['order']['uuid'], 'the original payload is kept');
    }

    public function test_the_heartbeat_reaches_occupied_staff_channels_with_their_token_and_proves_the_path(): void
    {
        $this->assertSame('degraded', app(RealtimeHealth::class)->status()['status'], 'no heartbeat yet');

        $this->calls->channels = ["private-pos-branch.{$this->branch->id}", "private-store.{$this->store->id}", "private-user.{$this->customer->id}"];
        (new SendRealtimeHeartbeat)->handle();

        $events = array_merge(...$this->calls->batches);
        $this->assertSame(["private-pos-branch.{$this->branch->id}", "private-store.{$this->store->id}"], array_column($events, 'channel'), 'staff channels only');
        $first = json_decode($events[0]['data'], true);
        $this->assertSame(SendRealtimeHeartbeat::EVENT, $events[0]['name']);
        $this->assertSame(30, $first['interval']);
        $this->assertSame([("pos-branch.{$this->branch->id}") => app(ChangeRevision::class)->branch($this->branch->id)], $first['rev']);

        $status = app(RealtimeHealth::class)->status();
        $this->assertTrue($status['live']);
        $this->assertSame(2, $status['channels']);

        // A backed-up broadcasts queue is not live, whatever the heartbeat says
        config(['realtime.queue_backlog_threshold' => -1]);
        $this->assertFalse(app(RealtimeHealth::class)->status()['live']);
        config(['realtime.queue_backlog_threshold' => 500]);

        // Reverb down: nothing recorded, so the status goes stale
        $this->calls->fail = true;
        $this->travel(3)->minutes();
        (new SendRealtimeHeartbeat)->handle();
        $this->assertSame('degraded', app(RealtimeHealth::class)->status()['status']);
    }

    /**
     * The real pusher-php client against Reverb's HTTP answers: a prefix with no subscriber is `{"channels": []}` (a
     * JSON list, not an object), another prefix may answer garbage or an error; the remaining prefixes still get their
     * heartbeat, and each event's `data` is encoded once (the client reads an object, like every other event).
     */
    public function test_the_heartbeat_survives_an_empty_or_broken_prefix_and_encodes_its_data_once(): void
    {
        $branch = "private-pos-branch.{$this->branch->id}";
        $store = "private-store.{$this->store->id}";
        $posted = [];
        $answers = [
            'private-pos-branch.' => [200, json_encode(['channels' => [$branch => (object) []]])],
            'private-branch.' => [200, '{"channels":[]}'], // Reverb: no subscriber
            'private-store.' => [200, json_encode(['channels' => [$store => (object) []]])],
        ];
        $handler = function (\Psr\Http\Message\RequestInterface $request) use (&$answers, &$posted) {
            if ($request->getMethod() === 'POST') {
                $posted[] = json_decode((string) $request->getBody(), true);

                return new \GuzzleHttp\Promise\FulfilledPromise(new \GuzzleHttp\Psr7\Response(200, [], '{}'));
            }
            parse_str($request->getUri()->getQuery(), $query);
            [$status, $body] = $answers[$query['filter_by_prefix']];

            return new \GuzzleHttp\Promise\FulfilledPromise(new \GuzzleHttp\Psr7\Response($status, [], $body));
        };
        $client = new \GuzzleHttp\Client(['handler' => \GuzzleHttp\HandlerStack::create($handler)]);
        $pusher = new Pusher(self::KEY, self::SECRET, '1001', ['host' => 'reverb.test', 'scheme' => 'http', 'port' => 8080], $client);
        $manager = app(BroadcastManager::class);
        $manager->purge('reverb');
        $manager->extend('reverb', fn () => new RevisionPusherBroadcaster($pusher));

        (new SendRealtimeHeartbeat)->handle();

        $events = array_merge(...array_column($posted, 'batch'));
        $this->assertSame([$branch, $store], array_column($events, 'channel'), 'an empty prefix does not stop the others');
        $this->assertIsString($events[0]['data'], 'the Pusher protocol carries data as JSON text');
        $data = json_decode($events[0]['data'], true);
        $this->assertIsArray($data, 'encoded once: the client parses it into an object');
        $this->assertSame(30, $data['interval']);
        $this->assertSame(["pos-branch.{$this->branch->id}" => app(ChangeRevision::class)->branch($this->branch->id)], $data['rev']);
        $this->assertTrue(app(RealtimeHealth::class)->status()['live']);

        // A malformed answer and an error answer count as "no channels" for that prefix only
        $answers['private-branch.'] = [200, 'not json'];
        $answers['private-store.'] = [500, 'boom'];
        $posted = [];
        (new SendRealtimeHeartbeat)->handle();
        $this->assertSame([$branch], array_column(array_merge(...array_column($posted, 'batch')), 'channel'));
    }

    public function test_the_status_endpoint_is_public_has_no_database_and_says_when_not_to_rely_on_real_time(): void
    {
        $this->calls->channels = [];
        (new SendRealtimeHeartbeat)->handle();

        DB::enableQueryLog();
        $this->getJson('/api/v1/realtime')->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.live', true)
            ->assertJsonPath('data.heartbeat_seconds', 30)
            ->assertJsonPath('data.silence_seconds', 90)
            ->assertJsonPath('data.poll_seconds', ['live' => 60, 'fallback' => 15])
            ->assertJsonPath('data.reverb.key', self::KEY)
            ->assertJsonPath('data.reverb.host', null);
        $this->assertSame([], DB::getQueryLog(), 'no database');

        config(['broadcasting.default' => 'null']);
        \Illuminate\Support\Facades\Cache::store('array')->forget('realtime:status');
        $this->getJson('/api/v1/realtime')->assertOk()
            ->assertJsonPath('data.status', 'off')
            ->assertJsonPath('data.live', false)
            ->assertJsonPath('data.reverb', null);
    }

    private function subscribe(string $token, string $channel, string $socket)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($token)->postJson('/api/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => $socket]);
    }

    public function test_a_repeated_subscription_is_signed_from_the_cache_and_a_revoked_token_loses_it_at_once(): void
    {
        $token = $this->owner->createToken('test')->plainTextToken;
        $channel = "private-store.{$this->store->id}";

        $this->subscribe($token, $channel, '111.222')->assertOk()
            ->assertJsonPath('auth', self::KEY . ':' . hash_hmac('sha256', '111.222:' . $channel, self::SECRET));

        DB::enableQueryLog();
        $this->subscribe($token, $channel, '333.444')->assertOk()
            ->assertJsonPath('auth', self::KEY . ':' . hash_hmac('sha256', '333.444:' . $channel, self::SECRET));
        $this->assertSame([], DB::getQueryLog(), 'a repeat costs no query');
        DB::disableQueryLog();

        // Another channel of the same token is checked in full (and refused: not this owner's store)
        $this->subscribe($token, 'private-store.' . ($this->store->id + 1000), '333.444')->assertForbidden();
        $this->subscribe($token, 'private-store.' . ($this->store->id + 1000), '333.444')->assertForbidden();

        // Revoked: the remembered grants are dropped with it
        PersonalAccessToken::query()->delete();
        $this->subscribe($token, $channel, '555.666')->assertUnauthorized();

        // A token's ordinary use (last_used_at) keeps them; the TTL ends them
        $token = $this->owner->createToken('test')->plainTextToken;
        $this->subscribe($token, $channel, '111.222')->assertOk();
        PersonalAccessToken::query()->update(['last_used_at' => now()]);
        DB::enableQueryLog();
        $this->subscribe($token, $channel, '111.333')->assertOk();
        $this->assertSame([], DB::getQueryLog(), 'still remembered');
        DB::disableQueryLog();
        $this->travel(61)->seconds();
        DB::enableQueryLog();
        $this->subscribe($token, $channel, '111.444')->assertOk();
        $this->assertNotSame([], DB::getQueryLog(), 'checked in full after the TTL');
        DB::disableQueryLog();
    }

    /**
     * H2-FL: what closes the store reviewers' account is a setting, which moves no epoch: with the grant remembered its app
     * would be back on the store's channel right after the restart that brought the new setting, and stay there.
     */
    public function test_a_closed_reviewers_account_is_not_let_back_in_from_the_cache(): void
    {
        $phone = '+998900000071';
        $reviewer = $this->makeStaff(\App\Enums\UserRole::MANAGER, null, null, ['phone' => null, 'telegram_id' => null]);
        app(\App\Services\Auth\StaffPhoneLoginService::class)->vouch($reviewer, $phone);
        $reviewer->forceFill(['is_app_review' => true])->save();
        config(['staff_review.store_id' => (string) $this->store->id, 'staff_review.apps.partner' => ['enabled' => true, 'phone' => $phone, 'code' => '580317']]);
        $token = $reviewer->createToken('test')->plainTextToken;
        $channel = "private-store.{$this->store->id}";

        $this->subscribe($token, $channel, '111.222')->assertOk();
        config(['staff_review.apps.partner.enabled' => false]);
        $this->subscribe($token, $channel, '333.444')->assertUnauthorized();
    }

    public function test_a_balance_change_keeps_the_grants_and_a_role_change_drops_them(): void
    {
        $token = $this->manager->createToken('test')->plainTextToken;
        $channel = "private-branch.{$this->branch->id}";
        $this->subscribe($token, $channel, '1.1')->assertOk();

        DB::table('users')->where('id', $this->manager->id)->update(['balance' => 1000]);
        DB::enableQueryLog();
        $this->subscribe($token, $channel, '1.2')->assertOk();
        $this->assertSame([], DB::getQueryLog(), 'a balance change takes no channel away');
        DB::disableQueryLog();

        $this->manager->update(['branch_id' => $this->otherBranch->id]);
        $this->subscribe($token, $channel, '1.3')->assertForbidden();
    }

    public function test_without_the_cache_a_revoked_token_is_refused_at_once(): void
    {
        config(['realtime.auth_cache_seconds' => 0]);
        $token = $this->owner->createToken('test')->plainTextToken;
        $channel = "private-store.{$this->store->id}";

        $this->subscribe($token, $channel, '111.222')->assertOk();
        PersonalAccessToken::query()->delete();
        $this->subscribe($token, $channel, '111.333')->assertUnauthorized();
    }

    /** A repeat that is signed from the cache runs no SQL */
    private function assertCached(string $token, string $channel, string $socket, string $what): void
    {
        DB::enableQueryLog();
        $this->subscribe($token, $channel, $socket)->assertOk();
        $this->assertSame([], DB::getQueryLog(), $what);
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    private function assertChecked(string $token, string $channel, string $socket, string $what): \Illuminate\Testing\TestResponse
    {
        DB::enableQueryLog();
        $response = $this->subscribe($token, $channel, $socket);
        $this->assertNotSame([], DB::getQueryLog(), $what);
        DB::disableQueryLog();
        DB::flushQueryLog();

        return $response;
    }

    public function test_one_clients_token_refresh_or_role_change_keeps_everyone_elses_grants(): void
    {
        // M2 review R2-4: before, every deleted token (each 15-minute refresh) dropped every grant platform-wide
        $owner = $this->owner->createToken('owner')->plainTextToken;
        $manager = $this->manager->createToken('manager')->plainTextToken;
        $refreshing = $this->manager->createToken('phone')->plainTextToken;
        $storeChannel = "private-store.{$this->store->id}";
        $branchChannel = "private-branch.{$this->branch->id}";
        $this->subscribe($owner, $storeChannel, '1.1')->assertOk();
        $this->subscribe($manager, $branchChannel, '1.1')->assertOk();
        $this->subscribe($refreshing, $branchChannel, '1.1')->assertOk();

        // The phone refreshes: its old token is deleted. Only that token loses its grant
        PersonalAccessToken::findToken($refreshing)?->delete();
        $this->assertCached($owner, $storeChannel, '1.2', 'another user keeps the grant');
        $this->assertCached($manager, $branchChannel, '1.2', "the same user's other token keeps the grant");
        $this->assertChecked($refreshing, $branchChannel, '1.2', 'the deleted token is checked in full')->assertUnauthorized();

        // The manager moves to another branch: only the manager's grants go
        $this->manager->update(['branch_id' => $this->otherBranch->id]);
        $this->assertCached($owner, $storeChannel, '1.3', "the owner keeps the grant after a manager's move");
        $this->assertChecked($manager, $branchChannel, '1.3', "the manager's grant is dropped")->assertForbidden();

        // A permission override of the store (inserted): that store's grants
        DB::table('role_permission_overrides')->insert(['store_id' => $this->store->id, 'role' => 'manager', 'permission' => 'orders.view', 'allowed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertChecked($owner, $storeChannel, '1.4', 'an override drops the store\'s grants')->assertOk();
    }

    public function test_an_expired_token_is_never_signed_from_the_cache(): void
    {
        // M2 review R2-5: the cached path re-checks the token's expiry
        $issued = $this->owner->createToken('short', ['*'], now()->addSeconds(30));
        $channel = "private-store.{$this->store->id}";
        $this->subscribe($issued->plainTextToken, $channel, '1.1')->assertOk();
        $this->assertCached($issued->plainTextToken, $channel, '1.2', 'remembered while valid');

        $this->travel(31)->seconds();
        $this->assertChecked($issued->plainTextToken, $channel, '1.3', 'checked in full once expired')->assertUnauthorized();
    }
}
