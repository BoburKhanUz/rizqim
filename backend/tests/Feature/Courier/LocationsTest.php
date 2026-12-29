<?php

namespace Tests\Feature\Courier;

use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Domain\Courier\Tracking\IngestToken;
use App\Domain\Realtime\ChangeRevision;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Services\Admin\System\FeatureFlagAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md 7.5, "Eski nuqtalar va bufer", "Smenani boshlash"): what the phone is given, what is
 * taken of what it sends, and what is left of it: the newest point alone, for three minutes, in redis-geo.
 */
class LocationsTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->gps();
    }

    public function test_the_phone_is_given_its_token_and_the_numbers(): void
    {
        $phone = $this->phone($this->courier);
        $start = $this->startShift($phone, ['location_enabled' => true])->assertOk();
        CourierContract::assertMatches('courier.shift_start.tracking', $start->json());
        $me = $this->api($phone, 'GET', 'me')->assertOk();
        CourierContract::assertMatches('courier.me.tracking', $me->json());
        foreach ([$start, $me] as $answer) {
            $claims = IngestToken::read((string) $answer->json('data.ingest.token')) ?? $this->fail('not a token of ours');
            $this->assertSame([(int) $this->shiftOf($this->courier)?->id, (int) $phone['device']->id], [$claims->shiftId, $claims->deviceId]);
            $this->assertStringEndsWith('/api/v1/courier/locations', $answer->json('data.ingest.url'));
            $this->locate($answer->json('data.ingest.token'), [])->assertOk();
        }

        // Another phone of the courier, and nobody's shift: nothing to track with, the numbers all the same
        $other = $this->phone($this->courier);
        $this->assertNull($this->api($other, 'GET', 'me')->assertOk()->json('data.ingest'));
        $this->api($phone, 'POST', 'shift/end')->assertOk();
        $me = $this->api($phone, 'GET', 'me')->assertOk();
        $this->assertNull($me->json('data.ingest'));
        $this->assertNotNull($me->json('data.gps'));
    }

    /** The answer of shift/start is kept in PostgreSQL for a repeat: the token is not, and the repeat has one all the same. */
    public function test_no_token_and_no_place_is_in_any_table(): void
    {
        $phone = $this->phone($this->courier);
        $key = ['Idempotency-Key' => '0198c0de-0000-7000-8000-0000000000aa'];
        $body = ['device_uuid' => $phone['device']->uuid, 'notifications_enabled' => true, 'location_enabled' => true];
        $token = $this->api($phone, 'POST', 'shift/start', $body, $key)->assertOk()->json('data.ingest.token');
        $again = $this->api($phone, 'POST', 'shift/start', $body, $key)->assertOk();
        $this->assertNotNull(IngestToken::read((string) $again->json('data.ingest.token')));
        $this->api($phone, 'GET', 'me')->assertOk();
        $this->locate($token, [$this->at(41.28433, 69.20518)])->assertOk()->assertJsonPath('data.accepted', 1);

        foreach (Schema::getTables() as $table) {
            $name = $table['schema'] . '.' . $table['name'];
            if (in_array($table['schema'], ['pg_catalog', 'information_schema'], true)) {
                continue;
            }
            foreach (DB::table($name)->get() as $row) {
                $text = (string) json_encode($row);
                foreach ([explode('.', $token)[6], '41.28433', '69.20518', 'v1.' . $this->shiftOf($this->courier)?->id . '.'] as $secret) {
                    $this->assertStringNotContainsString($secret, $text, $name);
                }
            }
        }

        // A repeat after the end of the shift opens nothing
        $this->api($phone, 'POST', 'shift/end')->assertOk();
        $this->assertNull($this->api($phone, 'POST', 'shift/start', $body, $key)->assertOk()->json('data.ingest'));
    }

    public function test_a_store_that_requires_tracking_refuses_a_phone_that_does_not_allow_it(): void
    {
        $phone = $this->phone($this->courier);
        // Off by default (decided in K3-F): whoever refuses the location works all the same
        $this->startShift($phone, ['location_enabled' => false])->assertOk();
        $this->api($phone, 'POST', 'shift/end')->assertOk();

        $this->settings(['tracking_required' => true]);
        $phone = $this->phone($this->courier);
        $refused = $this->startShift($phone, ['location_enabled' => false])->assertStatus(422);
        $this->assertSame(CourierContract::response('courier.shift_start.422.tracking_required'), $refused->json());
        $this->assertFalse($this->shiftOf($this->courier)?->isOpen());

        // An app from before K3 says nothing: not refused, and nothing is known of it
        $this->startShift($phone)->assertOk();
        $this->assertNull($this->record());
        $this->api($phone, 'POST', 'shift/end')->assertOk();

        $this->settings(['tracking_required' => false]);
        $this->startShift($phone, ['location_enabled' => false])->assertOk();
        $this->assertNull($this->record(), 'nothing will come: that is no silence');
    }

    public function test_the_newest_good_point_is_kept_and_the_rest_left_out(): void
    {
        $this->onShift();
        $token = $this->ingest();
        app(ChangeRevision::class)->user((int) $this->courier->id);
        foreach (['courier.locations' => 3, 'courier.locations.dropped' => 1, 'courier.locations.empty' => 0, 'courier.locations.still' => 0] as $name => $accepted) {
            $this->travel(30)->seconds();
            $answer = $this->locate($token, [], CourierContract::fixture($name)['request']['body'])->assertOk();
            CourierContract::assertMatches($name, $answer->json());
            $this->assertSame([$accepted, 30, 10, 'open'], array_values(array_diff_key($answer->json('data'), ['rev' => 1])), $name);
            $this->assertSame(app(ChangeRevision::class)->user((int) $this->courier->id), $answer->json('data.rev'));
            $this->assertSame([41.28433, 69.20518], [$this->point()?->lat, $this->point()?->lng], $name);
        }
    }

    public function test_what_is_of_no_use_is_left_out_without_a_refusal(): void
    {
        $this->onShift();
        $token = $this->ingest();
        $accepted = fn (array ...$points) => $this->locate($token, $points)->assertOk()->json('data.accepted');
        $this->assertSame(0, $accepted($this->at(41.1, ago: 301)), 'older than max_age_s');
        $this->assertSame(0, $accepted($this->at(41.1, more: ['acc' => 100.5])), 'rough');
        $this->assertSame(0, $accepted($this->at(41.1, ago: -61)), 'from the future');
        $this->assertSame(0, $accepted($this->at(41.1, more: ['mock' => true])), 'mock');
        $this->assertNull($this->point());
        $this->assertSame(1, $accepted($this->at(41.1, ago: 20, more: ['acc' => 100])));
        $this->assertSame(0, $accepted($this->at(41.2, ago: 30)), 'older than the stored one');
        // 41.1 -> 41.2 is 11 km in 20 seconds; 700 m in 20 seconds is 126 km/h
        $this->assertSame(0, $accepted($this->at(41.2)), 'nobody drives so');
        $this->assertSame(1, $accepted($this->at(41.1063)));
        // Any order in the batch; the wild one between two good ones takes nobody with it
        $this->travel(60)->seconds();
        $this->assertSame(2, $accepted($this->at(41.107, ago: 0), $this->at(41.9, ago: 5), $this->at(41.1066, ago: 10)));
        $this->assertSame(41.107, $this->point()?->lat);
        // Up to a minute ahead is now
        $this->travel(5)->seconds();
        $this->assertSame(1, $accepted($this->at(41.1071, ago: -50)));
        $this->assertSame(now()->getTimestamp(), intdiv((int) $this->point()?->at, 1000));
    }

    /** The phone's clock a day off: the ages are right all the same. */
    public function test_a_wrong_clock_of_the_phone_changes_nothing(): void
    {
        $this->onShift();
        foreach ([-86400, 86400, 7200] as $i => $wrong) {
            $this->travel(60)->seconds();
            $point = ['t' => $this->stamp(now()->addSeconds($wrong - 25)), 'lat' => 41.28 + $i / 1000, 'lng' => 69.2, 'acc' => 10];
            $this->locate($this->ingest(), [$point], ['sent_at' => $this->stamp(now()->addSeconds($wrong))])->assertOk()->assertJsonPath('data.accepted', 1);
            $this->assertSame(25, $this->point()?->ageSeconds(now()->getTimestamp()));
        }
    }

    public function test_standing_still_keeps_the_point_true_and_creates_none(): void
    {
        $this->onShift();
        $token = $this->ingest();
        $this->locate($token, [], ['still' => true])->assertOk();
        $this->assertNull($this->point());
        $this->locate($token, [$this->at(41.28)])->assertOk();
        foreach (range(1, 6) as $_) {
            $this->travel(60)->seconds();
            $this->locate($token, [], ['still' => true])->assertOk()->assertJsonPath('data.accepted', 0);
        }
        $this->assertSame([41.28, 0], [$this->point()?->lat, $this->point()?->ageSeconds(now()->getTimestamp())]);
        // Without the word nothing is renewed, and three minutes after the point it is gone; the signal is not
        $this->travel(181)->seconds();
        $this->locate($token, [])->assertOk();
        $this->assertNull($this->point());
        $this->assertSame(now()->getTimestamp(), $this->record()?->lastHeard());
        // A phone that mocks its place now does not make the old one true
        $this->locate($token, [$this->at(41.28)])->assertOk();
        $this->travel(60)->seconds();
        $this->locate($token, [$this->at(41.5, more: ['mock' => true])], ['still' => true])->assertOk();
        $this->assertSame([true, 60], [$this->record()?->mock, $this->point()?->ageSeconds(now()->getTimestamp())]);
    }

    /** `still` is what the phone last saw, up to a sample ago: the way begins before it, and its points must not wait. */
    public function test_a_courier_who_sets_off_after_standing_still_is_followed_at_once(): void
    {
        $this->onShift();
        $token = $this->ingest();
        $stand = function () use ($token) {
            $this->travel(600)->seconds();
            $this->locate($token, [$this->at(41.28)])->assertOk()->assertJsonPath('data.accepted', 1);
            foreach (range(1, 3) as $_) {
                $this->travel(60)->seconds();
                $this->locate($token, [], ['still' => true])->assertOk();
            }
        };
        // Left right after the phone's last look at 40 km/h: 670 metres in the minute before the next one
        $stand();
        $this->travel(5)->seconds();
        $this->locate($token, [$this->at(41.286)])->assertOk()->assertJsonPath('data.accepted', 1);
        $this->assertSame(41.286, $this->point()?->lat);

        // Measured while the `still` was on its way to us
        $stand();
        $this->travel(5)->seconds();
        $this->locate($token, [$this->at(41.2805, ago: 8)])->assertOk()->assertJsonPath('data.accepted', 1);
        $this->assertSame([41.2805, 8], [$this->point()?->lat, $this->point()?->ageSeconds(now()->getTimestamp())]);

        // Still nobody flies, however long they stood; and what was measured before they stood says nothing
        $stand();
        $this->travel(5)->seconds();
        $this->locate($token, [$this->at(41.33)])->assertOk()->assertJsonPath('data.accepted', 0);
        $this->locate($token, [$this->at(41.2805, ago: 90)])->assertOk()->assertJsonPath('data.accepted', 0);
        $this->assertSame(41.28, $this->point()?->lat);
    }

    public function test_under_pressure_the_phone_is_asked_for_less(): void
    {
        $this->onShift();
        foreach ([60, 120, 300] as $pace) {
            $this->geo->press($pace, 600);
            $this->locate($this->ingest(), [])->assertOk()->assertJsonPath('data.upload_s', $pace);
        }
        $this->geo->press(null, 0);
        $this->locate($this->ingest(), [])->assertOk()->assertJsonPath('data.upload_s', 30);
    }

    public function test_redis_geo_down_is_a_503_and_stops_nothing_else(): void
    {
        $phone = $this->onShift();
        $token = $this->ingest();
        $this->geo->down = true;
        $answer = $this->locate($token, [$this->at(41.28)])->assertStatus(503);
        $this->assertSame(CourierContract::response('courier.locations.503.geo_unavailable'), $answer->json());

        // The whole day of a courier, the staff and the customer
        $this->api($phone, 'GET', 'me')->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'at_customer');
        $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk()->assertJsonPath('data.0.online', true)->assertJsonPath('data.0.last_seen_s', null);
        $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/deliveries')->assertOk()->assertJsonPath('data.deliveries.0.last_contact_s', null);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1/orders/{$delivery->order->uuid}/tracking")->assertOk()->assertJsonPath('data.state', 'no_signal');
        $this->assertSame('applied', $this->act($phone, 'delivered', $delivery)['status']);
        $this->assertSame(OrderStatus::DELIVERED, $delivery->order->refresh()->status);
        $this->api($phone, 'POST', 'shift/end')->assertOk();
        $this->assertFalse($this->shiftOf($this->courier)?->isOpen());
        $this->startShift($phone, ['location_enabled' => true])->assertOk();
    }

    /** Every way a shift ends or loses its phone: 401 at once, and nothing of where the courier was is left. */
    public function test_nothing_is_left_when_the_phone_may_send_no_more(): void
    {
        $flags = app(FeatureFlagAdmin::class);
        $ways = [
            'their own end' => fn (array $phone) => $this->api($phone, 'POST', 'shift/end')->assertOk(),
            'an end by the staff' => fn () => $this->actingAs($this->manager, 'sanctum')
                ->postJson("/api/v1/dispatch/couriers/{$this->courier->id}/shift/end", [], ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()])->assertOk(),
            'stale' => fn () => app(CourierShifts::class)->end($this->shiftOf($this->courier), CourierShiftEndReason::STALE),
            'a sign-out' => fn (array $phone) => $this->withToken($phone['token'])->postJson('/api/v1/auth/logout')->assertOk(),
            'the store is not tracked any more' => fn () => $flags->set($this->store, Features::COURIER_GPS, false),
            'the flags are forgotten' => fn () => $flags->reset($this->store),
            'the app is switched off' => fn () => $flags->set($this->store, Features::COURIER_APP, false),
        ];
        foreach ($ways as $name => $end) {
            $this->courierApp(true);
            $this->gps();
            $this->app->forgetScopedInstances();
            $phone = $this->onShift();
            $token = $this->ingest();
            $this->locate($token, [$this->at(41.28)])->assertOk();
            $this->app['auth']->forgetGuards();
            $end($phone);
            $this->app->forgetScopedInstances();
            $this->assertSame([], $this->geo->read([(int) $this->courier->id])->records, $name);
            $this->locate($token, [$this->at(41.28)])->assertStatus(401);
            $this->assertSame([], $this->geo->read([(int) $this->courier->id])->records, $name);
            $this->courierApp(true);
            app(CourierShifts::class)->end($this->shiftOf($this->courier), CourierShiftEndReason::FORCED);
        }
    }

    public function test_a_blocked_courier_with_food_out_is_not_followed(): void
    {
        $phone = $this->onShift();
        $token = $this->ingest();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $this->locate($token, [$this->at(41.28)])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->putJson("/api/v1/owner/employees/{$this->courier->id}/block", [], ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()]);
        app(\App\Domain\Courier\Shifts\CourierSignOut::class)->account($this->courier->refresh());
        $this->assertTrue($this->shiftOf($this->courier)?->needs_reassign);
        $this->assertSame([], $this->geo->read([(int) $this->courier->id])->records);
        $this->locate($token, [])->assertStatus(401);
    }

    /** The store's switch goes off: the shift goes on, and the next question of the phone does not open the route again. */
    public function test_an_untracked_store_gives_no_key(): void
    {
        $phone = $this->onShift();
        $token = $this->ingest();
        app(FeatureFlagAdmin::class)->set($this->store, Features::COURIER_GPS, false);
        $this->app->forgetScopedInstances();
        $me = $this->api($phone, 'GET', 'me')->assertOk();
        $this->assertSame([null, null], [$me->json('data.ingest'), $me->json('data.gps')]);
        $this->assertTrue($this->shiftOf($this->courier)?->isOpen());
        $this->locate($token, [])->assertStatus(401);
        // On again: the next question brings the token back
        app(FeatureFlagAdmin::class)->set($this->store, Features::COURIER_GPS, true);
        $this->app->forgetScopedInstances();
        // At once: the mark of a shift that is over does not outlive the switch, and the point is taken
        $this->locate($this->api($phone, 'GET', 'me')->assertOk()->json('data.ingest.token'), [$this->at(41.28)])->assertOk()
            ->assertJsonPath('data.shift', 'open')->assertJsonPath('data.accepted', 1);
        $this->assertSame(41.28, $this->point()?->lat);

        // The same for a phone that hears only 304 (RestoreShiftKey)
        app(FeatureFlagAdmin::class)->set($this->store, Features::COURIER_GPS, false);
        app(FeatureFlagAdmin::class)->set($this->store, Features::COURIER_GPS, true);
        $this->app->forgetScopedInstances();
        app(CourierShifts::class)->restoreKey((int) $this->courier->id, (int) $this->store->id, (int) $phone['device']->id);
        $this->locate($token, [])->assertOk()->assertJsonPath('data.shift', 'open');
    }

    /** A batch that passed the guard before the shift ended writes nothing after it. */
    public function test_a_batch_that_meets_the_end_of_the_shift(): void
    {
        $phone = $this->onShift();
        $token = $this->ingest();
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
        $key = app(ShiftKey::class)->get((int) $shift->id);
        app(CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED);
        // The app asks, and somebody plays with the switch: the shift stays ended
        $this->api($phone, 'GET', 'me')->assertOk()->assertJsonPath('data.ingest', null);
        app(FeatureFlagAdmin::class)->set($this->store, Features::COURIER_GPS, true);
        app(CourierShifts::class)->keepKey($shift, (int) $phone['device']->id);
        $this->passed($key);
        $this->locate($token, [$this->at(41.28)])->assertOk()->assertJsonPath('data.shift', 'ended')->assertJsonPath('data.accepted', 0);
        $this->assertSame([], $this->geo->read([(int) $this->courier->id])->records);
    }

    /** The shared Redis answers what it answered before: the request passed the guard, and is written only now. */
    private function passed(?array $key): void
    {
        $this->app->instance(ShiftKey::class, new class($key) extends ShiftKey
        {
            public function __construct(private ?array $key) {}

            public function get(int $shiftId): ?array
            {
                return $this->key;
            }
        });
    }

    /** A batch of the old phone that passed the guard before the takeover: nothing of the new phone is touched, not even once. */
    public function test_a_late_batch_of_the_old_phone_after_a_takeover(): void
    {
        foreach ([true, null, false] as $located) {
            $this->onShift();
            $old = $this->ingest();
            $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
            $this->locate($old, [$this->at(41.28)])->assertOk();
            $key = app(ShiftKey::class)->get((int) $shift->id);
            $this->startShift($this->phone($this->courier), ['takeover' => true] + ($located === null ? [] : ['location_enabled' => $located]))->assertOk();
            $new = $this->ingest();
            if ($located === true) {
                $this->locate($new, [$this->at(41.30)])->assertOk()->assertJsonPath('data.accepted', 1);
            }
            $this->travel(20)->seconds();
            $this->passed($key);
            $this->locate($old, [$this->at(41.281)])->assertOk()->assertJsonPath('data.shift', 'ended')->assertJsonPath('data.accepted', 0);
            $this->app->forgetInstance(ShiftKey::class);
            if ($located === true) {
                $this->assertSame([41.30, 20], [$this->point()?->lat, CourierSignals::silence($this->record())]);
                $this->locate($new, [$this->at(41.301)])->assertOk()->assertJsonPath('data.shift', 'open')->assertJsonPath('data.accepted', 1);
            } else {
                $this->assertNull($this->record(), 'a phone that does not track is not known, and so never silent');
            }
            app(CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED);
        }
    }

    public function test_a_takeover_starts_a_clean_record_on_the_new_phone(): void
    {
        $this->onShift();
        $old = $this->ingest();
        $this->locate($old, [$this->at(41.28)])->assertOk();
        $new = $this->phone($this->courier);
        $this->startShift($new, ['takeover' => true])->assertOk();
        $this->assertNull($this->record(), 'an app that does not say: not known');
        $this->locate($old, [])->assertStatus(401);
        $newest = $this->phone($this->courier);
        $this->startShift($newest, ['takeover' => true, 'location_enabled' => true])->assertOk();
        $this->assertSame([null, now()->getTimestamp()], [$this->point(), $this->record()?->lastHeard()]);
    }

    public function test_every_request_of_the_app_is_a_sign_of_life(): void
    {
        $phone = $this->onShift();
        $this->travel(500)->seconds();
        $this->assertSame(500, CourierSignals::silence($this->record()));
        $this->api($phone, 'GET', 'deliveries')->assertOk();
        $this->assertSame(0, CourierSignals::silence($this->record()));
        // Another phone of the courier says nothing about this one, and a store that is not tracked is not asked
        $this->travel(500)->seconds();
        $this->api($this->phone($this->courier), 'GET', 'deliveries')->assertOk();
        $this->assertSame(500, CourierSignals::silence($this->record()));
    }

    public function test_switched_off_on_the_server_nothing_is_asked_of_redis_geo(): void
    {
        config(['courier.gps.enabled' => false]);
        $this->geo->asked = 0;
        $phone = $this->onShift();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk();
        $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1/orders/{$delivery->order->uuid}/tracking")->assertOk()->assertJsonPath('data.state', 'unavailable');
        $this->act($phone, 'delivered', $delivery);
        $this->artisan('courier:signals-sweep')->assertSuccessful();
        $this->api($phone, 'POST', 'shift/end')->assertOk();
        $this->assertSame(0, $this->geo->asked);
    }

    public function test_an_erased_account_leaves_no_place(): void
    {
        $this->onShift();
        $this->locate($this->ingest(), [$this->at(41.28)])->assertOk();
        app(CourierSignals::class)->forgetCourier((int) $this->courier->id);
        $this->assertSame([], $this->geo->read([(int) $this->courier->id])->records);
        $this->assertStringContainsString('forgetCourier(', (string) file_get_contents((string) (new \ReflectionClass(AccountEraser::class))->getFileName()));
    }

    /** No answer, no log line and no exception holds a place or the token, whatever goes wrong. */
    public function test_no_place_and_no_token_is_logged(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message . print_r(array_map(fn ($value) => $value instanceof \Throwable ? (string) $value : $value, $e->context), true);
        });
        $this->onShift();
        $token = $this->ingest();
        $this->locate($token, [$this->at(41.28433, 69.20518)])->assertOk();
        $this->geo->down = true;
        $this->locate($token, [$this->at(41.28433, 69.20518)])->assertStatus(503);
        $this->app->instance(ShiftKey::class, new class extends ShiftKey
        {
            public function get(int $shiftId): ?array
            {
                throw new \RedisException("read error on GET courier:shift:{$shiftId}");
            }
        });
        $this->locate($token, [$this->at(41.28433, 69.20518)])->assertStatus(503);
        $all = implode("\n", $logged);
        $this->assertStringContainsString('RedisException', $all);
        foreach (['41.28', '69.20', $token, explode('.', $token)[6]] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }
}
