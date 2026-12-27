<?php

namespace Tests\Feature\CustomerApp;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Events\OrderCreated;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Services\Auth\TokenService;
use App\Services\Idempotency\IdempotencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Auth\CustomerApp\CustomerAppFlow;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Phase 9, C0-S2 (plan 3.3 and 6.2): GET /checkout/attempts/{key}, what became of the caller's POST /orders whose
 * answer was lost. Asked by both hosts of the client, the app and the Mini App, so it does not hang on the app's
 * switch (off in every test here but one). Real processes killed at the worst moment: CheckoutAttemptConcurrencyTest.
 */
class CheckoutAttemptTest extends TestCase
{
    use AppCheckout;
    use CustomerAppFlow;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    private const KEY = '0190a3b0-0000-7000-8000-00000000c0a1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->assertFalse(config('customer_app.enabled'));
    }

    /** The worker died after the order had been committed, before the answer was stored */
    private function loseTheAnswer(string $key = self::KEY): void
    {
        $this->assertSame(1, IdempotencyKey::where('key', $key)->update(['response_status' => null, 'response_body' => null, 'response_content_type' => null]));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hosts(): array
    {
        return ['the Mini App' => ['miniAppToken'], 'the app' => ['appToken']];
    }

    #[DataProvider('hosts')]
    public function test_an_order_whose_answer_was_lost_is_found_by_its_key(string $host): void
    {
        $token = $this->{$host}($this->customer);
        $placed = $this->place($token, self::KEY)->assertCreated()->json('data');
        $this->loseTheAnswer();
        // Long after any lock of a running request
        $this->travel(3)->hours();

        $found = $this->attempt($token, self::KEY)->assertOk();

        // Cash: nothing to pay online, no link in the answer
        $found->assertExactJson(['success' => true, 'message' => '', 'data' => [
            'state' => 'placed', 'order_uuid' => $placed['order_uuid'], 'order_number' => $placed['order_number'], 'status' => 'new',
        ]]);
        $this->assertSame(1, Order::count());

        // The state is the order's of now
        Order::sole()->forceFill(['status' => OrderStatus::PREPARING])->save();
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.status', 'preparing');
    }

    public function test_an_order_whose_answer_did_arrive_is_found_as_well(): void
    {
        $token = $this->miniAppToken($this->customer);
        $placed = $this->place($token, self::KEY)->assertCreated()->json('data.order_uuid');

        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.state', 'placed')->assertJsonPath('data.order_uuid', $placed);
    }

    #[DataProvider('hosts')]
    public function test_an_unpaid_online_order_comes_with_its_payment_link(string $host): void
    {
        $token = $this->{$host}($this->customer);
        $placed = $this->place($token, self::KEY, ['payment_method' => 'click'])->assertCreated()->json('data');
        $this->loseTheAnswer();

        $found = $this->attempt($token, self::KEY);
        $this->assertMatchesFixture('attempts.200.placed.json', $found);
        $this->assertSame($placed['payment_url'], $found->json('data.payment_url'));
        $this->assertTrue(now()->parse($placed['payment_expires_at'])->equalTo($found->json('data.payment_expires_at')));

        // Paid, or no longer payable: no link to pay it a second time
        Order::sole()->forceFill(['payment_status' => PaymentStatus::PAID])->save();
        $this->assertArrayNotHasKey('payment_url', $this->attempt($token, self::KEY)->assertOk()->json('data'));
        Order::sole()->forceFill(['payment_status' => PaymentStatus::PENDING, 'status' => OrderStatus::CANCELED])->save();
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.status', 'canceled')->assertJsonMissingPath('data.payment_url')->assertJsonMissingPath('data.payment_expires_at');
    }

    /** A POST /orders with a key the client was told "not placed" about: refused for good, whatever its body */
    private function assertAbandoned(string $token, string $key = self::KEY): void
    {
        [$orders, $stock] = [Order::count(), $this->variant->fresh()->stock];
        foreach ([[], ['payment_method' => 'click'], ['expected_total' => '1']] as $body) {
            $this->place($token, $key, $body)->assertStatus(409)->assertHeaderMissing('Idempotent-Replayed')
                ->assertExactJson(CustomerContractTest::fixture('order.409.attempt_abandoned.json'));
        }
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($token, $key));
        $this->assertSame([$orders, $stock], [Order::count(), $this->variant->fresh()->stock]);
    }

    #[DataProvider('hosts')]
    public function test_a_key_that_was_said_to_have_placed_nothing_never_does(string $host): void
    {
        $token = $this->{$host}($this->customer);

        // The request is still in a queue; the client asks, hears "not placed" and orders with a new key
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($token, self::KEY));
        $this->place($token, (string) Str::uuid(), ['payment_method' => 'click'])->assertCreated();

        // Then the request comes through
        $this->assertAbandoned($token);
        $this->assertSame(1, Order::count());
    }

    public function test_a_refused_order_leaves_its_key_free_until_it_is_asked_about(): void
    {
        $token = $this->miniAppToken($this->customer);
        $this->place($token, self::KEY, ['expected_total' => '1'])->assertStatus(422);
        $this->place($token, self::KEY)->assertCreated();

        $this->place($token, $other = (string) Str::uuid(), ['expected_total' => '1'])->assertStatus(422);
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($token, $other));
        $this->assertAbandoned($token, $other);
    }

    public function test_asking_leaves_one_row_a_key_for_as_long_as_any_key_and_none_for_a_wrong_one(): void
    {
        $token = $this->miniAppToken($this->customer);
        for ($i = 0; $i < 3; $i++) {
            $this->attempt($token, self::KEY)->assertNotFound();
        }
        $this->attempt($token, 'not-a-uuid')->assertNotFound();

        $row = IdempotencyKey::sole();
        $this->assertSame([$this->customer->id, 'orders.store', self::KEY], [$row->actor_id, $row->scope, $row->key]);
        $this->assertTrue(now()->addHours(24)->diffInSeconds($row->expires_at, true) < 5);

        $this->travel(25)->hours();
        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_somebody_elses_key_is_the_same_404(): void
    {
        $this->place($this->miniAppToken($this->customer), self::KEY)->assertCreated();
        $stranger = $this->miniAppToken($this->makeCustomer());

        $this->assertMatchesFixture('attempts.404.json', $this->attempt($stranger, self::KEY));
        $this->assertSame($this->attempt($stranger, (string) Str::uuid())->getContent(), $this->attempt($stranger, self::KEY)->getContent());
        // Asking about it took nothing from its owner, before the order (here: a second key) or after it
        $this->attempt($stranger, $second = (string) Str::uuid())->assertNotFound();
        $owner = $this->miniAppToken($this->customer);
        $this->place($owner, $second)->assertCreated();
        $this->attempt($owner, self::KEY)->assertOk()->assertJsonPath('data.state', 'placed');
        $this->attempt($owner, $second)->assertOk()->assertJsonPath('data.state', 'placed');
        // Nor the store's own people, who may read the order itself
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($this->miniAppToken($this->owner), self::KEY));
    }

    public function test_asking_about_somebody_elses_request_at_work_says_and_changes_nothing(): void
    {
        $this->place($owner = $this->miniAppToken($this->customer), self::KEY)->assertCreated();
        $row = IdempotencyKey::sole();
        // At work, then dead: its owner may still send it again
        foreach ([60, -5] as $locked) {
            $row->forceFill(['response_status' => null, 'response_body' => null, 'resource_id' => null, 'locked_until' => now()->addSeconds($locked)])->save();
            $state = $row->fresh()->getAttributes();

            $this->assertMatchesFixture('attempts.404.json', $this->attempt($this->miniAppToken($this->makeCustomer()), self::KEY));
            $this->assertSame($state, $row->fresh()->getAttributes());
        }
        $this->place($owner, self::KEY)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
    }

    public function test_the_callers_key_of_another_endpoint_is_no_checkout_attempt(): void
    {
        $this->place($token = $this->miniAppToken($this->customer), self::KEY)->assertCreated();
        IdempotencyKey::sole()->update(['scope' => 'pos.orders.open']);

        $this->attempt($token, self::KEY)->assertNotFound();
    }

    public function test_a_request_still_at_work_is_in_progress_and_one_that_died_is_not_placed(): void
    {
        config(['menu.idempotency.wait_seconds' => 0]);
        $token = $this->miniAppToken($this->customer);
        $this->place($token, self::KEY)->assertCreated();
        // As a request that has claimed the key and has placed nothing yet
        DB::table('idempotency_keys')->update(['response_status' => null, 'response_body' => null, 'resource_id' => null, 'locked_until' => now()->addSeconds(60)]);
        $this->variant->refresh();

        $this->assertMatchesFixture('attempts.200.in_progress.json', $this->attempt($token, self::KEY));
        $this->place($token, self::KEY)->assertStatus(409);

        // Its time is over: it died. Said so, and a repeat of it that is still on its way places nothing either
        $this->travel(61)->seconds();
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($token, self::KEY));
        $this->assertAbandoned($token);

        $before = Order::count();
        $this->place($token, (string) Str::uuid())->assertCreated();
        $this->assertSame($before + 1, Order::count());
    }

    public function test_after_not_placed_was_said_a_request_that_was_only_slow_can_place_nothing(): void
    {
        $token = $this->miniAppToken($this->customer);
        $said = 'nothing';

        // The first request is held up past its lock (here: while it validates the body) and the client asks meanwhile
        DB::listen(function ($query) use (&$said) {
            if ($said === 'nothing' && str_contains($query->sql, 'from "stores"')) {
                $said = null;
                $this->travel(61)->seconds();
                $said = app(IdempotencyService::class)->attemptOf($this->customer, 'orders.store', self::KEY);
            }
        });

        $this->place($token, self::KEY)->assertStatus(409)->assertExactJson(CustomerContractTest::fixture('order.409.attempt_abandoned.json'));
        $this->assertNull($said, 'the client was told that nothing was placed');
        $this->assertSame(0, Order::count());
        $this->assertSame(10, $this->variant->fresh()->stock);
        $this->assertAbandoned($token);
        $this->place($token, (string) Str::uuid())->assertCreated();
        $this->assertSame(1, Order::count());
    }

    public function test_a_key_is_known_for_a_day(): void
    {
        $token = $this->miniAppToken($this->customer);
        $this->place($token, self::KEY)->assertCreated();

        $this->travel(23)->hours();
        $this->attempt($token, self::KEY)->assertOk();
        $this->travel(61)->minutes();
        $this->attempt($token, self::KEY)->assertNotFound();
    }

    public function test_an_order_placed_by_the_release_before_is_found_by_its_stored_answer(): void
    {
        $token = $this->miniAppToken($this->customer);
        $placed = $this->place($token, self::KEY)->assertCreated()->json('data.order_uuid');
        IdempotencyKey::query()->update(['resource_id' => null]);
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.state', 'placed')->assertJsonPath('data.order_uuid', $placed);

        // Without an answer: the only order the person placed between the key's claim and its mark is the key's own
        $this->loseTheAnswer();
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.state', 'placed')->assertJsonPath('data.order_uuid', $placed);
    }

    /**
     * Review m3: a key of the release before resource_id whose answer was never stored. Its own order is between the
     * two times of its row, so one order there is certain; anything else is not, and "not placed" would be wrong.
     */
    public function test_an_order_of_the_release_before_is_not_guessed(): void
    {
        $token = $this->miniAppToken($this->customer);
        $unknown = fn () => $this->assertMatchesFixture('attempts.200.in_progress.json', $this->attempt($token, self::KEY));
        $this->travelTo(now()->startOfSecond());
        $mine = $this->place($token, self::KEY)->assertCreated()->json('data.order_uuid');
        IdempotencyKey::query()->update(['resource_id' => null]);
        $this->loseTheAnswer();
        // It took three seconds
        IdempotencyKey::query()->toBase()->update(['updated_at' => now()->addSeconds(3)]);
        $order = Order::sole();
        // Somebody else's order of that moment, and the person's own just before and just after it, change nothing
        foreach ([[$this->makeCustomer(), 1], [$this->customer, -1], [$this->customer, 4]] as [$who, $seconds]) {
            $this->makeOrder(OrderStatus::NEW, ['user_id' => $who->id])->forceFill(['created_at' => $order->created_at->copy()->addSeconds($seconds)])->save();
        }
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.order_uuid', $mine);

        // A second order of the person's in that time
        $second = $this->makeOrder(OrderStatus::NEW, ['user_id' => $this->customer->id]);
        foreach ([0, 3] as $seconds) {
            $second->forceFill(['created_at' => $order->created_at->copy()->addSeconds($seconds)])->save();
            $unknown();
        }
        // Also when one of the two is in the archive
        $second->delete();
        $unknown();
        $second->forceDelete();
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.order_uuid', $mine);

        // The only order there belongs to another key of theirs: by its id, or by its answer
        $other = IdempotencyKey::sole()->replicate()->fill(['key' => (string) Str::uuid(), 'resource_id' => $order->id]);
        $other->save();
        $unknown();
        $other->fill(['resource_id' => null, 'response_status' => 201, 'response_body' => json_encode(['data' => ['order_uuid' => $mine]])])->save();
        $unknown();
        $other->delete();

        // None at all: the order is with another account now
        $order->forceFill(['user_id' => $this->makeCustomer()->id])->save();
        $unknown();
    }

    /** Review m2: 404 not_found is a promise, and this key did place an order */
    public function test_a_key_whose_order_is_no_longer_the_callers_is_never_said_to_have_placed_nothing(): void
    {
        $token = $this->miniAppToken($this->customer);
        $this->place($token, self::KEY, ['payment_method' => 'click'])->assertCreated();
        $placed = ['success' => true, 'message' => '', 'data' => ['state' => 'placed']];

        // Moved to another account (two accounts of one person joined): placed, and nothing about the order itself
        Order::sole()->forceFill(['user_id' => $this->makeCustomer()->id])->save();
        $this->attempt($token, self::KEY)->assertOk()->assertExactJson($placed);
        // By the stored answer of the release before too
        $id = IdempotencyKey::sole()->resource_id;
        IdempotencyKey::query()->update(['resource_id' => null]);
        $this->attempt($token, self::KEY)->assertOk()->assertExactJson($placed);
        IdempotencyKey::query()->update(['resource_id' => $id + 1000]);
        $this->attempt($token, self::KEY)->assertOk()->assertExactJson($placed);

        // The key still replays its first answer, it was never made dead
        $this->place($token, self::KEY, ['payment_method' => 'click'])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Order::count());
    }

    /** Review M1: taken back or run again under the running code, which writes resource_id with every keyed order */
    #[AsSchemaOwner]
    public function test_the_migration_taken_back_or_run_again_stops_no_order(): void
    {
        $token = $this->miniAppToken($this->customer);
        $migration = require database_path('migrations/2027_01_10_100200_add_resource_id_to_idempotency_keys_table.php');

        foreach (['down', 'up', 'up', 'down'] as $step) {
            $migration->{$step}();
            $placed = $this->place($token, $key = (string) Str::uuid())->assertCreated()->json('data.order_uuid');
            $this->loseTheAnswer($key);
            $this->attempt($token, $key)->assertOk()->assertJsonPath('data.order_uuid', $placed);
        }
        $this->assertSame(4, Order::count());
    }

    /** Review m9: one time in one format, whoever says it */
    public function test_the_time_to_pay_is_written_as_the_order_and_its_payment_link_write_it(): void
    {
        $token = $this->appToken($this->customer);
        $placed = $this->place($token, self::KEY, ['payment_method' => 'click'])->assertCreated()->json('data');
        $this->loseTheAnswer();

        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', $placed['payment_expires_at']);
        $this->assertSame($placed['payment_expires_at'], $this->attempt($token, self::KEY)->json('data.payment_expires_at'));
        $this->assertSame($placed['payment_expires_at'], $this->with($token, 'POST', "/orders/{$placed['order_uuid']}/payment-link")->assertOk()->json('data.expires_at'));
        $this->assertSame(1, preg_match('/\+00:00$/', CustomerContractTest::fixture('attempts.200.placed.json')['data']['payment_expires_at']));
    }

    /**
     * Review m8: asking about keys nobody sent writes a row each (the key is made dead). A person needs a few a day;
     * past the limit the answer promises nothing, so nothing is written.
     */
    public function test_a_person_makes_so_many_keys_dead_a_day_and_then_nothing_is_promised(): void
    {
        $token = $this->miniAppToken($this->customer);
        $ask = fn () => $this->attempt($token, (string) Str::uuid());
        for ($i = 1; $i < IdempotencyService::ABANDONED_A_DAY; $i++) {
            $ask()->assertNotFound();
        }
        $this->attempt($token, self::KEY)->assertNotFound();

        $this->assertMatchesFixture('attempts.200.in_progress.json', $this->attempt($token, $unsent = (string) Str::uuid()));
        $this->assertSame(IdempotencyService::ABANDONED_A_DAY, IdempotencyKey::count());
        // No promise was made of that key: an order sent with it is placed, and found
        $this->place($token, $unsent)->assertCreated();
        $this->attempt($token, $unsent)->assertOk()->assertJsonPath('data.state', 'placed');
        // One that was promised stays dead
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($token, self::KEY));
        $this->place($token, self::KEY)->assertStatus(409);
        // A request that died has its row already: its key is made dead as ever
        IdempotencyKey::where('key', $unsent)->update(['response_status' => null, 'response_body' => null, 'resource_id' => null, 'locked_until' => now()->subSecond()]);
        $this->assertMatchesFixture('attempts.404.json', $this->attempt($token, $unsent));

        // Somebody else has their own number, and tomorrow is another day
        $this->attempt($this->miniAppToken($this->makeCustomer()), (string) Str::uuid())->assertNotFound();
        $this->travel(24 * 60 + 1)->minutes();
        $ask()->assertNotFound();
    }

    public function test_the_limit_of_questions_is_counted_apart_from_every_other(): void
    {
        $this->withMiddleware(ThrottleRequests::class);
        $token = $this->miniAppToken($this->customer);
        $this->place($token, self::KEY)->assertCreated();
        // Another route of 60 a minute, used up by the same person
        Route::middleware(['api', 'auth:sanctum', 'throttle:60,1'])->get('/api/v1/test-other-route', fn () => 'ok');
        for ($i = 0; $i < 60; $i++) {
            $this->with($token, 'GET', '/test-other-route')->assertOk();
        }
        $this->with($token, 'GET', '/test-other-route')->assertStatus(429);

        $this->attempt($token, self::KEY)->assertOk()->assertHeader('X-RateLimit-Limit', 60)->assertHeader('X-RateLimit-Remaining', 59);
    }

    public function test_an_order_stays_placed_when_announcing_it_fails(): void
    {
        $token = $this->miniAppToken($this->customer);
        // After the commit: the queue is down, a listener breaks
        Event::listen(OrderCreated::class, fn () => throw new \RuntimeException('queue is down'));

        $placed = $this->place($token, self::KEY)->assertCreated()->assertJsonPath('success', true)->json('data.order_uuid');

        $this->assertSame($placed, Order::sole()->uuid);
        $this->attempt($token, self::KEY)->assertOk()->assertJsonPath('data.order_uuid', $placed);
        $this->place($token, self::KEY)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Order::count());
    }

    public function test_only_a_signed_in_person_may_ask_and_not_without_end(): void
    {
        $uri = '/api/v1/checkout/attempts/' . self::KEY;
        $this->getJson($uri)->assertStatus(401);

        // A PIN session on a till is no customer
        $staff = $this->owner->createToken('staff-session', [TokenService::STAFF_SESSION_ABILITY])->plainTextToken;
        $this->with($staff, 'GET', '/checkout/attempts/' . self::KEY)->assertStatus(403);

        $token = $this->miniAppToken($this->customer);
        foreach (['not-a-uuid', self::KEY . 'x', '1'] as $key) {
            $this->attempt($token, $key)->assertNotFound()->assertJsonMissingPath('data.reason');
        }

        $this->withMiddleware(ThrottleRequests::class);
        $other = $this->miniAppToken($this->makeCustomer());
        for ($i = 0; $i < 60; $i++) {
            $this->attempt($token, self::KEY)->assertNotFound();
        }
        $this->attempt($token, self::KEY)->assertStatus(429);
        $this->attempt($other, self::KEY)->assertNotFound();
    }

    public function test_the_answer_is_the_same_with_the_app_switched_on(): void
    {
        $token = $this->miniAppToken($this->customer);
        $this->place($token, self::KEY)->assertCreated();
        $off = $this->attempt($token, self::KEY)->assertOk()->getContent();

        config(['customer_app.enabled' => true]);
        $this->assertSame($off, $this->attempt($token, self::KEY)->assertOk()->getContent());
        $this->assertSame(UserRole::CUSTOMER, $this->customer->fresh()->role);
    }
}
