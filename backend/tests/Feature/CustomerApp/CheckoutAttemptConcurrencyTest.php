<?php

namespace Tests\Feature\CustomerApp;

use App\Events\OrderCreated;
use App\Models\Category;
use App\Models\Device;
use App\Models\IdempotencyKey;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Feature\AuditLogCleanup;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/**
 * Phase 9, C0-S2 (plan 3.3) under real processes, each with a database connection of its own: POST /orders killed
 * (SIGKILL) after its commit and before its answer, killed before its commit, sent twice at the same instant, and held
 * up past its lock while the client asks. The fixtures are committed and removed in tearDown (as MenuConcurrencyTest).
 */
class CheckoutAttemptConcurrencyTest extends TestCase
{
    use AppCheckout;
    use AuditLogCleanup;
    use OrderLifecycleFixtures;
    use PurgesStores;

    private string $dir;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpLifecycleStore();
        $this->dir = sys_get_temp_dir() . '/rizqim-attempts-' . uniqid();
        mkdir($this->dir);
        $this->key = (string) Str::uuid();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->unique()->all();
            $orderIds = Order::withTrashed()->where('store_id', $this->store->id)->pluck('id')->all();

            NotificationLog::whereIn('order_id', $orderIds)->orWhereIn('user_id', $userIds)->delete();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('device_account_links')->whereIn('user_id', $userIds)->delete();
            Device::whereIn('user_id', $userIds)->delete();
            $categoryId = $this->product->category_id;
            $this->purgeStores([$this->store->id], $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_a_request_killed_after_the_commit_is_found_by_its_key_and_there_is_one_order(): void
    {
        foreach (['appToken', 'miniAppToken'] as $n => $host) {
            $token = $this->{$host}($this->customer);
            $this->key = (string) Str::uuid();

            // Dies while the order is being announced: the order is committed, the answer neither sent nor stored
            $this->assertSame([''], $this->together([function () use ($token) {
                Event::listen(OrderCreated::class, fn () => posix_kill(getmypid(), SIGKILL));

                return $this->place($token, $this->key);
            }]), 'the process gave an answer');
            $order = Order::where('store_id', $this->store->id)->orderByDesc('id')->firstOrFail();
            $this->assertSame([$n + 1, null], [$this->orders(), IdempotencyKey::where('key', $this->key)->sole()->response_status]);

            foreach ([0, 3600] as $later) {
                $this->travel($later)->seconds();
                $this->attempt($token, $this->key)->assertOk()->assertExactJson(['success' => true, 'message' => '', 'data' => [
                    'state' => 'placed', 'order_uuid' => $order->uuid, 'order_number' => $order->short_code, 'status' => 'new',
                ]]);
                // The same request again places no second one, whatever it is told
                config(['menu.idempotency.wait_seconds' => 0]);
                $this->assertSame(409, $this->place($token, $this->key)->status());
                $this->assertSame($n + 1, $this->orders());
            }
            $this->travelBack();
        }
    }

    public function test_a_request_killed_before_the_commit_is_not_placed_and_the_next_one_is(): void
    {
        $token = $this->appToken($this->customer);
        // Dies with everything written and nothing committed: at the first statement after the order's lines
        $die = function () use ($token) {
            $this->assertSame([''], $this->together([function () use ($token) {
                DB::listen(fn ($query) => str_starts_with($query->sql, 'insert into "order_items"') ? posix_kill(getmypid(), SIGKILL) : null);

                return $this->place($token, $this->key);
            }]), 'the process gave an answer');
        };

        // Not asked about: once the dead request's time is over the same key places the order
        $die();
        $this->assertSame([0, 10], [$this->orders(), $this->variant->fresh()->stock]);
        $this->travel((int) config('menu.idempotency.lock_seconds') + 1)->seconds();
        $placed = $this->place($token, $this->key)->assertCreated()->json('data.order_uuid');
        $this->attempt($token, $this->key)->assertOk()->assertJsonPath('data.order_uuid', $placed);
        $this->assertSame([1, 9], [$this->orders(), $this->variant->fresh()->stock]);
        $this->travelBack();

        // Asked about: nobody can tell a dead request from a slow one before its time is over; then "not placed" is
        // said, the key is dead, and a new one places the order
        $this->key = (string) Str::uuid();
        $die();
        $this->attempt($token, $this->key)->assertOk()->assertJsonPath('data.state', 'in_progress');
        $this->travel((int) config('menu.idempotency.lock_seconds') + 1)->seconds();
        $this->attempt($token, $this->key)->assertNotFound()->assertJsonPath('data.reason', 'not_found');
        $this->place($token, $this->key)->assertStatus(409)->assertJsonPath('data.reason', 'attempt_abandoned');
        $this->place($token, (string) Str::uuid())->assertCreated();
        $this->assertSame([2, 8], [$this->orders(), $this->variant->fresh()->stock]);
    }

    /**
     * The order and the question about it reach a key nobody has used, or one whose request died, at the same instant:
     * the parent holds the key's place, both wait for it and are let go together. Either the order is placed and the
     * question hears of it, or "not placed" is said and the order is refused; never both, never neither.
     */
    public function test_the_order_and_the_question_at_the_same_instant_agree(): void
    {
        $token = $this->appToken($this->customer);
        $won = ['order' => 0, 'question' => 0];
        $hash = $this->hashOfTheOrder($token);
        // One order placed there; plenty for the rounds
        $this->variant->forceFill(['stock' => 50])->save();

        foreach (['new', 'dead'] as $kind) {
            foreach ([0, 1, 2, 3, 4, 5] as $round) {
                $this->key = (string) Str::uuid();
                $before = $this->orders();
                $row = [
                    'scope' => 'orders.store', 'actor_type' => 'user', 'actor_id' => $this->customer->id, 'key' => $this->key,
                    'request_hash' => $hash, 'locked_until' => now()->subSeconds(5), 'expires_at' => now()->addDay(),
                ];
                if ($kind === 'dead') {
                    IdempotencyKey::create($row);
                }

                DB::beginTransaction();
                $kind === 'new' ? IdempotencyKey::create($row) : IdempotencyKey::where('key', $this->key)->lockForUpdate()->first();
                // Each of the two is first in the queue half of the time
                $late = fn (int $i) => usleep($i === $round % 2 ? 0 : 150_000);
                [$order, $question] = $this->together([function () use ($token, $late) {
                    $late(0);

                    return $this->place($token, $this->key);
                }, function () use ($token, $late) {
                    $late(1);

                    return $this->attempt($token, $this->key);
                }], function () use ($kind) {
                    $this->waiting(2);
                    $kind === 'new' ? DB::rollBack() : DB::commit();
                });

                if ($order === '201') {
                    $won['order']++;
                    $this->assertSame('200', $question, "$kind $round");
                    $this->assertContains($this->body(1)['data']['state'], ['in_progress', 'placed']);
                    $this->assertSame($before + 1, $this->orders());
                    $this->attempt($token, $this->key)->assertOk()->assertJsonPath('data.order_uuid', $this->body(0)['data']['order_uuid']);
                } else {
                    $won['question']++;
                    $this->assertSame(['409', 'attempt_abandoned', '404'], [$order, $this->body(0)['data']['reason'] ?? null, $question], "$kind $round");
                    $this->assertSame($before, $this->orders());
                    $this->attempt($token, $this->key)->assertNotFound();
                }
                $this->assertSame(1, IdempotencyKey::where('key', $this->key)->count());
            }
        }

        $this->assertSame(12, array_sum($won));
    }

    public function test_two_requests_with_one_key_at_the_same_instant_place_one_order_and_get_one_answer(): void
    {
        $token = $this->appToken($this->customer);
        $send = fn () => $this->place($token, $this->key);

        // The parent holds the dish: the first request is at work when the second and the question arrive
        DB::beginTransaction();
        ProductVariant::whereKey($this->variant->id)->lockForUpdate()->first();
        $statuses = $this->together([$send, $send, function () use ($token) {
            usleep(400_000);

            return $this->attempt($token, $this->key);
        }], function () {
            usleep(1_200_000);
            DB::commit();
        });

        $this->assertSame(['201', '201', '200'], $statuses);
        $this->assertSame('in_progress', $this->body(2)['data']['state']);
        $this->assertSame($this->body(0), $this->body(1));
        $this->assertSame([1, 9], [$this->orders(), $this->variant->fresh()->stock]);
        $this->attempt($token, $this->key)->assertOk()->assertJsonPath('data.order_uuid', $this->body(0)['data']['order_uuid']);
    }

    public function test_not_placed_is_never_said_of_an_order_that_is_just_being_committed(): void
    {
        $token = $this->appToken($this->customer);
        $flag = "{$this->dir}/marked";

        // The request has marked its key and is about to commit; the question comes after its time was over
        $statuses = $this->together([function () use ($token, $flag) {
            DB::listen(function ($query) use ($flag) {
                if (str_starts_with($query->sql, 'update "idempotency_keys"') && !file_exists($flag)) {
                    touch($flag);
                    usleep(1_500_000);
                }
            });

            return $this->place($token, $this->key);
        }, function () use ($token, $flag) {
            for ($i = 0; $i < 200 && !file_exists($flag); $i++) {
                usleep(50_000);
            }
            $this->travel(120)->seconds();

            return $this->attempt($token, $this->key);
        }]);

        $this->assertSame(['201', '200'], $statuses);
        $this->assertSame(['placed', $this->body(0)['data']['order_uuid']], [$this->body(1)['data']['state'], $this->body(1)['data']['order_uuid']]);
        $this->assertSame(1, $this->orders());
    }

    /** The hash the server keeps of place()'s request (a key of a request that died must fit the one that comes again) */
    private function hashOfTheOrder(string $token): string
    {
        $this->place($token, $key = (string) Str::uuid())->assertCreated();

        return IdempotencyKey::where('key', $key)->sole()->request_hash;
    }

    /** Until so many sessions of this database wait for a lock (pg_locks only: it is not cached in a transaction) */
    private function waiting(int $sessions): void
    {
        for ($i = 0; $i < 600; $i++) {
            if ((int) DB::selectOne('select count(distinct pid) as n from pg_locks where not granted and (database is null or database = (select oid from pg_database where datname = current_database()))')->n >= $sessions) {
                return;
            }
            usleep(50_000);
        }
        $this->fail("{$sessions} session(s) should be waiting for a lock");
    }

    private function orders(): int
    {
        return Order::where('store_id', $this->store->id)->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function body(int $i): array
    {
        return json_decode((string) file_get_contents("{$this->dir}/body-{$i}"), true, 32, JSON_THROW_ON_ERROR);
    }

    /**
     * Each request in a process of its own; the HTTP statuses, '' for a process that died before it had an answer.
     *
     * @param  list<callable(): \Illuminate\Testing\TestResponse>  $requests
     * @return list<string>
     */
    private function together(array $requests, ?callable $meanwhile = null): array
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        $pids = [];
        foreach ($requests as $i => $request) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                $this->runChild($i, $request);
            }
            $pids[] = $pid;
        }
        if ($meanwhile) {
            $meanwhile();
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        foreach (array_keys($requests) as $i) {
            $this->assertFileDoesNotExist("{$this->dir}/error-{$i}", (string) @file_get_contents("{$this->dir}/error-{$i}"));
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/status-{$i}"), array_keys($requests));
    }

    /**
     * In the child: a connection of its own (the parent's socket is never used or closed here) and an exit that skips
     * PHPUnit's shutdown.
     */
    private function runChild(int $i, callable $request): never
    {
        static $inherited = [];

        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            $response = $request();
            file_put_contents("{$this->dir}/body-{$i}", (string) $response->getContent());
            file_put_contents("{$this->dir}/status-{$i}", (string) $response->getStatusCode());
        } catch (\Throwable $e) {
            file_put_contents("{$this->dir}/error-{$i}", (string) $e);
        }

        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }
}
